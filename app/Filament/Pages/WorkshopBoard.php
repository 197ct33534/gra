<?php

namespace App\Filament\Pages;

use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkshopBoardService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use UnitEnum;

class WorkshopBoard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Bảng điều phối xe';

    protected static ?string $title = 'Bảng điều phối xe';

    protected static ?string $slug = 'workshop-board';

    protected string $view = 'filament.pages.workshop-board';

    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * @return array<string, array{label: string, orders: Collection<int, WorkOrder>}>
     */
    public function getBoard(): array
    {
        $board = app(WorkshopBoardService::class)->board();
        $columns = [];

        foreach (WorkshopBoardService::columns() as $key => $label) {
            $columns[$key] = ['label' => $label, 'orders' => $board[$key]];
        }

        return $columns;
    }

    /**
     * Số liệu nhanh đầu trang, tính từ chính các xe đang trên bảng.
     *
     * @param  array<string, array{label: string, orders: Collection<int, WorkOrder>}>  $board
     * @return array{cars: int, working: int, today: int, late: int, waiting: int, value: float}
     */
    public function getTotals(array $board): array
    {
        $orders = collect($board)->flatMap(fn (array $column): array => $column['orders']->all());
        $timezone = (string) config('garage.timezone');
        $today = Carbon::now($timezone);

        return [
            'cars' => $orders->count(),
            'working' => $board[WorkshopBoardService::IN_PROGRESS]['orders']->count(),
            'today' => $orders->filter(fn (WorkOrder $order): bool => $order->promised_at?->copy()->timezone($timezone)->isSameDay($today) ?? false)->count(),
            'late' => $orders->filter(fn (WorkOrder $order): bool => $order->promised_at?->isPast() ?? false)->count(),
            'waiting' => $board[WorkshopBoardService::WAITING_PARTS]['orders']->count(),
            'value' => (float) $orders->sum(fn (WorkOrder $order): float => (float) $order->final_amount),
        ];
    }

    public function moveOrder(int $orderId, string $column): void
    {
        $order = WorkOrder::query()->find($orderId);

        if (! $order instanceof WorkOrder) {
            return;
        }

        // Trượt tay thả nhầm cột là thành khách đã duyệt (hoặc hủy duyệt): hỏi lại trước.
        // Lệnh đã có hóa đơn thì đằng nào cũng không hủy duyệt được, báo lý do luôn.
        $change = WorkshopBoardService::quoteChange($order, $column);

        if (config('garage.policies.board_confirm_quote')
            && ($change === true || ($change === false && ! $order->invoices()->exists()))
            && WorkshopBoardService::canMoveTo(User::current(), $order, $column)) {
            $this->mountAction('confirmMove', ['order' => $order->id, 'column' => $column]);

            return;
        }

        $this->applyMove($order, $column);
    }

    public function confirmMoveAction(): Action
    {
        $approves = fn (array $arguments): bool => WorkshopBoardService::quoteChange($this->findOrder($arguments) ?? new WorkOrder(['status' => WorkOrderStatus::Reception]), (string) ($arguments['column'] ?? '')) !== false;

        return Action::make('confirmMove')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => $approves($arguments) ? 'Khách đã đồng ý báo giá chưa?' : 'Hủy duyệt báo giá?')
            ->modalDescription(function (array $arguments) use ($approves): string {
                $order = $this->findOrder($arguments);
                $name = trim(($order?->vehicle?->license_plate ?? '').' ('.($order?->code ?? '').')');

                return $approves($arguments)
                    ? "Chuyển {$name} sang \"".(WorkshopBoardService::columns()[$arguments['column'] ?? ''] ?? '').'" nghĩa là khách đã đồng ý giá: kho giữ phụ tùng và lập được hóa đơn.'
                    : "Đưa {$name} về bước trước sẽ hủy duyệt báo giá và nhả phụ tùng đang giữ. Khách phải duyệt lại.";
            })
            ->modalSubmitActionLabel(fn (array $arguments): string => $approves($arguments) ? 'Khách đã đồng ý' : 'Hủy duyệt')
            ->modalCancelActionLabel('Không chuyển')
            ->action(function (array $arguments): void {
                $order = $this->findOrder($arguments);

                if ($order instanceof WorkOrder) {
                    $this->applyMove($order, (string) ($arguments['column'] ?? ''));
                }
            });
    }

    private function applyMove(WorkOrder $order, string $column): void
    {
        $waiting = WorkshopBoardService::columnFor($order) === WorkshopBoardService::WAITING_PARTS;

        try {
            $warnings = app(WorkshopBoardService::class)->move($order, $column, WorkOrderResource::actorId());
        } catch (DomainException $exception) {
            Notification::make()
                ->title('Không chuyển được '.$order->code)
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        if ($warnings !== []) {
            Notification::make()
                ->title($order->code.': đã duyệt nhưng kho thiếu hàng')
                ->body(implode("\n", $warnings))
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        $shortages = $waiting && $column !== WorkshopBoardService::WAITING_PARTS ? WorkshopBoardService::shortages($order) : [];

        if ($shortages !== []) {
            Notification::make()
                ->title($order->code.': đã chuyển nhưng kho vẫn thiếu hàng')
                ->body(implode("\n", $shortages)."\nHàng đã về thì nhập kho; chưa về thì kéo lại cột Chờ phụ tùng.")
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title($order->code.' → '.(WorkshopBoardService::columns()[$column] ?? $column))
            ->success()
            ->send();
    }

    public function assignLift(int $orderId, string $liftBay): void
    {
        $order = WorkOrder::query()->find($orderId);

        if (! $order instanceof WorkOrder) {
            return;
        }

        try {
            $bay = $liftBay !== '' ? $liftBay : null;
            $others = app(WorkshopBoardService::class)->assignLift($order, $bay);

            if ($others !== []) {
                Notification::make()
                    ->title($bay.' đang có '.implode(', ', $others))
                    ->body('Đã xếp thêm '.($order->vehicle?->license_plate ?? $order->code).' vào '.$bay.'. Dời một xe sang cầu khác nếu xếp nhầm.')
                    ->warning()
                    ->seconds(10)
                    ->send();

                return;
            }

            Notification::make()
                ->title($order->code.' → '.($bay ?? 'Chưa xếp cầu'))
                ->success()
                ->send();
        } catch (DomainException $exception) {
            Notification::make()
                ->title('Không xếp được cầu cho '.$order->code)
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function viewOrderAction(): Action
    {
        return Action::make('viewOrder')
            ->label('Chi tiết lệnh')
            ->slideOver()
            ->modalWidth(Width::Large)
            ->modalHeading(fn (array $arguments): string => 'Lệnh '.($this->findOrder($arguments)?->code ?? ''))
            ->modalContent(fn (array $arguments): View => view('filament.pages.partials.workshop-order-detail', [
                'order' => $this->findOrder($arguments)?->load(['customer', 'vehicle', 'serviceAdvisor', 'items.technician']),
                'lines' => $this->findOrder($arguments)?->jobLines() ?? [],
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng')
            ->extraModalFooterActions(fn (array $arguments): array => [
                Action::make('openOrder')
                    ->label('Mở lệnh sửa chữa')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(WorkOrderResource::getUrl(User::current()?->isTechnician() ? 'view' : 'edit', ['record' => $arguments['order'] ?? 0])),
                Action::make('printJobCard')
                    ->label('In Phiếu Giao Việc')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->url(route('work-orders.job-card', $arguments['order'] ?? 0))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function money(mixed $amount): string
    {
        return VietnameseMoney::format($amount);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function findOrder(array $arguments): ?WorkOrder
    {
        return WorkOrder::query()->find($arguments['order'] ?? null);
    }
}
