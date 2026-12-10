<?php

namespace App\Filament\Pages;

use App\Enums\WorkOrderItemSource;
use App\Enums\WorkOrderItemType;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\PayrollService;
use App\Services\TimeClockService;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class TechnicianTimeClock extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Xưởng';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Chấm công';

    protected static ?string $title = 'Chấm công thợ';

    protected static ?string $slug = 'time-clock';

    protected string $view = 'filament.pages.technician-time-clock';

    public static function canAccess(): bool
    {
        $user = User::current();

        return $user !== null && ($user->isTechnician() || $user->isAdmin() || $user->isServiceAdvisor());
    }

    public function teamLogs(): Collection
    {
        abort_unless(User::current()?->isAdmin() || User::current()?->isServiceAdvisor(), 403);
        ['start' => $start, 'end' => $end] = PayrollService::monthRange(PayrollService::currentMonth());

        return TechnicianTimeLog::query()
            ->whereHas('workOrder')
            ->where(fn ($query) => $query->whereBetween('started_at', [$start, $end])->orWhereNull('ended_at'))
            ->with(['technician', 'workOrder.vehicle', 'workOrderItem.service'])
            ->latest('started_at')->get();
    }

    public function getOpenLog(): ?TechnicianTimeLog
    {
        $user = User::current();
        if ($user === null) {
            return null;
        }

        return app(TimeClockService::class)->openLogFor($user);
    }

    /**
     * @return Collection<int, WorkOrder>
     */
    public function getAvailableOrders()
    {
        $user = User::current();
        if ($user === null) {
            return WorkOrder::query()->whereRaw('1=0')->get();
        }

        $orders = app(TimeClockService::class)->availableOrdersFor($user);
        $orders->loadMissing('items.service');

        return $orders;
    }

    /**
     * @return Collection<int, TechnicianTimeLog>
     */
    public function getRecentLogs()
    {
        $user = User::current();
        if ($user === null) {
            return TechnicianTimeLog::query()->whereRaw('1=0')->get();
        }

        return TechnicianTimeLog::query()
            ->where('technician_id', $user->id)
            ->whereNotNull('ended_at')
            ->with(['workOrder.vehicle', 'workOrderItem.service'])
            ->latest('ended_at')
            ->limit(20)
            ->get();
    }

    public function getMonthlyMinutes(): int
    {
        $user = User::current();
        if ($user === null) {
            return 0;
        }

        ['start' => $start, 'end' => $end] = PayrollService::monthRange(PayrollService::currentMonth());

        return (int) TechnicianTimeLog::query()
            ->where('technician_id', $user->id)
            ->whereNotNull('minutes')
            ->whereBetween('started_at', [$start, $end])
            ->sum('minutes');
    }

    public function startClock(int $workOrderId, ?int $itemId = null): void
    {
        $user = User::current();
        abort_unless($user?->isTechnician(), 403);

        try {
            $order = WorkOrder::query()->findOrFail($workOrderId);
            $log = app(TimeClockService::class)->start($user, $order, $itemId);
            Notification::make()
                ->title('Đã bắt đầu chấm công '.$log->workOrder?->code)
                ->success()
                ->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function stopClock(): void
    {
        $user = User::current();
        abort_unless($user?->isTechnician(), 403);

        try {
            $log = app(TimeClockService::class)->stop($user);
            Notification::make()
                ->title('Đã dừng — '.$log->minutes.' phút trên '.$log->workOrder?->code)
                ->success()
                ->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\WorkOrderItem>
     */
    public function clockableItemsFor(WorkOrder $order): \Illuminate\Support\Collection
    {
        $user = User::current();

        return $order->items
            ->filter(fn ($item): bool => $item->item_type === WorkOrderItemType::Service
                && $item->is_approved !== false
                && $item->source() !== WorkOrderItemSource::Subcontract
                && ($user?->isAdmin() || $user?->isServiceAdvisor() || $item->technician_id === null || $item->technician_id === $user?->id))
            ->values();
    }
}
