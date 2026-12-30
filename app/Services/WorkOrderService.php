<?php

namespace App\Services;

use App\Enums\BankTransactionStatus;
use App\Enums\EInvoiceStatus;
use App\Enums\InvoicePayer;
use App\Enums\PaymentMethod;
use App\Enums\StockTransactionType;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Models\BankTransaction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Service;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRecommendation;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkOrderService
{
    public function nextInvoiceNumber(): string
    {
        return DB::transaction(fn (): string => $this->reserveInvoiceNumber());
    }

    /**
     * Lập hóa đơn cho một bên trả tiền.
     *
     * Lệnh bảo hiểm được lập tối đa hai hóa đơn: phần khách trả (khấu trừ + hạng mục ngoài phạm vi)
     * và phần công ty bảo hiểm trả. Lệnh thường chỉ có một hóa đơn khách hàng cho toàn bộ số tiền.
     */
    public function issueInvoice(
        WorkOrder $workOrder,
        PaymentMethod $method,
        int|float|string $paidAmount,
        ?string $notes = null,
        InvoicePayer $payer = InvoicePayer::Customer,
    ): Invoice {
        $invoice = DB::transaction(function () use ($workOrder, $method, $paidAmount, $notes, $payer): Invoice {
            $locked = WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsInvoicing()) {
                throw new DomainException('Chỉ lập hóa đơn cho lệnh đã được khách duyệt.');
            }

            $this->assertNoPendingAddendum($locked);

            $paid = round((float) $paidAmount, 2);

            if ($paid < 0) {
                throw new DomainException('Số tiền thanh toán không hợp lệ.');
            }

            $payerName = null;

            // Mỗi bên trả chỉ một hóa đơn trên một lệnh; hóa đơn thứ hai cho cùng bên làm doanh thu bị tính đôi.
            // Còn nợ thì thu thêm trên hóa đơn cũ (recordPayment); hóa đơn đã xóa thì không còn chặn.
            $existing = Invoice::query()
                ->where('work_order_id', $locked->id)
                ->where('payer_type', $payer)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof Invoice) {
                throw new DomainException($locked->isInsuranceClaim()
                    ? 'Lệnh bảo hiểm đã có hóa đơn cho '.mb_strtolower($payer->getLabel()).'.'
                    : 'Lệnh '.$locked->code.' đã có hóa đơn '.$existing->invoice_number.'. Thu thêm tiền trên hóa đơn này ở mục Hóa đơn, không lập hóa đơn mới.');
            }

            if ($payer === InvoicePayer::Insurance) {
                if (! $locked->isInsuranceClaim()) {
                    throw new DomainException('Chỉ lệnh bảo hiểm mới lập hóa đơn cho công ty bảo hiểm.');
                }

                if (blank($locked->insurance_company)) {
                    throw new DomainException('Lệnh bảo hiểm chưa ghi tên công ty bảo hiểm.');
                }

                $method = PaymentMethod::Insurance;
                $payerName = trim((string) $locked->insurance_company);
            }

            $total = $locked->amountDueFrom($payer);

            if ($locked->isInsuranceClaim() && $total <= 0) {
                throw new DomainException('Không có số tiền '.mb_strtolower($payer->getLabel()).' phải trả trên lệnh này.');
            }

            if ($paid > $total + 0.001) {
                throw new DomainException('Số tiền đã thu vượt quá số tiền phải trả ('.VietnameseMoney::format($total).').');
            }

            $vatRate = (int) $locked->vat_rate;
            $amountBeforeVat = $vatRate > 0 ? round($total / (1 + $vatRate / 100), 2) : $total;
            $vatAmount = round($total - $amountBeforeVat, 2);

            if ($method === PaymentMethod::Cash && $paid > 0) {
                $this->assertCashSessionReady($paid);
            }

            if ($payer === InvoicePayer::Customer && $paid + 0.001 < $total) {
                $locked->loadMissing('customer', 'vehicle');
                $customer = $locked->customer;
                if ($customer instanceof Customer) {
                    app(FleetService::class)->assertWithinCreditLimit($customer, round($total - $paid, 2));
                }
            }

            $invoice = Invoice::query()->create([
                'invoice_number' => $this->reserveInvoiceNumber(),
                'work_order_id' => $locked->id,
                'payer_type' => $payer,
                'payer_name' => $payerName,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'payment_method' => $method,
                'payment_status' => Invoice::statusFor($total, $paid),
                'notes' => filled($notes) ? $notes : null,
                'vat_rate' => $vatRate,
                'amount_before_vat' => $amountBeforeVat,
                'vat_amount' => $vatAmount,
            ]);

            if ($method === PaymentMethod::Cash && $paid > 0) {
                $this->postCashPayment($invoice, $paid);
            }

            if ($method === PaymentMethod::BankTransfer && $paid > 0) {
                $this->recordCounterBankTransfer($invoice, $paid, $notes);
            }

            // Xe đã giao rồi mới lập hóa đơn thì lệnh vẫn là đã bàn giao.
            if ($locked->status !== WorkOrderStatus::Delivered) {
                $locked->status = WorkOrderStatus::Completed;
                $locked->save();
            }

            return $invoice;
        });

        $workOrder->refresh();

        return $invoice;
    }

    /**
     * Ghi nhận thêm một lần thu tiền trên hóa đơn còn nợ (VD: công ty bảo hiểm chuyển khoản sau giám định).
     */
    public function recordPayment(Invoice $invoice, int|float|string $amount, ?string $note = null, bool $recordBankTransaction = true, bool $confirmedSeparateTransfer = false, ?PaymentMethod $method = null, ?Carbon $receivedAt = null): Invoice
    {
        $updated = DB::transaction(function () use ($invoice, $amount, $note, $recordBankTransaction, $confirmedSeparateTransfer, $method, $receivedAt): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            $received = round((float) $amount, 2);
            $outstanding = $locked->outstandingAmount();
            // Mỗi lần thu một kiểu (lần đầu chuyển khoản, lần sau tiền mặt): quỹ và sao kê ghi theo lần thu này.
            $method ??= $locked->payment_method;

            if ($received <= 0) {
                throw new DomainException('Số tiền thu phải lớn hơn 0.');
            }

            if ($outstanding <= 0) {
                throw new DomainException('Hóa đơn đã thanh toán đủ.');
            }

            if ($received > $outstanding + 0.001) {
                throw new DomainException('Số tiền thu vượt quá công nợ còn lại ('.VietnameseMoney::format($outstanding).').');
            }

            if ($method === PaymentMethod::Cash) {
                $this->assertCashSessionReady($received);
            }

            if ($recordBankTransaction && ! $confirmedSeparateTransfer && $method === PaymentMethod::BankTransfer
                && BankTransaction::query()->where('invoice_id', $locked->id)
                    ->where('status', BankTransactionStatus::Matched)->where('provider', '!=', 'counter')
                    ->where('matched_amount', $received)->exists()) {
                throw new DomainException('Ngân hàng đã ghi nhận khoản cùng số tiền. Kiểm tra sao kê và xác nhận nếu đây là lần chuyển khác.');
            }

            $paid = round((float) $locked->paid_amount + $received, 2);
            $locked->paid_amount = $paid;
            $locked->receivedAt = $receivedAt;
            $locked->payment_status = Invoice::statusFor($locked->amountDue(), $paid);

            $mixed = $method !== $locked->payment_method;

            if ((float) $locked->getOriginal('paid_amount') <= 0) {
                $locked->payment_method = $method;
            }

            if (filled($note) || $mixed) {
                $line = now()->timezone((string) config('garage.timezone'))->format('d/m/Y').' — thu '.VietnameseMoney::format($received)
                    .($mixed ? ' ('.$method->getLabel().')' : '')
                    .(filled($note) ? ': '.trim((string) $note) : '');
                $locked->notes = filled($locked->notes) ? $locked->notes."\n".$line : $line;
            }

            $locked->save();

            if ($method === PaymentMethod::Cash) {
                $this->postCashPayment($locked, $received);
            }

            if ($method === PaymentMethod::BankTransfer && $recordBankTransaction) {
                $this->recordCounterBankTransfer($locked, $received, $note);
            }

            return $locked;
        });

        $invoice->refresh();

        return $updated;
    }

    private function assertCashSessionReady(float $amount): void
    {
        if (! config('garage.cash.require_open_session_for_cash', true)) {
            return;
        }

        // Chỉ kiểm tra ca mở; ghi quỹ sau khi invoice được lưu.
        app(CashService::class)->requireOpenSession();
        unset($amount);
    }

    private function postCashPayment(Invoice $invoice, float $amount): void
    {
        if (! config('garage.cash.require_open_session_for_cash', true)) {
            return;
        }

        $userId = User::current()?->id;

        if ($userId === null) {
            // Seeder / console: bỏ qua ghi quỹ nếu không có user đăng nhập.
            return;
        }

        app(CashService::class)->recordInvoiceCashPayment($invoice, $amount, $userId);
    }

    private function recordCounterBankTransfer(Invoice $invoice, float $amount, ?string $note = null): void
    {
        if (User::current() === null) {
            // Seeder / console: bỏ qua tự ghi giao dịch ngân hàng nếu không có nhân viên thao tác trực tiếp.
            return;
        }

        BankTransaction::query()->create([
            'provider' => 'counter',
            'provider_id' => 'COUNTER-'.$invoice->invoice_number.'-'.Str::lower(Str::random(6)),
            'bank' => (string) config('garage.bank_id'),
            'account_number' => (string) config('garage.account_no'),
            'reference_code' => 'TT-'.$invoice->invoice_number,
            'content' => 'Thanh toán chuyển khoản '.$invoice->invoice_number,
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'matched_amount' => $amount,
            'transacted_at' => now(),
            'status' => BankTransactionStatus::Matched,
            'note' => filled($note) ? trim($note) : 'Ghi nhận chuyển khoản tại quầy.',
        ]);
    }

    public function nextCode(): string
    {
        return DB::transaction(function (): string {
            $prefix = 'RO-'.now()->format('Ymd').'-';

            $lastCode = WorkOrder::query()
                ->where('code', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('code')
                ->value('code');

            $sequence = 1;

            if (is_string($lastCode) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $lastCode, $matches) === 1) {
                $sequence = ((int) $matches[1]) + 1;
            }

            if ($sequence > 9999) {
                throw new DomainException('Đã hết mã lệnh sửa chữa trong ngày.');
            }

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        });
    }

    public function recalculateTotals(WorkOrder $workOrder): void
    {
        $workOrder->load('items');

        $partsAmount = 0.0;
        $laborAmount = 0.0;

        foreach ($workOrder->items as $item) {
            $item->syncSubtotal();
            $item->save();

            if (! $item->is_approved) {
                continue;
            }

            $subtotal = (float) $item->subtotal;

            if ($item->item_type === WorkOrderItemType::Part) {
                $partsAmount += $subtotal;
            } elseif ($item->item_type === WorkOrderItemType::Service) {
                $laborAmount += $subtotal;
            }
        }

        $partsAmount = round($partsAmount, 2);
        $laborAmount = round($laborAmount, 2);
        $this->applyContractDiscount($workOrder, $partsAmount, $laborAmount);
        $discount = round((float) $workOrder->discount_amount, 2);
        $vatRate = (int) $workOrder->vat_rate;

        if ($vatRate < 0) {
            throw new DomainException('Thuế VAT không được âm.');
        }

        $net = round($partsAmount + $laborAmount - $discount, 2);
        $final = round($net * (1 + ($vatRate / 100)), 2);

        $workOrder->total_parts_amount = $partsAmount;
        $workOrder->total_labor_amount = $laborAmount;
        $workOrder->final_amount = $final;
        $workOrder->save();
    }

    /**
     * Chiết khấu hợp đồng đội xe nằm trong "Giảm giá toàn đơn": tính lại theo tiền công hiện có, giữ phần giảm thêm người dùng nhập.
     */
    private function applyContractDiscount(WorkOrder $workOrder, float $parts, float $labor): void
    {
        if ($workOrder->contract_discount_amount === null) {
            return;
        }

        $percent = $workOrder->contractDiscountPercent();
        $contract = WorkOrder::contractDiscountFor($percent, $parts, $labor);
        $extra = max(0.0, (float) $workOrder->discount_amount - (float) $workOrder->contract_discount_amount);

        $workOrder->contract_discount_percent = $percent;
        $workOrder->contract_discount_amount = $contract;
        $workOrder->discount_amount = round($contract + $extra, 2);
    }

    /**
     * Duyệt báo giá: chỉ giữ chỗ phụ tùng kho, không trừ tồn thực.
     *
     * Thiếu hàng không chặn duyệt: lệnh được gắn cờ cần nhập thêm và trả về danh sách cảnh báo.
     *
     * @return list<string>
     */
    public function approveWorkOrder(WorkOrder $workOrder, int $userId): array
    {
        $warnings = DB::transaction(function () use ($workOrder, $userId): array {
            $this->assertActor($userId);

            $locked = WorkOrder::query()
                ->whereKey($workOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [WorkOrderStatus::Reception, WorkOrderStatus::Diagnosing, WorkOrderStatus::Quoted], true)) {
                throw new DomainException('Chỉ duyệt lệnh đang tiếp nhận, chẩn đoán hoặc đã báo giá.');
            }

            $items = $this->approvedItems($locked);

            if ($items->isEmpty()) {
                throw new DomainException('Báo giá chưa có hạng mục nào khách đồng ý làm. Thêm hạng mục trước khi duyệt.');
            }

            $warnings = $this->commitItems($locked, $items, $userId);

            $this->recalculateTotals($locked);

            $locked->status = WorkOrderStatus::CustomerApproved;
            $locked->needs_restock = $warnings !== [];
            $locked->approved_revision = $locked->maxRevision();
            $locked->save();

            return $warnings;
        });

        $workOrder->refresh();

        return $warnings;
    }

    /**
     * Chốt đợt phát sinh: khách đã đồng ý các hạng mục phát hiện thêm khi tháo xe.
     *
     * Chỉ giữ kho cho hạng mục phát sinh khách đồng ý; hạng mục bị từ chối được giữ lại làm khuyến cáo.
     *
     * @return list<string>
     */
    public function approveAddendum(WorkOrder $workOrder, int $userId): array
    {
        $warnings = DB::transaction(function () use ($workOrder, $userId): array {
            $this->assertActor($userId);

            $locked = WorkOrder::query()
                ->whereKey($workOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->stockIsCommitted() || $locked->status === WorkOrderStatus::Delivered) {
                throw new DomainException('Chỉ chốt phát sinh cho lệnh đã duyệt và chưa bàn giao.');
            }

            if ($locked->stock_exported_at !== null) {
                throw new DomainException('Lệnh này đã xuất kho theo quy trình cũ, hãy lập lệnh mới cho phần phát sinh.');
            }

            $maxRevision = $locked->maxRevision();

            if ($maxRevision <= max(1, (int) $locked->approved_revision)) {
                throw new DomainException('Không có hạng mục phát sinh nào chờ khách duyệt.');
            }

            $pending = $this->approvedItems($locked)
                ->filter(fn (WorkOrderItem $item): bool => $item->revision_no > max(1, (int) $locked->approved_revision))
                ->values();
            $warnings = $this->commitItems($locked, $pending, $userId);

            $this->recalculateTotals($locked);
            $this->addAddendumToInvoices($locked, $maxRevision - 1);

            $locked->approved_revision = $maxRevision;
            $locked->needs_restock = $locked->needs_restock || $warnings !== [];
            $locked->save();

            return $warnings;
        });

        $workOrder->refresh();

        return $warnings;
    }

    /**
     * Khách đã có hóa đơn rồi mới làm thêm: cộng phần phát sinh vào chính hóa đơn đó để thu tiếp, vì mỗi bên chỉ có một hóa đơn.
     * Hóa đơn điện tử đã phát hành thì không được tự đổi số tiền.
     */
    private function addAddendumToInvoices(WorkOrder $locked, int $addendum): void
    {
        $invoices = Invoice::query()->where('work_order_id', $locked->id)->lockForUpdate()->get();

        foreach ($invoices as $invoice) {
            $before = round((float) $invoice->total_amount, 2);
            $total = $locked->amountDueFrom($invoice->payer());

            if ($total <= $before) {
                continue;
            }

            if ($invoice->einvoice_status === EInvoiceStatus::Issued) {
                throw new DomainException('Hóa đơn '.$invoice->invoice_number.' đã phát hành hóa đơn điện tử nên không cộng thêm phát sinh được. Hủy hóa đơn điện tử ở mục Hóa đơn trước, rồi chốt lại.');
            }

            if ($invoice->payer() === InvoicePayer::Customer) {
                $customer = $locked->loadMissing('customer')->customer;

                if ($customer instanceof Customer) {
                    app(FleetService::class)->assertWithinCreditLimit($customer, round($total - $before, 2));
                }
            }

            $vatRate = (int) $locked->vat_rate;
            $invoice->total_amount = $total;
            $invoice->vat_rate = $vatRate;
            $invoice->amount_before_vat = $vatRate > 0 ? round($total / (1 + $vatRate / 100), 2) : $total;
            $invoice->vat_amount = round($total - (float) $invoice->amount_before_vat, 2);
            $invoice->syncPaymentStatus();
            $line = now()->timezone((string) config('garage.timezone'))->format('d/m/Y').' — phát sinh đợt '.$addendum.': tổng '.VietnameseMoney::format($before).' → '.VietnameseMoney::format($total);
            $invoice->notes = filled($invoice->notes) ? $invoice->notes."\n".$line : $line;
            $invoice->save();
        }
    }

    /**
     * Giữ chỗ hàng kho, ghi nhập - xuất thẳng hàng mua ngoài, chốt giá vốn cho các hạng mục vừa được khách đồng ý.
     *
     * @param  Collection<int, WorkOrderItem>  $items
     * @return list<string>
     */
    private function commitItems(WorkOrder $locked, Collection $items, int $userId): array
    {
        $warnings = [];

        foreach ($items as $item) {
            $item->applyCustomerSuppliedRules();

            if ($item->isStockPart()) {
                $part = Part::query()->whereKey($item->item_id)->lockForUpdate()->firstOrFail();
                $needed = $this->wholeQuantity($item, $part->name);
                $available = $part->availableQuantity();

                if ($available < $needed) {
                    $missing = $needed - max(0, $available);
                    $warnings[] = "Thiếu {$part->name}: khả dụng {$available}, cần {$needed} — cần nhập thêm {$missing} {$part->unit}.";
                }

                if ((float) $item->cost_price <= 0) {
                    $item->cost_price = $part->cost_price;
                }

                $part->reserved_quantity += $needed;
                $part->save();
            }

            if ($item->isDirectPurchasePart()) {
                $part = Part::query()->whereKey($item->item_id)->lockForUpdate()->firstOrFail();
                $quantity = $this->wholeQuantity($item, $part->name);
                $note = filled($item->supplier_info) ? 'Mua ngoài: '.$item->supplier_info : 'Mua ngoài';

                StockTransaction::query()->create([
                    'part_id' => $part->id,
                    'transaction_type' => StockTransactionType::Import,
                    'quantity' => $quantity,
                    'unit_price' => $item->cost_price,
                    'reference_id' => $locked->id,
                    'note' => $note,
                    'created_by' => $userId,
                ]);
                StockTransaction::query()->create([
                    'part_id' => $part->id,
                    'transaction_type' => StockTransactionType::ExportWorkOrder,
                    'quantity' => -$quantity,
                    'unit_price' => $item->unit_price,
                    'reference_id' => $locked->id,
                    'note' => $note,
                    'created_by' => $userId,
                ]);
            }

            $item->save();
        }

        return $warnings;
    }

    /**
     * Hủy duyệt: nhả phần giữ chỗ; hàng mua ngoài đã về gara thì nhập lại kho.
     */
    public function cancelApproval(WorkOrder $workOrder, int $userId): void
    {
        DB::transaction(function () use ($workOrder, $userId): void {
            $this->assertActor($userId);

            $locked = WorkOrder::query()
                ->whereKey($workOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->stockIsCommitted() || $locked->status === WorkOrderStatus::Delivered) {
                throw new DomainException('Chỉ hủy duyệt lệnh đã duyệt và chưa bàn giao.');
            }

            $this->releaseCommittedStock($locked, $userId, 'Hủy duyệt');

            $locked->status = WorkOrderStatus::Reception;
            $locked->needs_restock = false;
            $locked->approved_revision = 0;
            $locked->stock_exported_at = null;
            $locked->save();
        });

        $workOrder->refresh();
    }

    /**
     * Xóa lệnh đã duyệt mà chưa bàn giao thì hàng phải trở về như khi hủy duyệt. Lệnh đã bàn giao: hàng đã lắp lên xe, giữ nguyên.
     */
    public function releaseStockBeforeDelete(WorkOrder $workOrder): void
    {
        DB::transaction(function () use ($workOrder): void {
            $locked = WorkOrder::query()->whereKey($workOrder->getKey())->lockForUpdate()->first();

            if (! $locked instanceof WorkOrder || ! $locked->status->stockIsCommitted() || $locked->status === WorkOrderStatus::Delivered) {
                return;
            }

            $this->releaseCommittedStock($locked, User::current()?->id ?? $locked->service_advisor_id, 'Xóa lệnh');
        });
    }

    /**
     * Nhả phần giữ chỗ; hàng đã xuất theo quy trình cũ hoặc mua ngoài đã về gara thì nhập lại kho.
     */
    private function releaseCommittedStock(WorkOrder $locked, int $userId, string $reason): void
    {
        foreach ($this->committedItems($locked) as $item) {
            if (! $item->isStockPart() && ! $item->isDirectPurchasePart()) {
                continue;
            }

            $part = Part::query()->whereKey($item->item_id)->lockForUpdate()->firstOrFail();
            $quantity = $this->wholeQuantity($item, $part->name);

            if ($item->isStockPart() && $locked->stock_exported_at === null) {
                $part->reserved_quantity = max(0, $part->reserved_quantity - $quantity);
                $part->save();

                continue;
            }

            $part->stock_quantity += $quantity;
            $part->save();

            StockTransaction::query()->create([
                'part_id' => $part->id,
                'transaction_type' => StockTransactionType::Return,
                'quantity' => $quantity,
                'unit_price' => $item->unit_price,
                'reference_id' => $locked->id,
                'note' => $item->isDirectPurchasePart() ? $reason.': hàng mua ngoài nhập lại kho' : null,
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Bàn giao xe: xuất kho chính thức phần đã giữ chỗ và chốt lãi gộp của lệnh.
     *
     * Tồn không đủ vẫn cho bàn giao (hàng đã lắp lên xe), kho bị âm và trả về cảnh báo để bù phiếu nhập.
     *
     * @return list<string>
     */
    public function completeDelivery(WorkOrder $workOrder, int $userId): array
    {
        $warnings = DB::transaction(function () use ($workOrder, $userId): array {
            $this->assertActor($userId);

            $locked = WorkOrder::query()
                ->whereKey($workOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === WorkOrderStatus::Delivered) {
                throw new DomainException('Lệnh đã được bàn giao.');
            }

            if (! $locked->status->stockIsCommitted()) {
                throw new DomainException('Chỉ bàn giao lệnh đã được khách duyệt.');
            }

            $this->assertNoPendingAddendum($locked);

            if (config('garage.policies.delivery_without_invoice') === 'block' && $locked->uninvoicedAmount() > 0) {
                throw new DomainException('Lệnh chưa có hóa đơn ('.VietnameseMoney::format($locked->uninvoicedAmount()).'). Bấm "Tạo Hóa đơn & Thanh toán" trước rồi mới bàn giao.');
            }

            $warnings = [];
            $totalCost = 0.0;

            foreach ($this->committedItems($locked) as $item) {
                if ($item->isStockPart() && $locked->stock_exported_at === null) {
                    $part = Part::query()->whereKey($item->item_id)->lockForUpdate()->firstOrFail();
                    $quantity = $this->wholeQuantity($item, $part->name);

                    if ($part->stock_quantity < $quantity) {
                        $after = $part->stock_quantity - $quantity;
                        $warnings[] = "Tồn {$part->name} còn {$after} sau khi xuất — cần lập phiếu nhập bù.";
                    }

                    if ((float) $item->cost_price <= 0) {
                        $item->cost_price = $part->cost_price;
                        $item->save();
                    }

                    $part->stock_quantity -= $quantity;
                    $part->reserved_quantity = max(0, $part->reserved_quantity - $quantity);
                    $part->save();

                    StockTransaction::query()->create([
                        'part_id' => $part->id,
                        'transaction_type' => StockTransactionType::ExportWorkOrder,
                        'quantity' => -$quantity,
                        'unit_price' => $item->unit_price,
                        'reference_id' => $locked->id,
                        'created_by' => $userId,
                    ]);
                }

                $totalCost += $item->totalCost();
            }

            $vehicle = Vehicle::query()
                ->whereKey($locked->vehicle_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->reception_odo > $vehicle->current_odo) {
                $vehicle->current_odo = $locked->reception_odo;
                $vehicle->save();
            }

            app(TimeClockService::class)->stopForDelivery($locked);
            $this->syncRecommendations($locked);
            app(PayrollService::class)->snapshot($locked);

            $locked->gross_profit = round($this->revenueBeforeVat($locked) - $totalCost, 2);
            $locked->stock_exported_at ??= now();
            $locked->needs_restock = false;
            $locked->status = WorkOrderStatus::Delivered;
            $locked->delivered_at = now();
            $locked->save();

            $delivered = $locked->fresh(['items', 'customer', 'vehicle']) ?? $locked;
            app(WarrantyService::class)->issueCardsForDelivery($delivered);
            app(CustomerPortalService::class)->ensureFeedbackToken($delivered);
            app(CustomerPortalService::class)->ensureStatusToken($delivered);
            app(LoyaltyService::class)->earnFromDelivery($delivered, $userId);
            app(MessagingService::class)->queueFeedbackRequest($delivered);

            return $warnings;
        });

        $workOrder->refresh();
        app(WebhookService::class)->dispatchDelivered($workOrder);

        return $warnings;
    }

    /**
     * Doanh thu của gara không gồm VAT (VAT thu hộ nhà nước).
     */
    private function revenueBeforeVat(WorkOrder $workOrder): float
    {
        return round(
            (float) $workOrder->total_parts_amount + (float) $workOrder->total_labor_amount - (float) $workOrder->discount_amount,
            2,
        );
    }

    /**
     * @return Collection<int, WorkOrderItem>
     */
    private function approvedItems(WorkOrder $workOrder): Collection
    {
        return $workOrder->items()
            ->where('is_approved', true)
            ->orderBy('item_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Hạng mục khách đã đồng ý và đã chốt giữ kho (không gồm phát sinh còn chờ khách duyệt).
     *
     * @return Collection<int, WorkOrderItem>
     */
    private function committedItems(WorkOrder $workOrder): Collection
    {
        return $workOrder->items()
            ->where('is_approved', true)
            ->where('revision_no', '<=', max(1, (int) $workOrder->approved_revision))
            ->orderBy('item_id')
            ->orderBy('id')
            ->get();
    }

    private function assertNoPendingAddendum(WorkOrder $workOrder): void
    {
        $revision = $workOrder->pendingAddendumRevision();

        if ($revision !== null) {
            throw new DomainException('Còn hạng mục phát sinh đợt '.($revision - 1).' chưa chốt với khách. Bấm "Chốt phát sinh" trước.');
        }
    }

    /**
     * Ghi hạng mục khách từ chối vào bệnh án xe; khuyến cáo cũ được đánh dấu đã làm nếu lần này khách làm.
     */
    private function syncRecommendations(WorkOrder $workOrder): void
    {
        $workOrder->loadMissing('vehicle');
        $items = $workOrder->items()->get();
        $names = $this->itemNames($items);

        foreach ($items->filter(fn (WorkOrderItem $item): bool => $item->is_approved === false) as $item) {
            VehicleRecommendation::query()->firstOrCreate(
                ['work_order_item_id' => $item->id],
                [
                    'vehicle_id' => $workOrder->vehicle_id,
                    'work_order_id' => $workOrder->id,
                    'item_type' => $item->item_type,
                    'item_id' => $item->item_id,
                    'item_name' => $names[$item->id],
                    'revision_no' => $item->revision_no,
                    'decline_reason' => $item->decline_reason,
                    'odo' => $workOrder->reception_odo,
                    'declined_at' => $item->declined_at ?? now(),
                ],
            );
        }

        foreach ($items->filter(fn (WorkOrderItem $item): bool => $item->is_approved !== false) as $item) {
            VehicleRecommendation::query()
                ->open()
                ->where('vehicle_id', $workOrder->vehicle_id)
                ->where('work_order_id', '!=', $workOrder->id)
                ->where('item_type', $item->item_type)
                ->where('item_id', $item->item_id)
                ->update(['resolved_at' => now(), 'resolved_work_order_id' => $workOrder->id]);
        }
    }

    /**
     * @param  Collection<int, WorkOrderItem>  $items
     * @return array<int, string>
     */
    private function itemNames(Collection $items): array
    {
        $parts = Part::query()
            ->whereIn('id', $items->filter(fn (WorkOrderItem $item): bool => $item->item_type === WorkOrderItemType::Part)->pluck('item_id'))
            ->pluck('name', 'id');
        $services = Service::query()
            ->whereIn('id', $items->filter(fn (WorkOrderItem $item): bool => $item->item_type === WorkOrderItemType::Service)->pluck('item_id'))
            ->pluck('name', 'id');

        return $items->mapWithKeys(fn (WorkOrderItem $item): array => [
            $item->id => $item->item_type === WorkOrderItemType::Part
                ? (string) ($parts[$item->item_id] ?? 'Phụ tùng #'.$item->item_id)
                : (string) ($services[$item->item_id] ?? 'Dịch vụ #'.$item->item_id),
        ])->all();
    }

    private function reserveInvoiceNumber(): string
    {
        $prefix = 'INV-'.now()->format('Ymd').'-';

        $lastNumber = Invoice::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $sequence = 1;

        if (is_string($lastNumber) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $lastNumber, $matches) === 1) {
            $sequence = ((int) $matches[1]) + 1;
        }

        if ($sequence > 9999) {
            throw new DomainException('Đã hết mã hóa đơn trong ngày.');
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function assertActor(int $userId): void
    {
        if ($userId < 1 || ! User::query()->whereKey($userId)->exists()) {
            throw new DomainException('Người thực hiện không hợp lệ.');
        }
    }

    private function wholeQuantity(WorkOrderItem $item, string $partName): int
    {
        $quantity = (float) $item->quantity;

        if ($quantity <= 0 || abs($quantity - round($quantity)) > 0.00001) {
            throw new DomainException("Số lượng phụ tùng {$partName} phải là số nguyên dương.");
        }

        return (int) round($quantity);
    }
}
