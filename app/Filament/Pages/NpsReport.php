<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Models\WorkOrder;
use App\Services\PayrollService;
use App\Support\ReportWorkbook;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class NpsReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Báo cáo NPS';

    protected static ?string $title = 'Đánh giá khách (NPS / điểm TB)';

    protected static ?string $slug = 'nps-report';

    protected string $view = 'filament.pages.nps-report';

    public string $month = '';

    public static function canAccess(): bool
    {
        return User::current()?->canSeeMoney() ?? false;
    }

    public function mount(): void
    {
        $this->month = PayrollService::currentMonth();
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
     * Số kiểu Việt Nam (66,7); tháng chưa có đánh giá thì để gạch ngang, vì 0 dễ hiểu nhầm là bị chấm điểm 0.
     */
    public static function display(float $value, int $count, int $decimals): string
    {
        return $count > 0 ? number_format($value, $decimals, ',', '.') : '—';
    }

    /**
     * @return array{count: int, avg: float, promoters: int, detractors: int, nps: float, distribution: array<int, int>}
     */
    public function getStats(): array
    {
        return $this->computeStatsForMonth($this->month);
    }

    /**
     * Xu hướng NPS 6 tháng gần nhất tính đến tháng đang chọn (cũ → mới).
     *
     * @return list<array{month: string, label: string, count: int, avg: float, promoters: int, detractors: int, nps: float}>
     */
    public function getTrend(int $months = 6): array
    {
        $tz = (string) config('garage.timezone');
        $cursor = Carbon::createFromFormat('Y-m-d', $this->month.'-01', $tz)->startOfMonth();
        $trend = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $target = $cursor->copy()->subMonths($i);
            $ym = $target->format('Y-m');
            $stats = $this->computeStatsForMonth($ym);
            $trend[] = [
                'month' => $ym,
                'label' => $target->format('m/Y'),
                'count' => $stats['count'],
                'avg' => $stats['avg'],
                'promoters' => $stats['promoters'],
                'detractors' => $stats['detractors'],
                'nps' => $stats['nps'],
            ];
        }

        return $trend;
    }

    /**
     * @return Collection<int, WorkOrder>
     */
    public function getFeedbackEntries(): Collection
    {
        ['start' => $start, 'end' => $end] = PayrollService::monthRange($this->month);

        return WorkOrder::query()
            ->whereNotNull('feedback_at')
            ->whereBetween('feedback_at', [$start, $end])
            ->with(['customer', 'vehicle', 'serviceAdvisor'])
            ->orderByDesc('feedback_at')
            ->get();
    }

    public function exportExcel(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $tz = (string) config('garage.timezone');
        $stats = $this->getStats();
        $trend = $this->getTrend();
        $entries = $this->getFeedbackEntries();

        $summarySheet = [
            ['Tháng đang xem', Carbon::createFromFormat('Y-m-d', $this->month.'-01')->format('m/Y')],
            ['Số đánh giá', $stats['count']],
            ['Điểm trung bình', $stats['count'] > 0 ? $stats['avg'] : '—'],
            ['Khách chấm 5★', $stats['promoters']],
            ['Khách chấm từ 2★ trở xuống', $stats['detractors']],
            ['Chỉ số NPS', $stats['count'] > 0 ? $stats['nps'] : '—'],
            [],
            ['Xu hướng 6 tháng gần nhất', 'Số đánh giá', 'Điểm TB', '5★', '≤2★', 'NPS'],
        ];

        foreach ($trend as $item) {
            $summarySheet[] = [
                $item['label'],
                $item['count'],
                $item['count'] > 0 ? $item['avg'] : '—',
                $item['promoters'],
                $item['detractors'],
                $item['count'] > 0 ? $item['nps'] : '—',
            ];
        }

        $detailSheet = [[
            'Ngày đánh giá',
            'Ngày bàn giao',
            'Mã lệnh',
            'Biển số',
            'Khách hàng',
            'Cố vấn',
            'Điểm',
            'Nhận xét',
        ]];

        foreach ($entries as $order) {
            $detailSheet[] = [
                $order->feedback_at?->timezone($tz)->format('d/m/Y H:i') ?? '',
                $order->delivered_at?->timezone($tz)->format('d/m/Y') ?? '',
                $order->code,
                $order->vehicle?->license_plate ?? '',
                $order->customer?->name ?? '',
                $order->serviceAdvisor?->name ?? '',
                (int) $order->feedback_score,
                $order->feedback_comment ?? '',
            ];
        }

        return ReportWorkbook::download('bao-cao-nps-'.$this->month.'.xlsx', [
            'Tổng hợp & xu hướng' => $summarySheet,
            'Chi tiết đánh giá' => $detailSheet,
        ]);
    }

    /**
     * @return array{count: int, avg: float, promoters: int, detractors: int, nps: float, distribution: array<int, int>}
     */
    private function computeStatsForMonth(string $month): array
    {
        ['start' => $start, 'end' => $end] = PayrollService::monthRange($month);

        $scores = WorkOrder::query()
            ->whereNotNull('feedback_at')
            ->whereBetween('feedback_at', [$start, $end])
            ->pluck('feedback_score')
            ->map(fn ($s): int => (int) $s);

        $count = $scores->count();
        $avg = $count > 0 ? round($scores->avg(), 2) : 0.0;
        $promoters = $scores->filter(fn (int $s): bool => $s >= 5)->count();
        $detractors = $scores->filter(fn (int $s): bool => $s <= 2)->count();
        $nps = $count > 0 ? round((($promoters - $detractors) / $count) * 100, 1) : 0.0;

        $distribution = [];
        for ($i = 1; $i <= 5; $i++) {
            $distribution[$i] = $scores->filter(fn (int $s): bool => $s === $i)->count();
        }

        return compact('count', 'avg', 'promoters', 'detractors', 'nps', 'distribution');
    }
}
