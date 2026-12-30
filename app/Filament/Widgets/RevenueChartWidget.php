<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\CollectedRevenue;
use Filament\Widgets\ChartWidget;

class RevenueChartWidget extends ChartWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Doanh thu 7 ngày gần nhất';

    public function getDescription(): ?string
    {
        return CollectedRevenue::byPaymentDate()
            ? 'Tiền thu trên hóa đơn, xếp theo ngày thu; đã trừ tiền hoàn cho khách'
            : 'Tiền đã thu trên hóa đơn, xếp theo ngày lập hóa đơn';
    }

    protected ?string $maxHeight = '16rem';

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $start = now(config('garage.timezone'))->startOfDay()->subDays(6);
        $byDay = CollectedRevenue::byDay($start, $start->copy()->addDays(6));

        $labels = [];
        $totals = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $day = $start->copy()->addDays($offset);
            $labels[] = $day->format('d/m');
            $totals[] = $byDay[$day->toDateString()] ?? 0.0;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Thực thu (đ)',
                    'data' => $totals,
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                ],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'title' => ['display' => true, 'text' => 'Đồng (VND)'],
                ],
            ],
        ];
    }

    public static function canView(): bool
    {
        return User::current()?->isAdmin() ?? false;
    }
}
