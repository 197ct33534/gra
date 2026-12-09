<?php

namespace App\Filament\Pages;

use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Models\User;
use App\Models\WorkOrder;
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
            ->with(['vehicle.customer', 'items.part', 'items.service'])
            ->whereNotIn('status', [WorkOrderStatus::Delivered])
            ->orderByRaw("case status
                when 'in_progress' then 1
                when 'qc' then 2
                when 'customer_approved' then 3
                when 'quoted' then 4
                else 5 end")
            ->orderBy('promised_at');

        if ($user->isTechnician()) {
            $query->whereHas('items', fn ($q) => $q->where('technician_id', $user->id));
        }

        return $query->limit(80)->get();
    }

    public function moveJob(int $id, string $column): void
    {
        $user = User::current();
        abort_unless($user && static::canAccess() && in_array($column, WorkshopBoardService::workshopColumns(), true), 403);
        $order = $this->getJobs()->firstWhere('id', $id);
        abort_unless($order && in_array($order->status, [WorkOrderStatus::InProgress, WorkOrderStatus::Qc], true), 403);

        try {
            app(WorkshopBoardService::class)->move($order, $column, $user->id);
            Notification::make()->success()->title('Đã cập nhật '.$order->code)->send();
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    public function orderUrl(WorkOrder $order): string
    {
        // Thợ chỉ có quyền xem lệnh; trang sửa trả 403.
        $page = User::current()?->isTechnician() ? 'view' : 'edit';

        return WorkOrderResource::getUrl($page, ['record' => $order]);
    }
}
