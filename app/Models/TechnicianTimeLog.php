<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicianTimeLog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'technician_id',
        'work_order_id',
        'work_order_item_id',
        'started_at',
        'ended_at',
        'minutes',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'minutes' => 'integer',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class);
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    /**
     * Đã dừng nhưng chưa có số phút: thợ khai lại giờ nghỉ, chờ cố vấn duyệt. Mọi bảng tính giờ đều bỏ qua phiên này.
     */
    public function isPendingReview(): bool
    {
        return $this->ended_at !== null && $this->minutes === null;
    }

    /**
     * Chạy qua ngày khác hoặc quá lâu: nhiều khả năng thợ quên bấm dừng.
     */
    public function looksForgotten(): bool
    {
        $timezone = (string) config('garage.timezone');

        return ! $this->started_at->copy()->timezone($timezone)->isSameDay(now($timezone))
            || $this->started_at->diffInMinutes(now()) > (int) config('garage.time_clock.long_session_hours', 10) * 60;
    }

    /**
     * @param  Builder<TechnicianTimeLog>  $query
     * @return Builder<TechnicianTimeLog>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }
}
