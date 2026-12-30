<?php

namespace App\Services;

use App\Models\WorkOrder;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerPortalService
{
    public function ensureStatusToken(WorkOrder $workOrder): string
    {
        if (filled($workOrder->status_token)) {
            return (string) $workOrder->status_token;
        }

        return $this->issueToken($workOrder, 'status_token');
    }

    public function statusUrl(WorkOrder $workOrder): string
    {
        return url('/status/'.$this->ensureStatusToken($workOrder));
    }

    public function findByStatusToken(string $token): WorkOrder
    {
        $order = WorkOrder::query()
            ->with(['customer', 'vehicle', 'items'])
            ->where('status_token', $token)
            ->first();

        if (! $order instanceof WorkOrder) {
            throw new DomainException('Link theo dõi không hợp lệ.');
        }

        return $order;
    }

    public function ensureFeedbackToken(WorkOrder $workOrder): string
    {
        if (filled($workOrder->feedback_token)) {
            return (string) $workOrder->feedback_token;
        }

        return $this->issueToken($workOrder, 'feedback_token');
    }

    private function issueToken(WorkOrder $order, string $column): string
    {
        // Có thể được gọi ngay trong sự kiện updated. Không lưu lại cả lệnh và phát sự kiện lần hai.
        $query = WorkOrder::query()->whereKey($order->getKey());
        (clone $query)->where(fn ($q) => $q->whereNull($column)->orWhere($column, ''))
            ->update([$column => Str::random(48)]);
        $token = $query->value($column);
        if (blank($token)) {
            throw new DomainException('Không thể tạo liên kết cho lệnh này.');
        }
        $order->setAttribute($column, $token)->syncOriginalAttribute($column);

        return $token;
    }

    public function feedbackUrl(WorkOrder $workOrder): string
    {
        return url('/feedback/'.$this->ensureFeedbackToken($workOrder));
    }

    public function findByFeedbackToken(string $token): WorkOrder
    {
        $order = WorkOrder::query()
            ->with(['customer', 'vehicle'])
            ->where('feedback_token', $token)
            ->first();

        if (! $order instanceof WorkOrder) {
            throw new DomainException('Link đánh giá không hợp lệ.');
        }

        return $order;
    }

    public function submitFeedback(string $token, int $score, ?string $comment = null): WorkOrder
    {
        if ($score < 1 || $score > 5) {
            throw new DomainException('Điểm đánh giá phải từ 1 đến 5.');
        }

        return DB::transaction(function () use ($token, $score, $comment): WorkOrder {
            // Khóa lệnh trước khi xét: hai lần gửi sát nhau thì chỉ lần đầu được ghi.
            WorkOrder::query()->where('feedback_token', $token)->lockForUpdate()->first();
            $order = $this->findByFeedbackToken($token);

            if ($order->feedback_at !== null) {
                throw new DomainException('Bạn đã gửi đánh giá cho lần sửa này rồi. Cảm ơn!');
            }

            if ($order->delivered_at === null) {
                throw new DomainException('Chỉ đánh giá sau khi xe đã bàn giao.');
            }

            $order->feedback_score = $score;
            $order->feedback_comment = filled($comment) ? trim($comment) : null;
            $order->feedback_at = now();
            $order->save();

            return $order;
        });
    }
}
