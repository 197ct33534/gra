<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReorderService
{
    /**
     * Phụ tùng chạm ngưỡng và số nên nhập thêm. Số đã nằm trong đơn mua chưa về (kể cả đơn nháp) được trừ ra
     * để không đặt trùng; dòng vẫn hiện, kèm mã đơn, vì hàng chưa về kho thì vẫn đang thiếu.
     *
     * @return Collection<int, array{part: Part, available: int, incoming: int, incoming_codes: list<string>, suggest_qty: int, gap: int}>
     */
    public function suggestions(): Collection
    {
        $parts = Part::query()->lowStock()->with(['category', 'branch'])->orderBy('name')->get();
        $onOrder = $this->openOrderItems($parts->modelKeys());

        return $parts->map(function (Part $part) use ($onOrder): array {
            $available = $part->availableQuantity();
            $min = (int) $part->min_stock_alert;
            $items = $onOrder->get($part->id, collect());
            $incoming = (int) ceil($items->sum(fn (PurchaseOrderItem $item): float => $item->remainingQuantity()));

            return [
                'part' => $part,
                'available' => $available,
                'incoming' => $incoming,
                'incoming_codes' => $items->map(fn (PurchaseOrderItem $item): string => $item->purchaseOrder->code.($item->purchaseOrder->status === PurchaseOrderStatus::Draft ? ' (nháp)' : ''))->unique()->values()->all(),
                'suggest_qty' => max(0, max($min * 2 - $available, $min, 1) - $incoming),
                'gap' => max(0, $min - $available),
            ];
        })->values();
    }

    /**
     * Dòng đơn mua chưa nhận đủ, gom theo phụ tùng.
     *
     * @param  list<int>  $partIds
     * @return Collection<int, Collection<int, PurchaseOrderItem>>
     */
    private function openOrderItems(array $partIds): Collection
    {
        return PurchaseOrderItem::query()
            ->with('purchaseOrder')
            ->whereIn('part_id', $partIds)
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->whereHas('purchaseOrder', fn (Builder $query): Builder => $query->whereIn('status', [
                PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered, PurchaseOrderStatus::PartiallyReceived,
            ]))
            ->orderBy('id')
            ->get()
            ->groupBy('part_id');
    }

    /**
     * @param  list<array{part_id: int, quantity: int|float}>  $lines
     */
    public function createDraftPurchaseOrder(Supplier $supplier, array $lines, int $userId, ?string $notes = null): PurchaseOrder
    {
        if ($lines === []) {
            throw new DomainException('Chọn ít nhất một phụ tùng để tạo đơn mua.');
        }

        return DB::transaction(function () use ($supplier, $lines, $userId, $notes): PurchaseOrder {
            $order = PurchaseOrder::query()->create([
                'code' => app(PurchasingService::class)->nextPurchaseOrderCode(),
                'supplier_id' => $supplier->id,
                'status' => PurchaseOrderStatus::Draft,
                'notes' => $notes ?? 'Tạo từ đề xuất nhập hàng (tồn thấp)',
                'created_by' => $userId,
                'subtotal' => 0,
            ]);

            $subtotal = 0.0;
            $created = 0;
            foreach ($lines as $line) {
                $part = Part::query()->whereKey((int) $line['part_id'])->first();
                if (! $part instanceof Part) {
                    continue;
                }
                $qty = max(1, (float) $line['quantity']);
                $unitCost = (float) $part->cost_price;
                PurchaseOrderItem::query()->create([
                    'purchase_order_id' => $order->id,
                    'part_id' => $part->id,
                    'quantity_ordered' => $qty,
                    'quantity_received' => 0,
                    'unit_cost' => $unitCost,
                ]);
                $subtotal += round($qty * $unitCost, 2);
                $created++;
            }

            if ($created === 0) {
                throw new DomainException('Không tìm thấy phụ tùng đã chọn, tải lại trang rồi chọn lại.');
            }

            $order->subtotal = round($subtotal, 2);
            $order->save();

            return $order->fresh(['items', 'supplier']) ?? $order;
        });
    }
}
