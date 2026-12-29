<?php

namespace App\Filament\Pages;

use App\Enums\WorkOrderItemSource;
use App\Enums\WorkOrderItemType;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\PayrollService;
use App\Services\TimeClockService;
use BackedEnum;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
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

    /**
     * Phiên đã nạp cho bảng, để các nút duyệt trên từng dòng không truy vấn lại.
     *
     * @var array<int, TechnicianTimeLog|null>
     */
    private array $loadedLogs = [];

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
            ->latest('started_at')->get()
            ->each(fn (TechnicianTimeLog $log): TechnicianTimeLog => $this->loadedLogs[$log->id] = $log);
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

    public function declareStopAction(): Action
    {
        return Action::make('declareStop')
            ->label('Khai giờ nghỉ')
            ->color('danger')
            ->visible(fn (): bool => User::current()?->isTechnician() ?? false)
            ->modalHeading('Bạn nghỉ lúc mấy giờ?')
            ->modalDescription(fn (): string => 'Phiên này bắt đầu lúc '.$this->localTime($this->getOpenLog()).'. Giờ bạn khai sẽ được cố vấn duyệt trước khi tính công.')
            ->modalSubmitActionLabel('Gửi cố vấn duyệt')
            ->schema([
                $this->endedAtField(fn (): ?TechnicianTimeLog => $this->getOpenLog()),
                TextInput::make('note')->label('Ghi chú')->placeholder('VD: Hết giờ quên bấm')->maxLength(150),
            ])
            ->action(fn (array $data) => $this->attempt(function () use ($data): void {
                app(TimeClockService::class)->declareStop(User::current(), Carbon::parse($data['ended_at']), $data['note'] ?? null);
                Notification::make()->title('Đã gửi giờ nghỉ, chờ cố vấn duyệt')->success()->send();
            }));
    }

    public function reviewLogAction(): Action
    {
        $log = fn (array $arguments): ?TechnicianTimeLog => $this->loadedLogs[$arguments['log'] ?? 0]
            ??= TechnicianTimeLog::query()->with(['technician', 'workOrder.vehicle'])->find($arguments['log'] ?? null);

        return Action::make('reviewLog')
            ->label(fn (array $arguments): string => $log($arguments)?->isPendingReview() ? 'Duyệt giờ' : 'Sửa giờ')
            ->size('sm')
            ->color(fn (array $arguments): string => $log($arguments)?->isPendingReview() ? 'success' : 'gray')
            ->visible(fn (): bool => User::current()?->isTechnician() === false)
            ->modalHeading(fn (array $arguments): string => 'Giờ công '.($log($arguments)?->technician?->name ?? ''))
            ->modalDescription(fn (array $arguments): string => ($log($arguments)?->workOrder?->code ?? '').' · '.($log($arguments)?->workOrder?->vehicle?->license_plate ?? '').' · bắt đầu '.$this->localTime($log($arguments)).($log($arguments)?->note ? ' · '.$log($arguments)->note : ''))
            ->modalSubmitActionLabel('Duyệt')
            ->fillForm(fn (array $arguments): array => ['ended_at' => $log($arguments)?->ended_at?->toDateTimeString()])
            ->schema(fn (array $arguments): array => [
                $this->endedAtField(fn (): ?TechnicianTimeLog => $log($arguments)),
                TextInput::make('note')->label('Lý do (nếu sửa)')->maxLength(150),
            ])
            ->action(fn (array $data, array $arguments) => $this->attempt(function () use ($data, $arguments, $log): void {
                $reviewed = app(TimeClockService::class)->review($log($arguments), Carbon::parse($data['ended_at']), User::current(), $data['note'] ?? null);
                Notification::make()->title('Đã ghi '.$reviewed->minutes.' phút cho '.$reviewed->technician?->name)->success()->send();
            }));
    }

    /**
     * @param  Closure(): ?TechnicianTimeLog  $log
     */
    private function endedAtField(Closure $log): DateTimePicker
    {
        return DateTimePicker::make('ended_at')
            ->label('Giờ nghỉ')
            ->seconds(false)
            ->required()
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($log): void {
                // Ở bước kiểm tra, ô chọn giờ còn giữ giờ Việt Nam; chỉ đổi sang UTC khi trả dữ liệu cho action.
                $end = Carbon::parse((string) $value, (string) config('garage.timezone'));
                $start = $log()?->started_at;

                if ($start === null || $end->lte($start) || $end->isFuture()) {
                    $fail('Giờ nghỉ phải sau giờ bắt đầu và không ở tương lai.');
                }
            });
    }

    private function localTime(?TechnicianTimeLog $log): string
    {
        return $log?->started_at?->copy()->timezone((string) config('garage.timezone'))->format('H:i d/m/Y') ?? '—';
    }

    private function attempt(Closure $callback): void
    {
        try {
            $callback();
        } catch (DomainException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, WorkOrderItem>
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
