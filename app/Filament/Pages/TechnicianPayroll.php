<?php

namespace App\Filament\Pages;

use App\Filament\Forms\MoneyInput;
use App\Models\TechnicianPayAdjustment;
use App\Models\User;
use App\Models\WorkOrderItem;
use App\Services\PayrollService;
use App\Support\ReportWorkbook;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Bảng lương thợ (lương cứng, phụ cấp, lương khoán) và năng suất cầu nâng — chỉ chủ gara xem.
 */
class TechnicianPayroll extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Lương khoán & năng suất';

    protected static ?string $title = 'Lương thợ & năng suất';

    protected static ?string $slug = 'technician-payroll';

    protected string $view = 'filament.pages.technician-payroll';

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
        $now = Carbon::now((string) config('garage.timezone'))->startOfMonth();
        $options = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $now->copy()->subMonths($i);
            $options[$month->format('Y-m')] = 'Tháng '.$month->format('m/Y');
        }

        return $options;
    }

    /**
     * @return array{
     *     technicians: list<array<string, mixed>>,
     *     lifts: list<array<string, mixed>>,
     *     details: array<int, list<array<string, string>>>,
     *     total: float,
     *     total_base_salary: float,
     *     total_allowances: float,
     *     total_deductions: float,
     *     total_payroll: float
     * }
     */
    public function getReport(): array
    {
        $payroll = app(PayrollService::class);
        $technicians = $payroll->technicianSummary($this->month);
        $timezone = (string) config('garage.timezone');
        $details = $payroll->deliveredLaborItems($this->month)
            ->groupBy('technician_id')
            ->map(fn ($items): array => $items->map(fn (WorkOrderItem $item): array => [
                'date' => $item->workOrder?->delivered_at?->timezone($timezone)->format('d/m') ?? '',
                'code' => $item->workOrder?->code ?? '',
                'plate' => $item->workOrder?->vehicle?->license_plate ?? '',
                'job' => ($item->service?->name ?? 'Dịch vụ #'.$item->item_id).((float) $item->quantity !== 1.0 ? ' × '.(float) $item->quantity : ''),
                'labor' => VietnameseMoney::format($item->subtotal),
                'payout' => VietnameseMoney::format($payroll->itemPayout($item)),
                'estimated' => $item->technician_payout === null ? 'ước tính' : '',
            ])->values()->all())
            ->all();

        $collection = collect($technicians);

        return [
            'technicians' => $technicians,
            'lifts' => $payroll->liftSummary($this->month),
            'details' => $details,
            'total' => round((float) $collection->sum('payout'), 2),
            'total_base_salary' => round((float) $collection->sum('base_salary'), 2),
            'total_allowances' => round((float) $collection->sum('allowances'), 2),
            'total_deductions' => round((float) $collection->sum('deductions'), 2),
            'total_payroll' => round((float) $collection->sum('total_pay'), 2),
        ];
    }

    public function editAdjustmentAction(): Action
    {
        return Action::make('editAdjustment')
            ->label('Chỉnh lương cứng & phụ cấp')
            ->authorize(fn (): bool => static::canAccess())
            ->modalHeading(function (array $arguments): string {
                $tech = User::query()->find($arguments['technician_id'] ?? null);

                return 'Điều chỉnh lương tháng '.Carbon::createFromFormat('!Y-m', $this->month)->format('m/Y').($tech ? ' — '.$tech->name : '');
            })
            ->fillForm(function (array $arguments): array {
                $existing = TechnicianPayAdjustment::query()
                    ->where('technician_id', (int) ($arguments['technician_id'] ?? 0))
                    ->where('month', $this->month)
                    ->first();

                return [
                    'base_salary' => (int) round((float) ($existing?->base_salary ?? 0)),
                    'allowances' => (int) round((float) ($existing?->allowances ?? 0)),
                    'deductions' => (int) round((float) ($existing?->deductions ?? 0)),
                ];
            })
            ->schema([
                MoneyInput::make('base_salary')
                    ->maxValue(999999999999)
                    ->label('Lương cứng')
                    ->required()
                    ->default(0),
                MoneyInput::make('allowances')
                    ->maxValue(999999999999)
                    ->label('Phụ cấp')
                    ->required()
                    ->default(0),
                MoneyInput::make('deductions')
                    ->maxValue(999999999999)
                    ->label('Khấu trừ')
                    ->required()
                    ->default(0),
            ])
            ->action(function (array $arguments, array $data): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                $techId = (int) ($arguments['technician_id'] ?? 0);
                User::query()->findOrFail($techId);

                app(PayrollService::class)->upsertAdjustment(
                    $techId,
                    $this->month,
                    (float) (VietnameseMoney::parse($data['base_salary']) ?? 0),
                    (float) (VietnameseMoney::parse($data['allowances']) ?? 0),
                    (float) (VietnameseMoney::parse($data['deductions']) ?? 0),
                    $user->id,
                );

                Notification::make()
                    ->title('Đã cập nhật lương cứng & phụ cấp')
                    ->success()
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Tải bảng lương (CSV)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportExcel(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $report = $this->getReport();

        $techRows = [[
            'Thợ',
            'Số hạng mục',
            'Số xe',
            'Tiền công làm ra',
            'Tỷ lệ %',
            'Giờ chuẩn',
            'Giờ thực tế',
            'Làm lại (BH)',
            'Lương khoán',
            'Lương cứng',
            'Phụ cấp',
            'Khấu trừ',
            'Tổng thực nhận',
        ]];

        foreach ($report['technicians'] as $row) {
            $techRows[] = [
                $row['technician']->name,
                $row['jobs'],
                $row['cars'],
                (float) $row['labor'],
                (float) $row['rate'],
                round($row['minutes'] / 60, 4),
                round(($row['actual_minutes'] ?? 0) / 60, 4),
                $row['redo'],
                (float) $row['payout'],
                (float) $row['base_salary'],
                (float) $row['allowances'],
                (float) $row['deductions'],
                (float) $row['total_pay'],
            ];
        }

        $techRows[] = [
            'Tổng cộng',
            null,
            null,
            collect($report['technicians'])->sum('labor'),
            null,
            round(collect($report['technicians'])->sum('minutes') / 60, 4),
            round(collect($report['technicians'])->sum('actual_minutes') / 60, 4),
            collect($report['technicians'])->sum('redo'),
            $report['total'],
            $report['total_base_salary'],
            $report['total_allowances'],
            $report['total_deductions'],
            $report['total_payroll'],
        ];

        $liftRows = [['Cầu nâng', 'Xe đã giao', 'Tiền công', 'Tiền phụ tùng', 'Xe nằm xưởng TB (giờ)']];
        foreach ($report['lifts'] as $lift) {
            $liftRows[] = [
                $lift['lift'],
                $lift['cars'],
                (float) $lift['labor'],
                (float) $lift['parts'],
                (float) $lift['avg_hours'],
            ];
        }

        return ReportWorkbook::download('bang-luong-tho-'.$this->month.'.xlsx', [
            'Bảng lương thợ' => $techRows,
            'Năng suất cầu nâng' => $liftRows,
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = app(PayrollService::class)->technicianSummary($this->month);
        $filename = 'luong-khoan-'.$this->month.'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            // BOM để Excel đọc đúng tiếng Việt.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Thợ', 'Số hạng mục', 'Số xe', 'Tiền công làm ra', 'Tỷ lệ %', 'Giờ chuẩn', 'Giờ thực tế', 'Làm lại (BH)', 'Tiền khoán', 'Lương cứng', 'Phụ cấp', 'Khấu trừ', 'Tổng thực nhận']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['technician']->name,
                    $row['jobs'],
                    $row['cars'],
                    (int) round($row['labor']),
                    $row['rate'],
                    round($row['minutes'] / 60, 4),
                    round(($row['actual_minutes'] ?? 0) / 60, 4),
                    $row['redo'],
                    (int) round($row['payout']),
                    (int) round($row['base_salary']),
                    (int) round($row['allowances']),
                    (int) round($row['deductions']),
                    (int) round($row['total_pay']),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function money(float $amount): string
    {
        return VietnameseMoney::format($amount);
    }
}
