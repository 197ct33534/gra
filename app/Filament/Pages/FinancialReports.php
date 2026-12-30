<?php

namespace App\Filament\Pages;

use App\Enums\ActivityEvent;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\User;
use App\Services\AccountingExportService;
use App\Services\ActivityLogger;
use App\Services\FinancialReportService;
use App\Services\PayrollService;
use App\Support\ReportWorkbook;
use App\Support\VietnameseMoney;
use BackedEnum;
use Barryvdh\DomPDF\PDF;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class FinancialReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Thu ngân';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Tuổi nợ và lãi gộp';

    protected static ?string $title = 'Tuổi nợ và lãi gộp';

    protected static ?string $slug = 'financial-reports';

    protected string $view = 'filament.pages.financial-reports';

    public string $month = '';

    public static function canAccess(): bool
    {
        return User::current()?->isAdmin() ?? false;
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
     * @return array{
     *     aging: array<string, mixed>,
     *     ap: array<string, mixed>,
     *     pnl: array<string, mixed>,
     *     expenses: Collection<int, OperatingExpense>
     * }
     */
    public function getReport(): array
    {
        $finance = app(FinancialReportService::class);

        return [
            'aging' => $finance->agingReceivables(),
            'ap' => $finance->agingPayables(),
            'pnl' => $finance->monthlyPnL($this->month),
            'expenses' => $finance->monthlyOperatingExpenses($this->month),
        ];
    }

    public function editDueDateAction(): Action
    {
        return Action::make('editDueDate')
            ->label('Sửa hạn thanh toán')
            ->authorize(fn (): bool => static::canAccess())
            ->fillForm(fn (array $arguments): array => [
                'due_date' => Invoice::query()->find($arguments['id'])?->due_date?->toDateString(),
            ])
            ->schema([DatePicker::make('due_date')->label('Hạn thanh toán')->native(false)
                ->helperText('Để trống để dùng kỳ hạn của khách hoặc ngày dự kiến bảo hiểm thanh toán.')])
            ->action(function (array $arguments, array $data): void {
                $invoice = Invoice::query()->outstanding()->find($arguments['id']);

                // Thu ngân vừa thu đủ trong lúc hộp đang mở.
                if ($invoice === null) {
                    Notification::make()->title('Hóa đơn đã thu đủ, không còn hạn để sửa')->warning()->send();

                    return;
                }

                $invoice->update(['due_date' => $data['due_date'] ?: null]);
                Notification::make()->title('Đã lưu hạn thanh toán')->body($invoice->invoice_number)->success()->send();
            });
    }

    public function addExpenseAction(): Action
    {
        return Action::make('addExpense')
            ->label('Thêm chi phí vận hành')
            ->authorize(fn (): bool => static::canAccess())
            ->fillForm(fn (): array => [
                'expense_date' => $this->defaultExpenseDate(),
                'category' => 'Khác',
                'branch_id' => OperatingExpense::defaultBranchIdForCurrentUser(),
            ])
            ->schema([
                DatePicker::make('expense_date')
                    ->label('Ngày chi')
                    ->required()
                    ->native(false),
                Select::make('category')
                    ->label('Nhóm chi phí')
                    ->options(OperatingExpense::categories())
                    ->required(),
                TextInput::make('description')
                    ->label('Nội dung chi')
                    ->required()
                    ->maxLength(255),
                TextInput::make('amount')
                    ->label('Số tiền (VND)')
                    ->numeric()
                    ->minValue(1)
                    ->required(),
                Select::make('branch_id')
                    ->label('Chi nhánh')
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->nullable(),
                Textarea::make('note')
                    ->label('Ghi chú')
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->action(function (array $data): void {
                DB::transaction(function () use ($data): void {
                    OperatingExpense::query()->create([
                        'branch_id' => filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
                        'expense_date' => $data['expense_date'],
                        'category' => $data['category'],
                        'description' => $data['description'],
                        'amount' => $data['amount'],
                        'note' => $data['note'] ?? null,
                        'created_by' => auth()->id(),
                    ]);
                });

                // Ghi khoản chi của tháng khác: mở luôn tháng đó, nếu không người ghi tưởng chưa lưu và ghi lần nữa.
                $day = Carbon::parse($data['expense_date']);
                if (array_key_exists($day->format('Y-m'), static::monthOptions())) {
                    $this->month = $day->format('Y-m');
                }

                Notification::make()
                    ->title('Đã thêm chi phí vận hành')
                    ->body('Khoản chi ngày '.$day->format('d/m/Y').' tính vào tháng '.$day->format('m/Y').'.')
                    ->success()
                    ->send();
            });
    }

    public function deleteExpenseAction(): Action
    {
        return Action::make('deleteExpense')
            ->label('Xóa chi phí')
            ->requiresConfirmation()
            ->modalHeading('Xóa khoản chi phí vận hành?')
            ->modalDescription('Khoản chi này sẽ bị xóa khỏi báo cáo lợi nhuận ròng tháng.')
            ->authorize(fn (): bool => static::canAccess())
            ->action(function (array $arguments): void {
                $deleted = DB::transaction(function () use ($arguments): bool {
                    $expense = OperatingExpense::query()->lockForUpdate()->find($arguments['id']);

                    if ($expense === null) {
                        return false;
                    }

                    $expense->delete();
                    ActivityLogger::log(
                        ActivityEvent::ExpenseDeleted,
                        $expense,
                        'Xóa khoản chi '.$expense->expense_date?->format('d/m/Y').' '.$expense->description.': '.VietnameseMoney::format($expense->amount),
                        ['amount' => (float) $expense->amount, 'category' => $expense->category],
                    );

                    return true;
                });

                if (! $deleted) {
                    Notification::make()->title('Khoản chi này đã được xóa')->warning()->send();

                    return;
                }

                Notification::make()
                    ->title('Đã xóa chi phí vận hành')
                    ->success()
                    ->send();
            });
    }

    public static function money(float $amount): string
    {
        return VietnameseMoney::format($amount);
    }

    public function exportExcel(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);

        $report = $this->getReport();
        $pnl = $report['pnl'];
        $aging = $report['aging'];
        $ap = $report['ap'];
        $expenses = $report['expenses'];
        $tz = (string) config('garage.timezone');

        $sheets = [
            'Tổng hợp' => [
                ['Chỉ tiêu', 'Giá trị'],
                ['Tháng báo cáo', Carbon::createFromFormat('Y-m-d', $this->month.'-01')->format('m/Y')],
                ['Số xe đã bàn giao', $pnl['cars']],
                ['Doanh thu lệnh sửa chữa (chưa gồm VAT)', $pnl['delivered_revenue']],
                ['Tiền công', $pnl['delivered_labor']],
                ['Tiền phụ tùng', $pnl['delivered_parts']],
                ['Giá vốn', $pnl['delivered_cogs']],
                ['Đã hoàn lại khách (chưa gồm VAT)', $pnl['refunded']],
                ['Lãi gộp (đã trừ tiền hoàn)', $pnl['delivered_gross_profit']],
                ['Chi phí lương', $pnl['payroll_cost']],
                ['Chi phí vận hành', $pnl['operating_expenses']],
                ['Trong đó chi phí nhỏ ghi ở Sổ quỹ', $pnl['petty_cash']],
                ['Tổng chi phí lương & vận hành', $pnl['total_operating_cost']],
                ['Lợi nhuận ròng ước tính', $pnl['net_profit']],
                ['Hóa đơn lập trong tháng', $pnl['invoice_billed']],
                ['Đã thu trên hóa đơn lập trong tháng', $pnl['invoice_collected']],
                ['Chưa thu trên hóa đơn lập trong tháng', $pnl['invoice_outstanding']],
                ['Tổng phải thu (Tuổi nợ)', $aging['total']],
                ['Tổng phải trả NCC (Tuổi nợ)', $ap['total']],
            ],
            'Tuổi nợ phải thu' => array_merge(
                [['Số hóa đơn', 'Khách / đơn vị trả', 'Biển số', 'Ngày tạo', 'Nhóm tuổi nợ', 'Tuổi nợ (ngày)', 'Hạn thanh toán', 'Quá hạn (ngày)', 'Còn phải thu']],
                array_map(fn (array $row): array => [
                    $row['invoice']->invoice_number,
                    $row['invoice']->payer_name ?: ($row['invoice']->workOrder?->customer?->name ?? ''),
                    $row['invoice']->workOrder?->vehicle?->license_plate,
                    $row['invoice']->created_at?->timezone($tz)->format('d/m/Y'),
                    $aging['buckets'][$row['bucket']]['label'] ?? $row['bucket'],
                    $row['days'],
                    $row['due_date'] ? Carbon::parse($row['due_date'])->format('d/m/Y') : null,
                    $row['overdue_days'],
                    $row['outstanding'],
                ], $aging['rows']),
                [['Tổng', null, null, null, null, null, null, null, $aging['total']]],
            ),
            'Tuổi nợ NCC' => array_merge(
                [['Số phiếu', 'Nhà cung cấp', 'Ngày lập', 'Nhóm tuổi nợ', 'Tuổi nợ (ngày)', 'Hạn thanh toán', 'Quá hạn (ngày)', 'Còn phải trả']],
                array_map(fn (array $row): array => [
                    $row['bill']->bill_number ?? ('#'.$row['bill']->id),
                    $row['bill']->supplier?->name,
                    ($row['bill']->bill_date ?? $row['bill']->created_at)?->format('d/m/Y'),
                    $ap['buckets'][$row['bucket']]['label'] ?? $row['bucket'],
                    $row['days'],
                    $row['due_date'] ? Carbon::parse($row['due_date'])->format('d/m/Y') : null,
                    $row['overdue_days'],
                    $row['outstanding'],
                ], $ap['rows']),
                [['Tổng', null, null, null, null, null, null, $ap['total']]],
            ),
            'Chi phí vận hành' => array_merge(
                [['Ngày chi', 'Nhóm chi phí', 'Nội dung', 'Chi nhánh', 'Số tiền', 'Ghi chú']],
                $expenses->map(fn (OperatingExpense $expense): array => [
                    $expense->expense_date?->format('d/m/Y'),
                    $expense->category,
                    $expense->description,
                    $expense->branch?->name,
                    (float) $expense->amount,
                    $expense->note,
                ])->all(),
                $pnl['petty_cash'] > 0 ? [['Cả tháng', 'Chi phí nhỏ', 'Chi phí nhỏ ghi ở Sổ quỹ', null, $pnl['petty_cash'], null]] : [],
                [['Tổng', null, null, null, $pnl['operating_expenses'], null]],
            ),
        ];

        return ReportWorkbook::download('tuoi-no-lai-gop-'.$this->month.'.xlsx', $sheets);
    }

    public function exportPdf(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $date = now(config('garage.timezone'));
        $pdf = $this->makePdf($date);

        return response()->streamDownload(fn () => print ($pdf->output()),
            'bao-cao-tai-chinh-'.$this->month.'-'.$date->format('d-m-Y').'.pdf',
            ['Content-Type' => 'application/pdf']);
    }

    /**
     * @return array{month: string, date: Carbon, report: array<string, mixed>}
     */
    public function pdfViewData(?Carbon $date = null): array
    {
        return [
            'month' => $this->month,
            'date' => $date ?? now(config('garage.timezone')),
            'report' => $this->getReport(),
        ];
    }

    /** Cùng cấu hình với các PDF lệnh sửa chữa: A4 + font DejaVu Sans (có dấu tiếng Việt). */
    public function makePdf(?Carbon $date = null): PDF
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.financial-summary', $this->pdfViewData($date))
            ->setPaper('a4')
            ->setOption('defaultFont', 'DejaVu Sans');
    }

    public function exportSalesCsv(): StreamedResponse
    {
        return app(AccountingExportService::class)->monthlySalesCsv($this->month);
    }

    public function exportPurchaseCsv(): StreamedResponse
    {
        return app(AccountingExportService::class)->monthlyPurchaseCsv($this->month);
    }

    private function defaultExpenseDate(): string
    {
        $tz = (string) config('garage.timezone');

        return $this->month === PayrollService::currentMonth()
            ? now($tz)->toDateString()
            : $this->month.'-01';
    }
}
