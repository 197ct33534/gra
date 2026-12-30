<?php

namespace App\Filament\Pages;

use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\WorkshopBoardService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class TechnicianMyJobs extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrench;

    protected static string|UnitEnum|null $navigationGroup = 'Xưởng';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Việc của tôi';

    protected static ?string $title = 'Việc của tôi';

    protected static ?string $slug = 'my-jobs';

    protected string $view = 'filament.pages.technician-my-jobs';

    public static function canAccess(): bool
    {
        $user = User::current();

        return $user !== null && ($user->isTechnician() || $user->isAdmin() || $user->isServiceAdvisor());
    }

    /**
     * @return Collection<int, WorkOrder>
     */
    public function getJobs(): Collection
    {
        $user = User::current();
        if ($user === null) {
            return WorkOrder::query()->whereRaw('1=0')->get();
        }

        $query = WorkOrder::query()
            ->with(['customer', 'vehicle', 'items.part', 'items.service'])
            ->whereNotIn('status', [WorkOrderStatus::Delivered])
            ->orderByRaw("case status
                when 'in_progress' then 1
                when 'customer_approved' then 1
                when 'qc' then 2
                when 'quoted' then 3
                else 4 end")
            // Xe chưa hẹn giờ xuống dưới, không che mất xe trễ hẹn.
            ->orderByRaw('promised_at is null')
            ->orderBy('promised_at');

        if ($user->isTechnician()) {
            $query->whereHas('items', fn ($q) => $q->where('technician_id', $user->id)->where('is_approved', true));
        }

        return $query->limit(80)->get();
    }

    public function moveJob(int $id, string $column): void
    {
        $user = User::current();
        abort_unless($user && static::canAccess() && in_array($column, WorkshopBoardService::workshopColumns(), true), 403);
        $order = $this->getJobs()->firstWhere('id', $id);
        abort_unless($order && $this->canMove($order), 403);

        try {
            $board = app(WorkshopBoardService::class);
            $waiting = WorkshopBoardService::columnFor($order) === WorkshopBoardService::WAITING_PARTS;
            $this->isWaitingToStart($order) && $column === WorkshopBoardService::IN_PROGRESS
                ? $board->start($order, $user->id)
                : $board->move($order, $column, $user->id);
            $shortages = $waiting && $column !== WorkshopBoardService::WAITING_PARTS ? WorkshopBoardService::shortages($order->refresh()) : [];

            if ($shortages !== []) {
                Notification::make()->warning()->persistent()->title($order->code.': đã chuyển nhưng kho vẫn thiếu hàng')->body(implode("\n", $shortages))->send();

                return;
            }

            Notification::make()->success()->title('Đã cập nhật '.$order->code)->send();
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    public function canMove(WorkOrder $order): bool
    {
        return in_array($order->status, [WorkOrderStatus::CustomerApproved, WorkOrderStatus::InProgress, WorkOrderStatus::Qc], true);
    }

    /**
     * Các nút chuyển bước của một lệnh, theo cột trên Bảng điều phối.
     *
     * @return array<string, string>
     */
    public function moves(WorkOrder $order): array
    {
        if (! $this->canMove($order)) {
            return [];
        }

        $starting = $this->isWaitingToStart($order);
        $labels = [
            WorkshopBoardService::IN_PROGRESS => $starting ? 'Bắt đầu sửa' : 'Đang sửa',
            WorkshopBoardService::WAITING_PARTS => 'Chờ phụ tùng',
            WorkshopBoardService::QC => 'Kiểm tra chất lượng',
        ];

        if (! $starting) {
            unset($labels[WorkshopBoardService::columnFor($order)]);
        }

        return $labels;
    }

    /**
     * Hạng mục hiện trên thẻ: thợ chỉ thấy việc của mình, bỏ việc khách từ chối.
     *
     * @return list<array{label: string, pending: bool}>
     */
    public function lines(WorkOrder $order): array
    {
        $user = User::current();
        $approved = max(1, (int) $order->approved_revision);

        return $order->items
            ->filter(fn (WorkOrderItem $item): bool => $item->is_approved && ($user?->isTechnician() !== true || $item->technician_id === $user->id))
            ->map(fn (WorkOrderItem $item): array => [
                'label' => $this->lineLabel($item),
                // Phát sinh thợ vừa báo, cố vấn chưa chốt với khách: chưa được làm.
                'pending' => $order->status->stockIsCommitted() && (int) $item->revision_no > $approved,
            ])
            ->values()
            ->all();
    }

    private function lineLabel(WorkOrderItem $item): string
    {
        $isPart = $item->item_type === WorkOrderItemType::Part;
        $name = (string) ($isPart ? $item->part?->name : $item->service?->name);
        $quantity = (float) $item->quantity;

        if (! $isPart && $quantity === 1.0) {
            return $name;
        }

        return trim($name.' × '.str_replace('.', ',', (string) $quantity).' '.($isPart ? $item->part?->unit : ''));
    }

    private function isWaitingToStart(WorkOrder $order): bool
    {
        return $order->status === WorkOrderStatus::CustomerApproved && ! $order->needs_restock;
    }

    public function orderUrl(WorkOrder $order): string
    {
        // Thợ chỉ có quyền xem lệnh; trang sửa trả 403.
        $page = User::current()?->isTechnician() ? 'view' : 'edit';

        return WorkOrderResource::getUrl($page, ['record' => $order]);
    }
}
