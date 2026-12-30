<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockTransactionType;
use App\Enums\SupplierBillStatus;
use App\Enums\SupplierPaymentMethod;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chuỗi mua hàng: PO → phiếu nhập → cập nhật tồn/giá vốn → công nợ NCC.
 */
class PurchasingService
{
    public function nextPurchaseOrderCode(): string
    {
        return $this->nextDailyCode(PurchaseOrder::class, 'PO-');
    }

    public function nextGoodsReceiptCode(): string
    {
        return $this->nextDailyCode(GoodsReceipt::class, 'GR-');
    }

    public function markOrdered(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw new DomainException('Chỉ đơn nháp mới được chuyển sang Đã đặt.');
            }

            if ($locked->items->isEmpty()) {
                throw new DomainException('Đơn mua phải có ít nhất một dòng phụ tùng.');
            }

            $locked->status = PurchaseOrderStatus::Ordered;
            $locked->ordered_at = now();
            $locked->subtotal = round((float) $locked->items->sum(fn (PurchaseOrderItem $item): float => $item->lineTotal()), 2);
            $locked->save();

            return $locked->fresh(['items', 'supplier']) ?? $locked;
        });
    }

    public function cancelPurchaseOrder(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::PartiallyReceived], true)) {
                throw new DomainException('Đơn đã có nhập kho thì không hủy được. Hãy nhập điều chỉnh nếu cần.');
            }

            if ($locked->status === PurchaseOrderStatus::Canceled) {
                return $locked;
            }

            $locked->status = PurchaseOrderStatus::Canceled;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Nhà cung cấp hết hàng, không giao nốt: chốt đơn, phần chưa giao thôi tính là hàng đang về.
     */
    public function closePurchaseOrder(PurchaseOrder $order, string $reason, int $userId): PurchaseOrder
    {
        if (blank($reason)) {
            throw new DomainException('Cần nhập lý do chốt đơn.');
        }

        return DB::transaction(function () use ($order, $reason, $userId): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::PartiallyReceived) {
                throw new DomainException('Chỉ chốt đơn đã nhập một phần. Đơn này đang ở "'.$locked->status->getLabel().'".');
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $userId,
                'close_reason' => trim($reason),
            ]);

            return $locked;
        });
    }

    /**
     * Hủy phiếu nhập gõ nhầm: trừ lại tồn, tính lại giá vốn, bỏ khoản nợ. Đã trả tiền cho nhà cung cấp thì không hủy được.
     *
     * @return list<string> Phụ tùng bị âm kho sau khi hủy (hàng đã xuất bớt), cần nhập lại phiếu đúng.
     */
    public function cancelGoodsReceipt(GoodsReceipt $receipt, string $reason, int $userId): array
    {
        if (blank($reason)) {
            throw new DomainException('Cần nhập lý do hủy phiếu.');
        }

        return DB::transaction(function () use ($receipt, $reason, $userId): array {
            /** @var GoodsReceipt $locked */
            $locked = GoodsReceipt::query()->whereKey($receipt->id)->lockForUpdate()->with(['items', 'bill.payments'])->firstOrFail();

            if ($locked->cancelled_at !== null) {
                throw new DomainException('Phiếu '.$locked->code.' đã được hủy rồi.');
            }

            if ($locked->bill !== null && ((float) $locked->bill->paid_amount > 0 || $locked->bill->payments->isNotEmpty())) {
                throw new DomainException('Phiếu '.$locked->code.' đã trả tiền cho nhà cung cấp nên không hủy được.');
            }

            $negative = [];

            foreach ($locked->items as $item) {
                $part = $this->reverseStockImport($item, $locked, $userId);

                if ($part->stock_quantity < 0) {
                    $negative[$part->id] = $part->name.': '.$part->stock_quantity;
                }

                if ($item->purchase_order_item_id !== null) {
                    $line = PurchaseOrderItem::query()->whereKey($item->purchase_order_item_id)->lockForUpdate()->first();
                    $line?->update(['quantity_received' => max(0, round((float) $line->quantity_received - (float) $item->quantity, 2))]);
                }
            }

            $locked->bill?->delete();
            $locked->update(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => trim($reason)]);
            $locked->purchaseOrder?->load('items')->refreshReceiveStatus();

            ActivityLogger::log(
                ActivityEvent::GoodsReceiptCancelled,
                $locked,
                "Hủy phiếu nhập {$locked->code} (".VietnameseMoney::format($locked->total_amount).'): '.trim($reason),
                ['goods_receipt_id' => $locked->id, 'total_amount' => (float) $locked->total_amount, 'reason' => trim($reason)],
            );

            return array_values($negative);
        });
    }

    private function reverseStockImport(GoodsReceiptItem $item, GoodsReceipt $receipt, int $userId): Part
    {
        /** @var Part $part */
        $part = Part::query()->whereKey($item->part_id)->lockForUpdate()->firstOrFail();
        $quantity = (int) round((float) $item->quantity);
        $left = $part->stock_quantity - $quantity;

        if (config('garage.purchasing.cost_method') === 'last_purchase') {
            $previous = GoodsReceiptItem::query()
                ->where('part_id', $part->id)
                ->where('goods_receipt_id', '!=', $receipt->id)
                ->whereHas('goodsReceipt', fn (Builder $query): Builder => $query->notCancelled())
                ->latest('id')
                ->value('unit_cost');
            $part->cost_price = $previous ?? $part->cost_price;
        } elseif ($left > 0) {
            // Tách phần nhập nhầm ra khỏi giá bình quân. Ra số âm nghĩa là hàng cũ đã xuất gần hết, giữ giá hiện tại.
            $cost = (($part->stock_quantity * (float) $part->cost_price) - ($quantity * (float) $item->unit_cost)) / $left;
            $part->cost_price = $cost > 0 ? round($cost, 2) : $part->cost_price;
        }

        $part->stock_quantity = $left;
        $part->save();

        StockTransaction::query()->create([
            'part_id' => $part->id,
            'transaction_type' => StockTransactionType::Import,
            'quantity' => -$quantity,
            'unit_price' => $item->unit_cost,
            'reference_id' => $receipt->id,
            'note' => 'Hủy phiếu '.$receipt->code,
            'created_by' => $userId,
        ]);

        return $part;
    }

    /**
     * Phiếu đã nhập cùng số hóa đơn của nhà cung cấp này. Cùng một đơn mua thì hóa đơn giao nhiều đợt là bình thường, không tính.
     */
    public function duplicateInvoice(int $supplierId, ?string $invoiceNo, ?int $purchaseOrderId = null): ?GoodsReceipt
    {
        $number = mb_strtolower(trim((string) $invoiceNo));

        if ($number === '' || $supplierId === 0) {
            return null;
        }

        return GoodsReceipt::query()
            ->notCancelled()
            ->where('supplier_id', $supplierId)
            ->whereRaw('lower(trim(invoice_no_supplier)) = ?', [$number])
            ->when($purchaseOrderId, fn (Builder $query, int $id): Builder => $query
                ->where(fn (Builder $query): Builder => $query->whereNull('purchase_order_id')->orWhere('purchase_order_id', '!=', $id)))
            ->latest('id')
            ->first();
    }

    /**
     * @param  list<array{part_id:int, quantity:float|int|string, unit_cost:float|int|string, purchase_order_item_id?:int|null}>  $lines
     */
    public function receiveGoods(
        Supplier $supplier,
        array $lines,
        int $userId,
        ?PurchaseOrder $purchaseOrder = null,
        ?string $invoiceNo = null,
        ?Carbon $invoiceDate = null,
        ?string $notes = null,
        ?int $vatRate = null,
        ?Carbon $receivedAt = null,
    ): GoodsReceipt {
        if ($lines === []) {
            throw new DomainException('Phải nhập ít nhất một phụ tùng với số lượng lớn hơn 0.');
        }

        $vatRate ??= 8;
        $receivedAt ??= now();

        return DB::transaction(function () use (
            $supplier,
            $lines,
            $userId,
            $purchaseOrder,
            $invoiceNo,
            $invoiceDate,
            $notes,
            $vatRate,
            $receivedAt,
        ): GoodsReceipt {
            $po = null;

            if ($purchaseOrder instanceof PurchaseOrder) {
                /** @var PurchaseOrder $po */
                $po = PurchaseOrder::query()->whereKey($purchaseOrder->id)->lockForUpdate()->with('items.part')->firstOrFail();

                if (! $po->status->canReceive()) {
                    throw new DomainException('Đơn mua ở trạng thái "'.$po->status->getLabel().'" không nhận hàng được.');
                }

                if ((int) $po->supplier_id !== (int) $supplier->id) {
                    throw new DomainException('NCC trên phiếu nhập phải trùng NCC của đơn mua.');
                }
            }

            $duplicate = config('garage.policies.duplicate_supplier_invoice') === 'block'
                ? $this->duplicateInvoice((int) $supplier->id, $invoiceNo, $po?->id)
                : null;

            if ($duplicate instanceof GoodsReceipt) {
                throw new DomainException('Số hóa đơn '.trim((string) $invoiceNo).' của nhà cung cấp này đã nhập ở phiếu '.$duplicate->code.'.');
            }

            $receipt = GoodsReceipt::query()->create([
                'code' => $this->reserveDailyCode(GoodsReceipt::class, 'GR-'),
                'supplier_id' => $supplier->id,
                'purchase_order_id' => $po?->id,
                'received_at' => $receivedAt,
                'invoice_no_supplier' => filled($invoiceNo) ? $invoiceNo : null,
                'invoice_date' => $invoiceDate,
                'vat_rate' => $vatRate,
                'notes' => filled($notes) ? $notes : null,
                'created_by' => $userId,
            ]);

            $amountBeforeVat = 0.0;

            foreach ($lines as $line) {
                $partId = (int) $line['part_id'];
                $quantity = round((float) $line['quantity'], 2);
                $unitCost = round((float) $line['unit_cost'], 2);
                $poItemId = isset($line['purchase_order_item_id']) ? (int) $line['purchase_order_item_id'] : null;

                if ($quantity <= 0) {
                    throw new DomainException('Số lượng nhập phải lớn hơn 0.');
                }

                // Tồn kho đếm theo số nguyên: nhập 1,5 sẽ cộng tồn 2 mà nợ chỉ tính 1,5.
                if (abs($quantity - round($quantity)) > 0.001) {
                    throw new DomainException('Số lượng nhập phải là số nguyên.');
                }

                if ($unitCost < 0) {
                    throw new DomainException('Giá nhập không được âm.');
                }

                $poItem = null;

                if ($poItemId) {
                    if (! $po instanceof PurchaseOrder) {
                        throw new DomainException('Dòng nhập gắn PO item nhưng không có đơn mua.');
                    }

                    $poItem = $po->items->firstWhere('id', $poItemId);

                    if (! $poItem instanceof PurchaseOrderItem) {
                        throw new DomainException('Dòng đơn mua #'.$poItemId.' không thuộc đơn này.');
                    }

                    if ((int) $poItem->part_id !== $partId) {
                        throw new DomainException('Phụ tùng nhập không khớp dòng đơn mua.');
                    }

                    $remaining = $poItem->remainingQuantity();

                    if ($quantity - $remaining > 0.001) {
                        throw new DomainException('Nhập quá số đã đặt: '.($poItem->part?->sku ?? 'phụ tùng').' chỉ còn '.$remaining.'.');
                    }
                }

                $lineTotal = round($quantity * $unitCost, 2);
                $amountBeforeVat += $lineTotal;

                $receiptItem = GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'part_id' => $partId,
                    'purchase_order_item_id' => $poItem?->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                ]);

                $this->applyStockImport($partId, $quantity, $unitCost, $receipt, $userId);

                if ($poItem instanceof PurchaseOrderItem) {
                    $poItem->quantity_received = round((float) $poItem->quantity_received + $quantity, 2);
                    $poItem->save();
                }

                unset($receiptItem);
            }

            // Tròn đồng, để số nợ hiện trên màn hình đúng bằng số phải trả.
            $vatAmount = round($amountBeforeVat * $vatRate / 100);
            $total = round($amountBeforeVat + $vatAmount, 2);

            $receipt->update([
                'amount_before_vat' => $amountBeforeVat,
                'vat_amount' => $vatAmount,
                'total_amount' => $total,
            ]);

            if ($po instanceof PurchaseOrder) {
                $po->refreshReceiveStatus();
            }

            $this->createBillFromReceipt($receipt->fresh(['supplier']) ?? $receipt);

            ActivityLogger::log(
                ActivityEvent::GoodsReceived,
                $receipt,
                "Nhập kho {$receipt->code}: ".VietnameseMoney::format($total).' (NCC '.$supplier->name.')',
                [
                    'goods_receipt_id' => $receipt->id,
                    'supplier_id' => $supplier->id,
                    'purchase_order_id' => $po?->id,
                    'total_amount' => $total,
                ],
            );

            return $receipt->fresh(['items', 'supplier', 'bill']) ?? $receipt;
        });
    }

    /**
     * Nhận hàng theo đúng phần còn lại của PO (mặc định đủ số còn lại, giá theo PO).
     *
     * @param  array<int, array{quantity?:float|int|string, unit_cost?:float|int|string}>  $overrides  key = purchase_order_item_id
     */
    public function receiveFromPurchaseOrder(
        PurchaseOrder $order,
        int $userId,
        array $overrides = [],
        ?string $invoiceNo = null,
        ?Carbon $invoiceDate = null,
        ?string $notes = null,
        ?int $vatRate = null,
    ): GoodsReceipt {
        $order->loadMissing(['items', 'supplier']);

        if (! $order->supplier instanceof Supplier) {
            throw new DomainException('Đơn mua chưa có nhà cung cấp.');
        }

        $lines = [];

        foreach ($order->items as $item) {
            $remaining = $item->remainingQuantity();
            $override = $overrides[$item->id] ?? [];
            $qty = array_key_exists('quantity', $override)
                ? round((float) $override['quantity'], 2)
                : $remaining;

            if ($qty <= 0) {
                continue;
            }

            $lines[] = [
                'part_id' => (int) $item->part_id,
                'quantity' => $qty,
                'unit_cost' => array_key_exists('unit_cost', $override)
                    ? round((float) $override['unit_cost'], 2)
                    : (float) $item->unit_cost,
                'purchase_order_item_id' => $item->id,
            ];
        }

        return $this->receiveGoods(
            $order->supplier,
            $lines,
            $userId,
            $order,
            $invoiceNo,
            $invoiceDate,
            $notes,
            $vatRate,
        );
    }

    public function recordSupplierPayment(
        SupplierBill $bill,
        int|float|string $amount,
        SupplierPaymentMethod $method,
        int $userId,
        ?string $reference = null,
        ?string $notes = null,
        ?Carbon $paidAt = null,
    ): SupplierPayment {
        $pay = round((float) $amount, 2);

        if ($pay <= 0) {
            throw new DomainException('Số tiền thanh toán phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($bill, $pay, $method, $userId, $reference, $notes, $paidAt): SupplierPayment {
            /** @var SupplierBill $locked */
            $locked = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $outstanding = $locked->outstandingAmount();

            if ($outstanding <= 0) {
                throw new DomainException('Khoản nợ này đã trả đủ.');
            }

            // Nợ cũ còn lẻ dưới 1 đồng: màn hình hiện số tròn, trả đúng số đó là trả hết.
            if (abs($pay - $outstanding) < 1) {
                $pay = $outstanding;
            }

            if ($pay - $outstanding > 0.001) {
                throw new DomainException('Số tiền vượt công nợ còn lại ('.VietnameseMoney::format($outstanding).').');
            }

            $payment = SupplierPayment::query()->create([
                'supplier_bill_id' => $locked->id,
                'amount' => $pay,
                'method' => $method,
                'paid_at' => $paidAt ?? now(),
                'reference' => filled($reference) ? $reference : null,
                'created_by' => $userId,
                'notes' => filled($notes) ? $notes : null,
            ]);

            $locked->paid_amount = round((float) $locked->paid_amount + $pay, 2);
            $locked->status = SupplierBillStatus::for((float) $locked->total_amount, (float) $locked->paid_amount);
            $locked->save();

            if ($method === SupplierPaymentMethod::Cash) {
                app(CashService::class)->recordSupplierCashPayment($payment, $userId);
            }

            return $payment;
        });
    }

    private function createBillFromReceipt(GoodsReceipt $receipt): SupplierBill
    {
        $supplier = $receipt->supplier;

        if (! $supplier instanceof Supplier) {
            throw new DomainException('Phiếu nhập thiếu nhà cung cấp.');
        }

        $dueDate = null;
        $terms = (int) $supplier->payment_terms_days;
        $billDate = $receipt->invoice_date?->toDateString()
            ?? ($receipt->received_at ?? now())->copy()->timezone((string) config('garage.timezone'))->toDateString();

        if ($terms > 0) {
            $dueDate = Carbon::parse($billDate)->addDays($terms)->toDateString();
        }

        return SupplierBill::query()->create([
            'supplier_id' => $supplier->id,
            'goods_receipt_id' => $receipt->id,
            'bill_number' => $receipt->invoice_no_supplier,
            'bill_date' => $billDate,
            'due_date' => $dueDate,
            'vat_rate' => $receipt->vat_rate,
            'amount_before_vat' => $receipt->amount_before_vat,
            'vat_amount' => $receipt->vat_amount,
            'total_amount' => $receipt->total_amount,
            'paid_amount' => 0,
            'status' => SupplierBillStatus::for((float) $receipt->total_amount, 0),
            'notes' => 'Tự tạo từ phiếu nhập '.$receipt->code,
        ]);
    }

    private function applyStockImport(int $partId, float $quantity, float $unitCost, GoodsReceipt $receipt, int $userId): void
    {
        /** @var Part $part */
        $part = Part::query()->whereKey($partId)->lockForUpdate()->firstOrFail();

        // Tồn `parts.stock_quantity` đang là integer (đồng bộ với xuất kho RO).
        $qtyInt = (int) round($quantity);

        if ($qtyInt < 1) {
            throw new DomainException('Số lượng nhập quy đổi ra tồn kho phải ≥ 1 (làm tròn).');
        }

        $beforeQty = (int) $part->stock_quantity;
        $beforeCost = (float) $part->cost_price;
        $method = (string) config('garage.purchasing.cost_method', 'weighted_average');

        if ($method === 'last_purchase') {
            $part->cost_price = $unitCost;
        } else {
            // Kho đang âm (xuất trước, nhập bù sau) thì không còn hàng cũ để tính bình quân.
            $oldQty = max(0, $beforeQty);
            $part->cost_price = round((($oldQty * $beforeCost) + ($qtyInt * $unitCost)) / ($oldQty + $qtyInt), 2);
        }

        $part->stock_quantity = $beforeQty + $qtyInt;
        $part->save();

        StockTransaction::query()->create([
            'part_id' => $part->id,
            'transaction_type' => StockTransactionType::Import,
            'quantity' => $qtyInt,
            'unit_price' => $unitCost,
            'reference_id' => $receipt->id,
            'note' => 'Nhập từ phiếu '.$receipt->code,
            'created_by' => $userId,
        ]);
    }

    /**
     * @param  class-string<PurchaseOrder|GoodsReceipt>  $modelClass
     */
    private function nextDailyCode(string $modelClass, string $prefixStem): string
    {
        return DB::transaction(fn (): string => $this->reserveDailyCode($modelClass, $prefixStem));
    }

    /**
     * @param  class-string<PurchaseOrder|GoodsReceipt>  $modelClass
     */
    private function reserveDailyCode(string $modelClass, string $prefixStem): string
    {
        $prefix = $prefixStem.now()->format('Ymd').'-';

        $lastCode = $modelClass::query()
            ->where('code', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('code')
            ->value('code');

        $sequence = 1;

        if (is_string($lastCode) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $lastCode, $matches) === 1) {
            $sequence = ((int) $matches[1]) + 1;
        }

        if ($sequence > 9999) {
            throw new DomainException('Đã hết mã '.$prefixStem.' trong ngày.');
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
