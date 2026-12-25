<?php

namespace App\Filament\Widgets;

use App\Enums\InvoicePayer;
use App\Enums\WorkOrderStatus;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkOrder;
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
        $monthRevenue = $this->monthRevenue();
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
            ->sum(DB::raw('total_amount - COALESCE(loyalty_discount_amount, 0) - paid_amount'));

        $today = now(config('garage.timezone'))->startOfDay();
        $paid = Invoice::query()->whereBetween('created_at', [$today->copy()->utc(), $today->copy()->endOfDay()->utc()])->sum('paid_amount');
        $insurance = Invoice::query()->forPayer(InvoicePayer::Insurance)->outstanding()->sum(DB::raw('total_amount - COALESCE(loyalty_discount_amount, 0) - paid_amount'));
        $received = WorkOrder::query()->where('created_at', '>=', $today->copy()->utc())->count();
        $late = app(\App\Services\GarageAlertService::class)->lateWorkOrdersQuery()->count();

        return [
            Stat::make('Doanh thu hôm nay', $this->money((float) $paid))
                ->icon(Heroicon::OutlinedBanknotes)
                ->description('Đã thu trên hóa đơn hôm nay'),
            Stat::make('Doanh thu tháng này', $this->money($monthRevenue))
                ->icon(Heroicon::OutlinedChartBar)
                ->description('Đã thu trong tháng')
                ->chart($this->monthSparkline())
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

    private function monthRevenue(): float
    {
        return round((float) Invoice::query()
            ->whereBetween('created_at', [now(config('garage.timezone'))->startOfMonth()->utc(), now(config('garage.timezone'))->endOfMonth()->utc()])
            ->sum('paid_amount'), 2);
    }

    /**
     * @return list<float>
     */
    private function monthSparkline(): array
    {
        $start = now(config('garage.timezone'))->startOfMonth();
        $end = now(config('garage.timezone'))->startOfDay();
        $grouped = $this->revenueByDay($start, $end);
        $points = [];

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $points[] = $grouped[$day->toDateString()] ?? 0.0;
        }

        return $points;
    }

    /**
     * @return array<string, float>
     */
    private function revenueByDay(Carbon $start, Carbon $end): array
    {
        return Invoice::query()
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->endOfDay()->utc()])
            ->get(['paid_amount', 'created_at'])
            ->groupBy(fn (Invoice $invoice): string => $invoice->created_at?->timezone(config('garage.timezone'))->toDateString() ?? '')
            ->map(fn ($invoices): float => round((float) $invoices->sum('paid_amount'), 2))
            ->all();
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
