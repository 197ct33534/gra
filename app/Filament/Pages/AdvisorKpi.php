<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\AdvisorKpiService;
use App\Services\PayrollService;
use App\Support\ReportWorkbook;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class AdvisorKpi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'KPI cố vấn';

    protected static ?string $title = 'KPI cố vấn dịch vụ';

    protected static ?string $slug = 'advisor-kpi';

    protected string $view = 'filament.pages.advisor-kpi';

    public string $month = '';

    public static function canAccess(): bool
    {
        return User::current()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->month = PayrollService::currentMonth();
    }

    public function updatedMonth(string $value): void
    {
        if (! array_key_exists($value, self::monthOptions())) {
            $this->month = PayrollService::currentMonth();
        }
    }

    /**
     * @return array<string, string>
     */
    public static function monthOptions(): array
    {
        $tz = (string) config('garage.timezone');
        $cursor = Carbon::now($tz)->startOfMonth();
        $options = [];
        for ($i = 0; $i < 12; $i++) {
            $options[$cursor->format('Y-m')] = $cursor->translatedFormat('m/Y');
            $cursor->subMonth();
        }

        return $options;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRows(): array
    {
        return app(AdvisorKpiService::class)->monthly($this->month);
    }

    public function exportExcel(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $rows = $this->getRows();
        $sheet = [[
            'Cố vấn',
            'Email',
            'RO tạo',
            'Đã báo giá',
            'Đã duyệt',
            'Tỷ lệ duyệt (%)',
            'Đã bàn giao',
            'Doanh thu',
            'Điểm TB',
            'Số đánh giá',
        ]];

        foreach ($rows as $row) {
            $sheet[] = [
                $row['advisor']->name,
                $row['advisor']->email,
                $row['ros'],
                $row['quoted'],
                $row['approved'],
                $row['conversion'],
                $row['delivered'],
                (float) $row['revenue'],
                $row['avg_feedback'],
                $row['feedback_count'],
            ];
        }

        $collection = collect($rows);
        $totalQuoted = (int) $collection->sum('quoted');
        $totalApproved = (int) $collection->sum('approved');
        $sheet[] = [
            'Tổng cộng',
            null,
            (int) $collection->sum('ros'),
            $totalQuoted,
            $totalApproved,
            $totalQuoted > 0 ? round($totalApproved / $totalQuoted * 100, 1) : 0.0,
            (int) $collection->sum('delivered'),
            (float) $collection->sum('revenue'),
            null,
            (int) $collection->sum('feedback_count'),
        ];

        return ReportWorkbook::download('kpi-co-van-'.$this->month.'.xlsx', [
            'KPI cố vấn' => $sheet,
        ]);
    }

    public static function money(float $amount): string
    {
        return VietnameseMoney::format($amount);
    }
}
