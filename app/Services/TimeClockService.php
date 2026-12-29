<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\WorkOrderStatus;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TimeClockService
{
    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%d giờ %02d phút', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @return list<WorkOrderStatus>
     */
    public static function clockableStatuses(): array
    {
        return [
            WorkOrderStatus::CustomerApproved,
            WorkOrderStatus::InProgress,
            WorkOrderStatus::Qc,
        ];
    }

    public function openLogFor(User $technician): ?TechnicianTimeLog
    {
        return TechnicianTimeLog::query()
            ->open()
            ->where('technician_id', $technician->id)
            ->with(['workOrder.vehicle', 'workOrderItem'])
            ->first();
    }

    /**
     * @return Collection<int, WorkOrder>
     */
    public function availableOrdersFor(User $technician): Collection
    {
        return WorkOrder::query()
            ->with(['customer', 'vehicle', 'items'])
            ->whereIn('status', self::clockableStatuses())
            ->where(function ($q) use ($technician): void {
                // Chỉ việc khách đã đồng ý: bỏ hạng mục bị từ chối và phát sinh chưa chốt.
                $q->whereHas('items', fn ($iq) => $iq
                    ->where('technician_id', $technician->id)
                    ->where('is_approved', true)
                    ->where(fn ($rq) => $rq->where('revision_no', '<=', 1)->orWhereColumn('revision_no', '<=', 'work_orders.approved_revision')))
                    ->orWhereDoesntHave('items', fn ($iq) => $iq->whereNotNull('technician_id'));
            })
            // Xe chưa hẹn giờ xuống dưới, không che mất xe trễ hẹn.
            ->orderByRaw('promised_at is null')
            ->orderBy('promised_at')
            ->limit(50)
            ->get();
    }

    /**
     * Khách đã đồng ý làm hạng mục này chưa (không bị từ chối, không phải phát sinh đang chờ chốt).
     */
    public static function customerAgreed(WorkOrder $order, WorkOrderItem $item): bool
    {
        return $item->is_approved !== false && (int) $item->revision_no <= max(1, (int) $order->approved_revision);
    }

    public function start(User $technician, WorkOrder $order, ?int $itemId = null, ?string $note = null): TechnicianTimeLog
    {
        return DB::transaction(function () use ($technician, $order, $itemId, $note): TechnicianTimeLog {
            // Khóa theo thợ: bấm trên hai máy cùng lúc thì máy sau phải chờ rồi mới kiểm tra.
            User::query()->whereKey($technician->getKey())->lockForUpdate()->first();

            if ($this->openLogFor($technician) instanceof TechnicianTimeLog) {
                throw new DomainException('Bạn đang chấm công một lệnh khác — hãy dừng trước.');
            }

            if (! in_array($order->status, self::clockableStatuses(), true)) {
                throw new DomainException('Lệnh sửa chưa ở trạng thái làm việc (đã duyệt / đang sửa / QC).');
            }

            $item = null;
            if ($itemId !== null) {
                $item = WorkOrderItem::query()
                    ->whereKey($itemId)
                    ->where('work_order_id', $order->id)
                    ->first();

                if (! $item instanceof WorkOrderItem) {
                    throw new DomainException('Hạng mục không thuộc lệnh này.');
                }

                if (! self::customerAgreed($order, $item)) {
                    throw new DomainException('Hạng mục này khách chưa đồng ý làm, chưa chấm công được.');
                }
            }

            return TechnicianTimeLog::query()->create([
                'technician_id' => $technician->id,
                'work_order_id' => $order->id,
                'work_order_item_id' => $item?->id,
                'started_at' => now(),
                'note' => filled($note) ? trim($note) : null,
            ]);
        });
    }

    public function stop(User $technician, ?string $note = null): TechnicianTimeLog
    {
        return DB::transaction(function () use ($technician, $note): TechnicianTimeLog {
            $log = $this->lockOpenLog($technician);

            if ($log->looksForgotten()) {
                throw new DomainException('Phiên này chạy quá lâu, có thể bạn quên bấm dừng. Khai giờ nghỉ thật để cố vấn duyệt.');
            }

            return $this->finish($log, now(), $note);
        });
    }

    /**
     * Thợ quên bấm dừng: khai giờ nghỉ thật. Số phút để trống, chưa tính vào đâu cho tới khi cố vấn duyệt.
     */
    public function declareStop(User $technician, Carbon $endedAt, ?string $note = null): TechnicianTimeLog
    {
        return DB::transaction(function () use ($technician, $endedAt, $note): TechnicianTimeLog {
            $log = $this->lockOpenLog($technician);
            $this->assertEnd($log, $endedAt);
            $log->ended_at = $endedAt;
            $this->addNote($log, $note);
            $log->save();

            return $log;
        });
    }

    /**
     * Cố vấn hoặc chủ gara duyệt giờ thợ khai, sửa phiên ghi sai, hoặc đóng phiên thợ quên dừng.
     */
    public function review(TechnicianTimeLog $timeLog, Carbon $endedAt, User $reviewer, ?string $note = null): TechnicianTimeLog
    {
        if ($reviewer->isTechnician()) {
            throw new DomainException('Chỉ cố vấn hoặc chủ gara duyệt được giờ công.');
        }

        return DB::transaction(function () use ($timeLog, $endedAt, $note): TechnicianTimeLog {
            $log = TechnicianTimeLog::query()->with(['technician', 'workOrder'])->whereKey($timeLog->getKey())->lockForUpdate()->firstOrFail();
            $this->assertEnd($log, $endedAt);
            $before = $log->minutes;
            $this->finish($log, $endedAt, $note);

            $timezone = (string) config('garage.timezone');
            ActivityLogger::log(
                ActivityEvent::TimeLogReviewed,
                $log->workOrder,
                'Giờ công '.$log->technician?->name.' bắt đầu '.$log->started_at->copy()->timezone($timezone)->format('H:i d/m/Y').': '
                    .($before === null ? 'chờ duyệt' : $before.' phút').' → '.$log->minutes.' phút'.(filled($note) ? '. '.trim($note) : ''),
                ['time_log_id' => $log->id, 'from' => $before, 'to' => $log->minutes],
            );

            return $log;
        });
    }

    /**
     * Xe đã giao thì không còn việc để tính giờ. Phiên chạy quá lâu thì dừng nhưng chờ duyệt.
     */
    public function stopForDelivery(WorkOrder $order): void
    {
        foreach (TechnicianTimeLog::query()->open()->where('work_order_id', $order->id)->lockForUpdate()->get() as $log) {
            if ($log->looksForgotten()) {
                $log->ended_at = now();
                $this->addNote($log, 'Tự dừng khi bàn giao xe');
                $log->save();

                continue;
            }

            $this->finish($log, now(), 'Tự dừng khi bàn giao xe');
        }
    }

    private function lockOpenLog(User $technician): TechnicianTimeLog
    {
        $log = TechnicianTimeLog::query()
            ->open()
            ->where('technician_id', $technician->id)
            ->lockForUpdate()
            ->first();

        return $log ?? throw new DomainException('Không có phiên chấm công đang mở.');
    }

    private function assertEnd(TechnicianTimeLog $log, Carbon $endedAt): void
    {
        if ($endedAt->lte($log->started_at) || $endedAt->isFuture()) {
            throw new DomainException('Giờ nghỉ phải sau giờ bắt đầu và không ở tương lai.');
        }
    }

    private function finish(TechnicianTimeLog $log, Carbon $endedAt, ?string $note): TechnicianTimeLog
    {
        $before = (int) $log->minutes;
        $log->ended_at = $endedAt;
        $log->minutes = max(1, (int) $log->started_at->diffInMinutes($endedAt));
        $this->addNote($log, $note);
        $log->save();

        // Cộng phần chênh thay vì tính lại từ đầu, để không mất số phút cố vấn đã nhập tay trên lệnh.
        if ($log->work_order_item_id !== null) {
            $item = WorkOrderItem::query()->whereKey($log->work_order_item_id)->lockForUpdate()->first(['id', 'actual_minutes']);
            $total = max(0, (int) $item?->actual_minutes + $log->minutes - $before);
            WorkOrderItem::query()->whereKey($log->work_order_item_id)->update(['actual_minutes' => $total > 0 ? $total : null]);
        }

        return $log;
    }

    private function addNote(TechnicianTimeLog $log, ?string $note): void
    {
        if (filled($note)) {
            $log->note = Str::limit(trim(($log->note ? $log->note.' | ' : '').trim($note)), 250, '…');
        }
    }
}
