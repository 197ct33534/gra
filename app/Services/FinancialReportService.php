<?php

namespace App\Services;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\PaymentStatus;
use App\Enums\WorkOrderStatus;
use App\Models\CashMovement;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\SupplierBill;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FinancialReportService
{
    /**
     * Số ngày từ một ngày trên chứng từ tới hôm nay, đếm theo lịch Việt Nam; ngày chưa tới thì là 0.
     */
    private function daysSince(?Carbon $date, Carbon $asOf): ?int
    {
        if ($date === null) {
            return null;
        }

        $tz = config('garage.timezone');

        return max(0, (int) Carbon::parse($date->toDateString(), $tz)->diffInDays($asOf->copy()->timezone($tz)->startOfDay()));
    }

    /**
     * Aging AR theo tuổi nợ (ngày hóa đơn tạo → hôm nay).
     *
     * @return array{
     *     buckets: array<string, array{label: string, count: int, amount: float}>,
     *     total: float,
     *     rows: list<array{invoice: Invoice, days: int, bucket: string, outstanding: float}>
     * }
     */
    public function agingReceivables(?Carbon $asOf = null): array
    {
        $asOf ??= now();

        $buckets = [
            '0_30' => ['label' => '0–30 ngày', 'count' => 0, 'amount' => 0.0],
            '31_60' => ['label' => '31–60 ngày', 'count' => 0, 'amount' => 0.0],
            '61_90' => ['label' => '61–90 ngày', 'count' => 0, 'amount' => 0.0],
            '90_plus' => ['label' => 'Trên 90 ngày', 'count' => 0, 'amount' => 0.0],
        ];

        $invoices = Invoice::query()
            ->outstanding()
            ->with(['workOrder.customer.fleetContracts', 'workOrder.vehicle'])
            ->orderBy('created_at')
            ->get();

        $rows = [];
        $total = 0.0;

        foreach ($invoices as $invoice) {
            $outstanding = $invoice->outstandingAmount();
            if ($outstanding <= 0) {
                continue;
            }

            $issued = $invoice->created_at->copy()->timezone(config('garage.timezone'));
            $terms = $invoice->workOrder?->customer?->paymentTermsDays($issued);
            $due = $invoice->due_date ?? ($invoice->isInsurancePayer()
                ? $invoice->workOrder?->insurance_expected_pay_at
                : ($terms !== null ? $issued->copy()->addDays($terms) : null));
            $days = $invoice->debtAgeDays($asOf);
            $bucket = match (true) {
                $days <= 30 => '0_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => '90_plus',
            };

            $buckets[$bucket]['count']++;
            $buckets[$bucket]['amount'] = round($buckets[$bucket]['amount'] + $outstanding, 2);
            $total = round($total + $outstanding, 2);

            $rows[] = [
                'invoice' => $invoice,
                'days' => $days,
                'due_date' => $due?->toDateString(),
                'overdue_days' => $this->daysSince($due, $asOf),
                'bucket' => $bucket,
                'outstanding' => $outstanding,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

        return compact('buckets', 'total', 'rows');
    }

    /**
     * P&L tháng theo xe đã bàn giao (doanh thu RO chưa gồm VAT) + hóa đơn đã thu + chi phí lương & vận hành trong tháng.
     *
     * Chi phí vận hành gồm bảng `operating_expenses` và "Chi phí nhỏ" ở Sổ quỹ (tắt được bằng garage.policies.petty_cash_in_expenses).
     * Tiền hoàn cho khách trừ vào lãi gộp theo garage.policies.refund_month.
     *
     * @return array{
     *     month: string,
     *     delivered_revenue: float,
     *     refunded: float,
     *     delivered_parts: float,
     *     delivered_labor: float,
     *     delivered_cogs: float,
     *     delivered_gross_profit: float,
     *     payroll_cost: float,
     *     operating_expenses: float,
     *     petty_cash: float,
     *     total_operating_cost: float,
     *     net_profit: float,
     *     invoice_billed: float,
     *     invoice_collected: float,
     *     invoice_outstanding: float,
     *     cars: int
     * }
     */
    public function monthlyPnL(string $month): array
    {
        ['start' => $start, 'end' => $end] = PayrollService::monthRange($month);

        $orders = WorkOrder::query()
            ->where('status', WorkOrderStatus::Delivered)
            ->whereBetween('delivered_at', [$start, $end])
            ->with('items')
            ->get();

        // VAT là tiền thu hộ nhà nước nên không tính vào doanh thu; nhờ vậy doanh thu trừ giá vốn đúng bằng lãi gộp.
        $revenueOf = fn (WorkOrder $order): float => (float) $order->total_parts_amount + (float) $order->total_labor_amount - (float) $order->discount_amount;
        $cogs = 0.0;
        $gross = 0.0;
        foreach ($orders as $order) {
            $cost = (float) $order->items
                ->filter(fn (WorkOrderItem $item): bool => $item->is_approved !== false)
                ->sum(fn (WorkOrderItem $item): float => (float) $item->totalCost());
            $cogs += $cost;
            // Xe bàn giao trước khi có tính năng lãi gộp chưa chốt số: tính lại từ giá vốn trên lệnh.
            $gross += $order->gross_profit !== null ? (float) $order->gross_profit : $revenueOf($order) - $cost;
        }

        $parts = round((float) $orders->sum('total_parts_amount'), 2);
        $labor = round((float) $orders->sum('total_labor_amount'), 2);
        $revenue = round((float) $orders->sum($revenueOf), 2);
        $cogs = round($cogs, 2);
        $gross = round($gross, 2);

        $invoices = Invoice::query()
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $billed = round((float) $invoices->sum('total_amount'), 2);
        $collected = round((float) $invoices->sum('paid_amount'), 2);

        $payroll = app(PayrollService::class);
        $payrollCost = method_exists($payroll, 'totalPayrollCost')
            ? round((float) $payroll->totalPayrollCost($month), 2)
            : 0.0;
        $pettyCash = $this->pettyCashBetween($start, $end);
        $operatingExpenses = round((float) $this->expensesOf($month)->sum('amount') + $pettyCash, 2);

        // Hàng khách trả lại đã về kho thì giá vốn của nó cũng không còn là chi phí.
        $refunds = CreditNote::deductedInMonth($month);
        $refunded = round((float) $refunds->sum(fn (CreditNote $note): float => $note->amountBeforeVat()), 2);
        $restocked = round((float) $refunds->sum(fn (CreditNote $note): float => $note->restockedCost()), 2);
        $cogs = round($cogs - $restocked, 2);
        $gross = round($gross - $refunded + $restocked, 2);

        return [
            'month' => $month,
            'delivered_revenue' => $revenue,
            'delivered_parts' => $parts,
            'delivered_labor' => $labor,
            'delivered_cogs' => $cogs,
            'delivered_gross_profit' => $gross,
            'refunded' => $refunded,
            'payroll_cost' => $payrollCost,
            'operating_expenses' => $operatingExpenses,
            'petty_cash' => $pettyCash,
            'total_operating_cost' => round($payrollCost + $operatingExpenses, 2),
            'net_profit' => round($gross - $payrollCost - $operatingExpenses, 2),
            'invoice_billed' => $billed,
            'invoice_collected' => $collected,
            'invoice_outstanding' => round((float) $invoices->sum(fn (Invoice $invoice): float => $invoice->outstandingAmount()), 2),
            'cars' => $orders->count(),
        ];
    }

    private function pettyCashBetween(Carbon $start, Carbon $end): float
    {
        if (! config('garage.policies.petty_cash_in_expenses')) {
            return 0.0;
        }

        return round((float) CashMovement::query()
            ->where('category', CashMovementCategory::PettyExpense)
            ->where('direction', CashMovementDirection::Out)
            ->whereBetween('occurred_at', [$start, $end])
            ->sum('amount'), 2);
    }

    /**
     * Danh sách chi phí vận hành ghi nhận trong tháng.
     *
     * @return Collection<int, OperatingExpense>
     */
    public function monthlyOperatingExpenses(string $month): Collection
    {
        return $this->expensesOf($month)
            ->with(['branch', 'creator'])
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * So theo ngày (whereDate): cột lưu kèm 00:00:00 nên so chuỗi sẽ rớt khoản chi của ngày cuối tháng.
     *
     * @return Builder<OperatingExpense>
     */
    private function expensesOf(string $month): Builder
    {
        $first = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

        return OperatingExpense::query()
            ->whereDate('expense_date', '>=', $first->toDateString())
            ->whereDate('expense_date', '<=', $first->copy()->endOfMonth()->toDateString());
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function unpaidInvoices(): Collection
    {
        return Invoice::query()
            ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid])
            ->with(['workOrder.customer', 'workOrder.vehicle'])
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Aging công nợ phải trả NCC.
     *
     * @return array{
     *     buckets: array<string, array{label: string, count: int, amount: float}>,
     *     total: float,
     *     rows: list<array{bill: SupplierBill, days: int, bucket: string, outstanding: float}>
     * }
     */
    public function agingPayables(?Carbon $asOf = null): array
    {
        $asOf ??= now();

        $buckets = [
            '0_30' => ['label' => '0–30 ngày', 'count' => 0, 'amount' => 0.0],
            '31_60' => ['label' => '31–60 ngày', 'count' => 0, 'amount' => 0.0],
            '61_90' => ['label' => '61–90 ngày', 'count' => 0, 'amount' => 0.0],
            '90_plus' => ['label' => 'Trên 90 ngày', 'count' => 0, 'amount' => 0.0],
        ];

        $bills = SupplierBill::query()
            ->open()
            ->with('supplier')
            ->orderBy('created_at')
            ->get();

        $rows = [];
        $total = 0.0;

        foreach ($bills as $bill) {
            $outstanding = $bill->outstandingAmount();
            if ($outstanding <= 0) {
                continue;
            }

            $due = $bill->dueOn();
            // Tính từ ngày trên hóa đơn của NCC, không phải ngày nhập vào phần mềm.
            $days = (int) $this->daysSince($bill->bill_date ?? $bill->created_at, $asOf);
            $bucket = match (true) {
                $days <= 30 => '0_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => '90_plus',
            };

            $buckets[$bucket]['count']++;
            $buckets[$bucket]['amount'] = round($buckets[$bucket]['amount'] + $outstanding, 2);
            $total = round($total + $outstanding, 2);

            $rows[] = [
                'bill' => $bill,
                'days' => $days,
                'due_date' => $due?->toDateString(),
                'overdue_days' => $this->daysSince($due, $asOf),
                'bucket' => $bucket,
                'outstanding' => $outstanding,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

        return compact('buckets', 'total', 'rows');
    }
}
