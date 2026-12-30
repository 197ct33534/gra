<?php

namespace App\Services;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\CashSessionStatus;
use App\Enums\CreditNoteStatus;
use App\Enums\PaymentMethod;
use App\Enums\StockTransactionType;
use App\Enums\WorkOrderItemType;
use App\Models\CashMovement;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Support\Facades\DB;

class CreditNoteService
{
    public function nextCode(): string
    {
        return DB::transaction(function (): string {
            $prefix = 'CN-'.now()->format('Ymd').'-';
            $last = CreditNote::query()
                ->where('code', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('code')
                ->value('code');

            $sequence = 1;
            if (is_string($last) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $last, $m) === 1) {
                $sequence = ((int) $m[1]) + 1;
            }

            if ($sequence > 9999) {
                throw new DomainException('Đã hết mã credit note trong ngày.');
            }

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        });
    }

    public function issue(
        Invoice $invoice,
        int|float|string $amount,
        string $reason,
        int $userId,
        bool $restock = false,
        ?string $notes = null,
        ?PaymentMethod $refundMethod = null,
    ): CreditNote {
        $value = round((float) $amount, 2);

        if ($value <= 0) {
            throw new DomainException('Số tiền hoàn phải lớn hơn 0.');
        }

        if (! filled($reason)) {
            throw new DomainException('Cần nhập lý do hoàn tiền.');
        }

        return DB::transaction(function () use ($invoice, $value, $reason, $userId, $restock, $notes, $refundMethod): CreditNote {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->with('workOrder.items')->firstOrFail();

            if ((float) $locked->paid_amount <= 0) {
                throw new DomainException('Hóa đơn chưa thu tiền — không lập credit note.');
            }

            if ($value - (float) $locked->paid_amount > 0.001) {
                throw new DomainException('Số hoàn vượt số đã thu ('.VietnameseMoney::format($locked->paid_amount).').');
            }

            $blocked = $restock ? self::restockBlockReason($locked->workOrder) : null;

            if ($blocked !== null) {
                throw new DomainException($blocked);
            }

            $method = $refundMethod ?? $locked->payment_method;

            // Giảm cả số đã thu lẫn số phải thu: khách được hoàn tiền thì không thành còn nợ.
            $locked->paid_amount = round((float) $locked->paid_amount - $value, 2);
            $locked->credited_amount = round((float) $locked->credited_amount + $value, 2);
            $locked->syncPaymentStatus();
            $locked->notes = trim(($locked->notes ? $locked->notes."\n" : '').'Credit note: -'.VietnameseMoney::format($value).' ('.$method->getLabel().') — '.$reason);
            $locked->save();

            if ($method === PaymentMethod::Cash && config('garage.cash.require_open_session_for_cash', true)) {
                app(CashService::class)->recordInvoiceCashRefund($locked, $value, $userId);
            }

            $code = $this->nextCode();

            if ($restock) {
                $this->restockFromWorkOrder($locked->workOrder, $userId, $code);
            }

            return CreditNote::query()->create([
                'code' => $code,
                'invoice_id' => $locked->id,
                'work_order_id' => $locked->work_order_id,
                'amount' => $value,
                'refund_method' => $method,
                'reason' => $reason,
                'restock' => $restock,
                'status' => CreditNoteStatus::Issued,
                'created_by' => $userId,
                'issued_at' => now(),
                'notes' => filled($notes) ? $notes : null,
            ]);
        });
    }

    /**
     * Hủy phiếu lập sai: hóa đơn, kho và ca quỹ trở lại như trước khi lập phiếu.
     *
     * @return bool ca quỹ có được ghi thu lại không (false nếu ca lập phiếu đã đóng, hoặc phiếu không trả tiền mặt)
     */
    public function void(CreditNote $note, string $reason, int $userId): bool
    {
        if (blank($reason)) {
            throw new DomainException('Cần nhập lý do hủy phiếu.');
        }

        return DB::transaction(function () use ($note, $reason, $userId): bool {
            $locked = CreditNote::query()->whereKey($note->getKey())->lockForUpdate()->with('workOrder.items')->firstOrFail();

            if ($locked->status !== CreditNoteStatus::Issued) {
                throw new DomainException('Phiếu '.$locked->code.' đã được hủy rồi.');
            }

            $invoice = Invoice::query()->whereKey($locked->invoice_id)->lockForUpdate()->firstOrFail();

            if ($locked->restock) {
                $this->takeBackRestock($locked, $userId);
            }

            $amount = (float) $locked->amount;
            $invoice->paid_amount = round((float) $invoice->paid_amount + $amount, 2);
            $invoice->credited_amount = max(0, round((float) $invoice->credited_amount - $amount, 2));
            // Trả lại đúng ngày lập phiếu, để doanh thu ngày đó không bị trừ nhầm.
            $invoice->receivedAt = $locked->issued_at;
            $invoice->syncPaymentStatus();
            $invoice->notes = trim(($invoice->notes ? $invoice->notes."\n" : '').'Hủy phiếu '.$locked->code.' (+'.VietnameseMoney::format($amount).') — '.trim($reason));
            $invoice->save();

            $locked->update([
                'status' => CreditNoteStatus::Void,
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => trim($reason),
            ]);

            return $this->reverseCashRefund($locked, $invoice, $userId);
        });
    }

    /**
     * Ca lập phiếu còn mở thì ghi thu lại cho két khớp. Ca đã đóng thì số lệch đã nằm trong biên bản đóng ca, không cộng vào ca hôm nay.
     */
    private function reverseCashRefund(CreditNote $note, Invoice $invoice, int $userId): bool
    {
        if ($note->refund_method !== PaymentMethod::Cash) {
            return false;
        }

        $paidOut = CashMovement::query()
            ->where('category', CashMovementCategory::InvoiceRefund)
            ->where('direction', CashMovementDirection::Out)
            ->where('reference_type', $invoice->getMorphClass())
            ->where('reference_id', $invoice->id)
            ->where('amount', $note->amount)
            ->where('occurred_at', '>=', $note->issued_at->copy()->subMinute())
            ->with('session')
            ->oldest('id')
            ->first();

        if ($paidOut?->session?->status !== CashSessionStatus::Open) {
            return false;
        }

        app(CashService::class)->recordMovement(
            $paidOut->session,
            CashMovementDirection::In,
            $note->amount,
            CashMovementCategory::InvoiceRefund,
            $userId,
            $invoice,
            'Hủy phiếu '.$note->code.' — HĐ '.$invoice->invoice_number,
        );

        return true;
    }

    private function takeBackRestock(CreditNote $note, int $userId): void
    {
        foreach ($this->restockableItems($note->workOrder) as $partId => $quantity) {
            $part = Part::query()->whereKey($partId)->lockForUpdate()->first();

            if (! $part instanceof Part) {
                continue;
            }

            if ($part->availableQuantity() < $quantity) {
                throw new DomainException("Không hủy được: {$part->name} đã hoàn kho {$quantity} nhưng kho chỉ còn {$part->availableQuantity()} chưa hứa cho xe nào. Hàng đã dùng cho xe khác.");
            }

            $part->stock_quantity -= $quantity;
            $part->save();

            StockTransaction::query()->create([
                'part_id' => $part->id,
                'transaction_type' => StockTransactionType::Return,
                'quantity' => -$quantity,
                'unit_price' => $note->workOrder->items->firstWhere('item_id', $part->id)?->unit_price ?? 0,
                'reference_id' => $note->work_order_id,
                'note' => 'Hủy phiếu điều chỉnh giảm '.$note->code.': lấy lại hàng đã hoàn kho',
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * @return array<int, int> id phụ tùng => số lượng đã hoàn kho
     */
    private function restockableItems(?WorkOrder $order): array
    {
        $quantities = [];

        foreach ($order?->items ?? [] as $item) {
            if ($item->is_approved && $item->isStockPart()) {
                $quantities[(int) $item->item_id] = ($quantities[(int) $item->item_id] ?? 0) + (int) round((float) $item->quantity);
            }
        }

        return array_filter($quantities);
    }

    /**
     * Vì sao không hoàn kho được cho lệnh này (null nếu được): hàng phải đã xuất, và chỉ hoàn một lần.
     */
    public static function restockBlockReason(?WorkOrder $order): ?string
    {
        if (! $order instanceof WorkOrder || $order->stock_exported_at === null) {
            return 'Phụ tùng của lệnh này chưa xuất khỏi kho nên không có gì để hoàn kho.';
        }

        $code = CreditNote::query()
            ->where('work_order_id', $order->id)
            ->where('restock', true)
            ->where('status', CreditNoteStatus::Issued)
            ->value('code');

        return $code === null ? null : 'Phụ tùng của lệnh này đã hoàn kho ở phiếu '.$code.'.';
    }

    private function restockFromWorkOrder(?WorkOrder $order, int $userId, string $code): void
    {
        if (! $order instanceof WorkOrder) {
            return;
        }

        foreach ($order->items as $item) {
            if ($item->item_type !== WorkOrderItemType::Part || ! $item->is_approved || ! $item->isStockPart()) {
                continue;
            }

            $part = Part::query()->whereKey($item->item_id)->lockForUpdate()->first();
            if (! $part instanceof Part) {
                continue;
            }

            $qty = (int) round((float) $item->quantity);
            if ($qty < 1) {
                continue;
            }

            $part->stock_quantity += $qty;
            $part->save();

            StockTransaction::query()->create([
                'part_id' => $part->id,
                'transaction_type' => StockTransactionType::Return,
                'quantity' => $qty,
                'unit_price' => $item->unit_price,
                'reference_id' => $order->id,
                'note' => 'Hoàn kho theo phiếu điều chỉnh giảm '.$code,
                'created_by' => $userId,
            ]);
        }
    }
}
