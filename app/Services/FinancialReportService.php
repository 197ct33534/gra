<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\SupplierBill;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FinancialReportService
{
    private function overdueDays(?Carbon $due, Carbon $asOf): ?int
    {
        if ($due === null) {
            return null;
        }

        $tz = config('garage.timezone');
        $deadline = Carbon::parse($due->toDateString(), $tz);

        return max(0, (int) $deadline->diffInDays($asOf->copy()->timezone($tz)->startOfDay()));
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
            ->with(['workOrder.customer', 'workOrder.vehicle'])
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
            $terms = $invoice->workOrder?->customer?->payment_terms_days;
            $due = $invoice->due_date ?? ($invoice->isInsurancePayer()
                ? $invoice->workOrder?->insurance_expected_pay_at
                : ($terms !== null ? $issued->copy()->addDays($terms) : null));
            $days = (int) $invoice->created_at->diffInDays($asOf);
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
                'overdue_days' => $this->overdueDays($due, $asOf),
                'bucket' => $bucket,
                'outstanding' => $outstanding,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

        return compact('buckets', 'total', 'rows');
    }

    /**
     * P&L tháng theo xe đã bàn giao (doanh thu RO) + hóa đơn đã thu + chi phí lương & vận hành trong tháng.
     *
     * Chi phí vận hành tính từ bảng `operating_expenses` (không cộng gộp `cash_movements` chi vặt để tránh tính trùng).
     *
     * @return array{
     *     month: string,
     *     delivered_revenue: float,
     *     delivered_parts: float,
     *     delivered_labor: float,
     *     delivered_cogs: float,
     *     delivered_gross_profit: float,
     *     payroll_cost: float,
     *     operating_expenses: float,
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
        [$fromDate, $toDate] = $this->monthDateBounds($month);

        $orders = WorkOrder::query()
            ->where('status', WorkOrderStatus::Delivered)
            ->whereBetween('delivered_at', [$start, $end])
            ->with('items')
            ->get();

        $cogs = 0.0;
        foreach ($orders as $order) {
            $cogs += (float) $order->items
                ->filter(fn (WorkOrderItem $item): bool => $item->is_approved !== false)
                ->sum(fn (WorkOrderItem $item): float => (float) $item->totalCost());
        }

        $parts = round((float) $orders->sum('total_parts_amount'), 2);
        $labor = round((float) $orders->sum('total_labor_amount'), 2);
        $revenue = round((float) $orders->sum('final_amount'), 2);
        $cogs = round($cogs, 2);
        $gross = round((float) $orders->sum(fn (WorkOrder $o): float => (float) ($o->gross_profit ?? 0)), 2);

        if ($gross == 0.0 && $orders->isNotEmpty()) {
            $gross = round($revenue - $cogs, 2);
        }

        $invoices = Invoice::query()
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $billed = round((float) $invoices->sum('total_amount'), 2);
        $collected = round((float) $invoices->sum('paid_amount'), 2);

        $payroll = app(PayrollService::class);
        $payrollCost = method_exists($payroll, 'totalPayrollCost')
            ? round((float) $payroll->totalPayrollCost($month), 2)
            : 0.0;
        $operatingExpenses = round((float) OperatingExpense::query()
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->sum('amount'), 2);

        return [
            'month' => $month,
            'delivered_revenue' => $revenue,
            'delivered_parts' => $parts,
            'delivered_labor' => $labor,
            'delivered_cogs' => $cogs,
            'delivered_gross_profit' => $gross,
            'payroll_cost' => $payrollCost,
            'operating_expenses' => $operatingExpenses,
            'total_operating_cost' => round($payrollCost + $operatingExpenses, 2),
            'net_profit' => round($gross - $payrollCost - $operatingExpenses, 2),
            'invoice_billed' => $billed,
            'invoice_collected' => $collected,
            'invoice_outstanding' => round((float) $invoices->sum(fn (Invoice $invoice): float => $invoice->outstandingAmount()), 2),
            'cars' => $orders->count(),
        ];
    }

    /**
     * Danh sách chi phí vận hành ghi nhận trong tháng.
     *
     * @return Collection<int, OperatingExpense>
     */
    public function monthlyOperatingExpenses(string $month): Collection
    {
        [$fromDate, $toDate] = $this->monthDateBounds($month);

        return OperatingExpense::query()
            ->with(['branch', 'creator'])
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function monthDateBounds(string $month): array
    {
        $tz = (string) config('garage.timezone');
        $cursor = Carbon::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfMonth();

        return [$cursor->toDateString(), $cursor->copy()->endOfMonth()->toDateString()];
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

            $due = $bill->due_date;
            $days = (int) $bill->created_at->diffInDays($asOf);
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
                'overdue_days' => $this->overdueDays($due, $asOf),
                'bucket' => $bucket,
                'outstanding' => $outstanding,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

        return compact('buckets', 'total', 'rows');
    }
}
