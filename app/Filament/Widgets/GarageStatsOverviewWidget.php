<?php

namespace App\Filament\Widgets;

use App\Enums\InvoicePayer;
use App\Enums\WorkOrderStatus;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\GarageAlertService;
use App\Support\CollectedRevenue;
use App\Support\VietnameseMoney;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GarageStatsOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = -5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = [
        'default' => 1,
        'md' => 2,
        'xl' => 4,
    ];

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $workshopCount = WorkOrder::query()
            ->whereIn('status', [
                WorkOrderStatus::Diagnosing,
                WorkOrderStatus::CustomerApproved,
                WorkOrderStatus::InProgress,
                WorkOrderStatus::Qc,
            ])
            ->count();
        $lowStockCount = Part::query()->lowStock()->count();
        // Công nợ bảo hiểm theo dõi riêng ở InsuranceReceivableWidget.
        $debt = (float) Invoice::query()
            ->forPayer(InvoicePayer::Customer)
            ->outstanding()
            ->sum(DB::raw(Invoice::OUTSTANDING_SQL));

        $today = now(config('garage.timezone'))->startOfDay();
        $byDay = CollectedRevenue::byDay($today->copy()->startOfMonth(), $today);
        $basis = CollectedRevenue::byPaymentDate() ? 'Tiền thu trên hóa đơn' : 'Đã thu trên hóa đơn lập';
        $insurance = Invoice::query()->forPayer(InvoicePayer::Insurance)->outstanding()->sum(DB::raw(Invoice::OUTSTANDING_SQL));
        $received = WorkOrder::query()->where('created_at', '>=', $today->copy()->utc())->count();
        $late = app(GarageAlertService::class)->lateWorkOrdersQuery()->count();

        return [
            Stat::make('Doanh thu hôm nay', $this->money($byDay[$today->toDateString()] ?? 0.0))
                ->icon(Heroicon::OutlinedBanknotes)
                ->description($basis.' hôm nay'),
            Stat::make('Doanh thu tháng này', $this->money(round(array_sum($byDay), 2)))
                ->icon(Heroicon::OutlinedChartBar)
                ->description($basis.' trong tháng')
                ->chart($this->monthSparkline($today, $byDay))
                ->chartColor('success')
                ->color('success'),
            Stat::make('Xe đang tại xưởng', (string) $workshopCount)
                ->icon(Heroicon::OutlinedTruck)
                ->description('Đang chẩn đoán, sửa hoặc kiểm tra')
                ->color('warning')
                ->extraAttributes(['data-tour' => 'workshop-count']),
            Stat::make('Tiếp nhận hôm nay', $received)
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->description('Lệnh sửa chữa mới'),
            Stat::make('Công nợ bảo hiểm', $this->money((float) $insurance))
                ->icon(Heroicon::OutlinedShieldCheck)
                ->description('Chờ bảo hiểm thanh toán'),
            Stat::make('Lệnh trễ hẹn', $late)
                ->icon(Heroicon::OutlinedClock)
                ->description('Quá giờ giao xe')
                ->color($late ? 'danger' : 'gray'),
            Stat::make('Phụ tùng sắp hết', (string) $lowStockCount)
                ->icon(Heroicon::OutlinedCube)
                ->description($lowStockCount > 0 ? 'Cần nhập thêm hàng' : 'Tồn kho ổn định')
                ->color($lowStockCount > 0 ? 'danger' : 'success'),
            Stat::make('Công nợ khách chưa trả', $this->money($debt))
                ->icon(Heroicon::OutlinedWallet)
                ->description($debt > 0 ? 'Còn phải thu trên hóa đơn' : 'Không còn công nợ')
                ->color($debt > 0 ? 'warning' : 'gray'),
        ];
    }

    /**
     * @param  array<string, float>  $byDay
     * @return list<float>
     */
    private function monthSparkline(Carbon $today, array $byDay): array
    {
        $points = [];

        for ($day = $today->copy()->startOfMonth(); $day->lte($today); $day->addDay()) {
            $points[] = $byDay[$day->toDateString()] ?? 0.0;
        }

        return $points;
    }

    private function money(float $amount): string
    {
        return VietnameseMoney::format($amount);
    }

    public static function canView(): bool
    {
        return User::current()?->canSeeMoney() ?? false;
    }
}
