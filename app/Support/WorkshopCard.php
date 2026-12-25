<?php

namespace App\Support;

use App\Enums\WorkOrderItemType;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\QuickReceptionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Dữ liệu hiển thị của một xe trên Bảng điều phối. Chỉ đọc quan hệ đã nạp sẵn ở WorkshopBoardService::board().
 */
class WorkshopCard
{
    private const SOON_MINUTES = 60;

    public function __construct(public readonly WorkOrder $order) {}

    public function plate(): string
    {
        return $this->order->vehicle?->license_plate ?? '—';
    }

    public function name(): string
    {
        return Vehicle::nameOf($this->order->vehicle, false) ?: QuickReceptionService::UNKNOWN;
    }

    /**
     * Dáng xe để vẽ minh họa: bán tải, gầm cao hay sedan.
     */
    public function shape(): string
    {
        $model = Str::lower((string) $this->order->vehicle?->model);

        return match (true) {
            Str::contains($model, ['ranger', 'hilux', 'triton', 'navara', 'bt-50', 'd-max']) => 'pickup',
            Str::contains($model, ['cr-v', 'cx-', 'everest', 'fortuner', 'santafe', 'santa fe', 'tucson', 'seltos', 'sorento', 'sportage', 'xpander', 'innova', 'carnival', 'glc', 'hr-v', 'cross']) => 'suv',
            default => 'sedan',
        };
    }

    public function isLate(): bool
    {
        return $this->order->promised_at?->isPast() ?? false;
    }

    /**
     * 'late' trễ hẹn, 'soon' còn dưới một giờ, 'ok' còn thoải mái, 'none' chưa hẹn.
     */
    public function tone(): string
    {
        return match (true) {
            $this->order->promised_at === null => 'none',
            $this->isLate() => 'late',
            $this->minutesLeft() < self::SOON_MINUTES => 'soon',
            default => 'ok',
        };
    }

    public function dueLabel(): string
    {
        $due = $this->order->promised_at;
        if ($due === null) {
            return 'Chưa hẹn giờ';
        }
        if ($this->isLate()) {
            return 'Trễ hẹn '.self::duration(abs($this->minutesLeft()));
        }

        $local = $due->copy()->timezone((string) config('garage.timezone'));
        $today = Carbon::now((string) config('garage.timezone'));

        return match (true) {
            $local->isSameDay($today) => 'Còn '.self::duration($this->minutesLeft()),
            $local->isSameDay($today->copy()->addDay()) => 'Hẹn '.$local->format('H:i').' ngày mai',
            default => 'Hẹn '.$local->format('H:i d/m'),
        };
    }

    public function dueAt(): ?string
    {
        return $this->order->promised_at?->copy()->timezone((string) config('garage.timezone'))->format('H:i d/m/Y');
    }

    /**
     * Phần trăm thời gian đã dùng từ lúc nhận xe tới giờ hẹn giao.
     */
    public function timeUsed(): int
    {
        $start = $this->order->created_at;
        $due = $this->order->promised_at;
        if ($start === null || $due === null) {
            return 0;
        }

        $total = $start->diffInMinutes($due);

        return $total <= 0 ? 100 : (int) max(4, min(100, round($start->diffInMinutes(now()) / $total * 100)));
    }

    /**
     * Việc chính trên xe: tên các hạng mục công khách đồng ý; chưa có thì dùng lời khách phản ánh.
     */
    public function work(): string
    {
        $names = $this->order->items
            ->filter(fn (WorkOrderItem $item): bool => $item->item_type === WorkOrderItemType::Service && $item->is_approved !== false)
            ->map(fn (WorkOrderItem $item): string => Str::ucfirst(trim((string) preg_replace('/^Công\s+/u', '', (string) $item->service?->name))))
            ->filter()
            ->values();

        return $names->isNotEmpty()
            ? $names->take(2)->implode(' · ').($names->count() > 2 ? ' +'.($names->count() - 2) : '')
            : (string) $this->order->customer_request;
    }

    /**
     * @return list<string>
     */
    public function workingNames(): array
    {
        return $this->order->openTimeLogs
            ->map(fn (TechnicianTimeLog $log): ?string => $log->technician?->name)
            ->filter()->unique()->values()->all();
    }

    /**
     * Thợ phụ trách các hạng mục, người đang bấm giờ đứng trước.
     *
     * @return list<array{name: string, initials: string, working: bool}>
     */
    public function technicians(): array
    {
        $working = $this->workingNames();

        return $this->order->items
            ->map(fn (WorkOrderItem $item): ?User => $item->technician)
            ->concat($this->order->openTimeLogs->map(fn (TechnicianTimeLog $log): ?User => $log->technician))
            ->filter()->unique('id')
            ->map(fn (User $user): array => [
                'name' => $user->name,
                'initials' => self::initials($user->name),
                'working' => in_array($user->name, $working, true),
            ])
            ->sortByDesc('working')->values()->all();
    }

    /**
     * Tên gọi ngắn: "Trần Văn Toàn - Thợ máy gầm chính" → "Toàn".
     */
    public static function shortName(string $name): string
    {
        return Str::afterLast(trim(Str::before($name, ' - ')), ' ');
    }

    public static function duration(int $minutes): string
    {
        if ($minutes >= 1440) {
            return intdiv($minutes, 1440).' ngày';
        }

        $parts = array_filter([
            intdiv($minutes, 60) > 0 ? intdiv($minutes, 60).' giờ' : null,
            $minutes % 60 > 0 || $minutes < 60 ? ($minutes % 60).' phút' : null,
        ]);

        return implode(' ', $parts);
    }

    private function minutesLeft(): int
    {
        return (int) now()->diffInMinutes($this->order->promised_at);
    }

    private static function initials(string $name): string
    {
        $words = explode(' ', trim(Str::before($name, ' - ')));

        return Str::upper(Str::substr($words[0], 0, 1).(count($words) > 1 ? Str::substr(end($words), 0, 1) : ''));
    }
}
