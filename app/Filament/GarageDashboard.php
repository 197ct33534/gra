<?php

namespace App\Filament;

use App\Filament\Pages\QuickReception;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use Filament\Actions\Action;
use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Services\GarageAlertService;
use Filament\Pages\Dashboard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class GarageDashboard extends Dashboard
{
    protected static ?string $slug = 'dashboard';

    protected array $extraBodyAttributes = ['data-garage-dashboard' => 'true'];

    /** Lời chào theo giờ trong ngày, gọi theo tên (phần trước " - " trong tên nhân viên). */
    public function getHeading(): string
    {
        $hour = $this->now()->hour;
        $greeting = match (true) {
            $hour < 11 => 'Chào buổi sáng',
            $hour < 14 => 'Chào buổi trưa',
            $hour < 18 => 'Chào buổi chiều',
            default => 'Chào buổi tối',
        };
        $name = trim(Str::before((string) auth()->user()?->name, ' - '));
        $first = $name === '' ? '' : Str::afterLast($name, ' ');

        return $first === '' ? $greeting : "{$greeting}, {$first}";
    }

    public function getSubheading(): ?string
    {
        // Cùng cách đếm với thẻ "Xe đang tại xưởng" và "Lệnh trễ hẹn" bên dưới.
        $inShop = WorkOrder::query()
            ->whereIn('status', [
                WorkOrderStatus::Diagnosing,
                WorkOrderStatus::CustomerApproved,
                WorkOrderStatus::InProgress,
                WorkOrderStatus::Qc,
            ])
            ->count();
        $late = app(GarageAlertService::class)->lateWorkOrdersQuery()->count();

        return collect([
            Str::ucfirst($this->now()->locale('vi')->isoFormat('dddd, DD/MM/YYYY')),
            $inShop > 0 ? "{$inShop} xe đang sửa tại xưởng" : 'Xưởng đang trống',
            $late > 0 ? "{$late} lệnh trễ hẹn cần xử lý" : null,
        ])->filter()->implode(' · ');
    }

    private function now(): Carbon
    {
        return Carbon::now((string) config('garage.timezone', 'Asia/Ho_Chi_Minh'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('receive')->label('Tiếp nhận nhanh')->icon('heroicon-o-bolt')
                ->visible(fn () => QuickReception::canAccess())->url(fn () => QuickReception::getUrl()),
            Action::make('newOrder')->label('Tạo lệnh sửa chữa')->color('gray')
                ->visible(fn () => WorkOrderResource::canCreate())->url(fn () => WorkOrderResource::getUrl('create')),
            Action::make('collect')->label('Thu tiền')->color('gray')
                ->visible(fn () => InvoiceResource::canViewAny())->url(fn () => InvoiceResource::getUrl('index', ['filters' => ['outstanding' => ['isActive' => true]]])),
        ];
    }
}
