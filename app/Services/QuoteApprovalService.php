<?php

namespace App\Services;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuoteApprovalService
{
    public function ensureToken(WorkOrder $workOrder): string
    {
        if (filled($workOrder->quote_approval_token)) {
            return (string) $workOrder->quote_approval_token;
        }

        $token = Str::random(48);
        $workOrder->quote_approval_token = $token;
        $workOrder->save();

        return $token;
    }

    public function publicUrl(WorkOrder $workOrder): string
    {
        $token = $this->ensureToken($workOrder);

        return url('/quote/'.$token);
    }

    public function findByToken(string $token): WorkOrder
    {
        $order = WorkOrder::query()
            ->with(['customer', 'vehicle', 'items'])
            ->where('quote_approval_token', $token)
            ->first();

        if (! $order instanceof WorkOrder) {
            throw new DomainException('Link báo giá không hợp lệ hoặc đã hết hạn.');
        }

        return $order;
    }

    /**
     * Dấu của báo giá khách đang xem. Gara sửa hạng mục hoặc giá thì dấu đổi theo.
     */
    public function fingerprint(WorkOrder $order): string
    {
        $order->loadMissing('items');

        return md5((string) json_encode([
            $order->items->sortBy('id')->map(fn (WorkOrderItem $item): array => [
                $item->id, $item->item_type->value, $item->item_id, $item->quantity, $item->unit_price, $item->discount_amount, $item->is_approved, $item->is_outside_insurance,
            ])->values()->all(),
            $order->discount_amount, $order->vat_rate, $order->final_amount, $order->insurance_deductible,
        ]));
    }

    private function assertSeenLatest(WorkOrder $order, ?string $seen): void
    {
        if ($seen !== null && ! hash_equals($this->fingerprint($order), $seen)) {
            throw new DomainException('Gara vừa sửa báo giá này sau khi bạn mở trang. Vui lòng xem lại số tiền rồi bấm lại.');
        }
    }

    /**
     * @param  ?string  $seen  dấu của báo giá trên trang khách đang mở (fingerprint)
     */
    public function approveByCustomer(string $token, ?string $seen = null): WorkOrder
    {
        return DB::transaction(function () use ($token, $seen): WorkOrder {
            $order = WorkOrder::query()->where('quote_approval_token', $token)->lockForUpdate()->first();

            if (! $order instanceof WorkOrder) {
                throw new DomainException('Link báo giá không hợp lệ.');
            }

            // Mạng chậm, khách bấm hai lần: lần sau vẫn là đã duyệt, không báo lỗi.
            if ($order->status === WorkOrderStatus::CustomerApproved && $order->quote_approved_at !== null) {
                return $order;
            }

            if ($order->status !== WorkOrderStatus::Quoted) {
                throw new DomainException('Báo giá không còn chờ duyệt (trạng thái: '.$order->status->getLabel().').');
            }

            if ($order->quote_rejected_at !== null) {
                throw new DomainException('Khách đã từ chối báo giá này trước đó.');
            }

            $this->assertSeenLatest($order, $seen);

            $actorId = (int) ($order->service_advisor_id
                ?: User::query()->where('role', 'admin')->value('id')
                ?: 0);

            $warnings = app(WorkOrderService::class)->approveWorkOrder($order, $actorId);

            $order->refresh();
            $order->quote_approved_at = now();
            $order->quote_approved_via = 'remote_link';
            $order->save();

            unset($warnings);

            return $order;
        });
    }

    public function rejectByCustomer(string $token, ?string $reason = null, ?string $seen = null): WorkOrder
    {
        return DB::transaction(function () use ($token, $reason, $seen): WorkOrder {
            $order = WorkOrder::query()->where('quote_approval_token', $token)->lockForUpdate()->first();

            if (! $order instanceof WorkOrder) {
                throw new DomainException('Link báo giá không hợp lệ.');
            }

            if ($order->status === WorkOrderStatus::Diagnosing && $order->quote_rejected_at !== null) {
                return $order;
            }

            if ($order->status !== WorkOrderStatus::Quoted) {
                throw new DomainException('Báo giá không còn chờ duyệt (trạng thái: '.$order->status->getLabel().').');
            }

            $this->assertSeenLatest($order, $seen);

            $order->quote_rejected_at = now();
            $order->quote_reject_reason = filled($reason) ? trim($reason) : null;
            $order->status = WorkOrderStatus::Diagnosing;
            $order->save();

            return $order;
        });
    }
}
