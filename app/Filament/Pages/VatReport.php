<?php

namespace App\Filament\Pages;

use App\Enums\EInvoiceStatus;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\SupplierBill;
use App\Models\User;
use App\Support\ReportWorkbook;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class VatReport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Thu ngân';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Báo cáo VAT';

    protected static ?string $title = 'Báo cáo VAT đầu ra / đầu vào';

    protected static ?string $slug = 'vat-report';

    protected string $view = 'filament.pages.vat-report';

    /**
     * @var array{from?: string, to?: string}|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return User::current()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $tz = (string) config('garage.timezone');
        $this->form->fill([
            'from' => now($tz)->startOfMonth()->toDateString(),
            'to' => now($tz)->endOfMonth()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('from')->label('Từ ngày')->required()->native(false),
                DatePicker::make('to')->label('Đến ngày')->required()->native(false),
            ])
            ->statePath('data')
            ->columns(2);
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function outputInvoices(): Collection
    {
        [$from, $to] = $this->range();

        return Invoice::query()
            ->with('workOrder.customer', 'workOrder.vehicle')
            ->whereBetween(DB::raw('COALESCE(einvoice_issued_at, created_at)'), [$from->copy()->utc(), $to->copy()->utc()])
            ->orderByRaw('COALESCE(einvoice_issued_at, created_at)')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, SupplierBill>
     */
    public function inputBills(): Collection
    {
        [$from, $to] = $this->range();

        return SupplierBill::query()
            ->with('supplier')
            // whereDate: SQLite lưu ngày kèm 00:00:00, so thẳng chuỗi sẽ sót hóa đơn ngày cuối kỳ.
            ->whereDate('bill_date', '>=', $from->toDateString())
            ->whereDate('bill_date', '<=', $to->toDateString())
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{before: float, vat: float, total: float}
     */
    public function outputTotals(): array
    {
        $rows = $this->outputInvoices();

        return [
            'before' => round((float) $rows->sum(fn (Invoice $i): float => (float) ($i->amount_before_vat ?? 0)), 2),
            'vat' => round((float) $rows->sum(fn (Invoice $i): float => (float) ($i->vat_amount ?? 0)), 2),
            'total' => round((float) $rows->sum('total_amount'), 2),
        ];
    }

    /**
     * @return array{before: float, vat: float, total: float}
     */
    public function inputTotals(): array
    {
        $rows = $this->inputBills();

        return [
            'before' => round((float) $rows->sum('amount_before_vat'), 2),
            'vat' => round((float) $rows->sum('vat_amount'), 2),
            'total' => round((float) $rows->sum('total_amount'), 2),
        ];
    }

    public function editReasonAction(): Action
    {
        return Action::make('editReason')
            ->label('Ghi lý do áp dụng VAT 0%')
            ->authorize(fn (): bool => static::canAccess())
            ->fillForm(fn (array $arguments): array => Invoice::query()
                ->where('vat_rate', 0)
                ->findOrFail($arguments['id'])
                ->only('vat_zero_reason'))
            ->schema([
                Textarea::make('vat_zero_reason')
                    ->label('Lý do theo chứng từ')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $arguments, array $data): void {
                Invoice::query()
                    ->where('vat_rate', 0)
                    ->findOrFail($arguments['id'])
                    ->update(['vat_zero_reason' => $data['vat_zero_reason']]);

                Notification::make()
                    ->title('Đã cập nhật lý do VAT 0%')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array{
     *     period: string,
     *     net: float,
     *     refunded: float,
     *     sections: array<string, array{rows: Collection<int, array<string, mixed>>, party: string}>
     * }
     */
    public function report(): array
    {
        [$from, $to] = $this->range();
        $out = $this->outputInvoices();
        $in = $this->inputBills();
        $sales = $out->map(function (Invoice $invoice): array {
            $customer = $invoice->workOrder?->customer;
            $insurance = $invoice->isInsurancePayer();

            return [
                'code' => $invoice->invoice_number,
                'date' => ($invoice->einvoice_issued_at ?? $invoice->created_at)?->timezone(config('garage.timezone'))->format('d/m/Y'),
                'name' => $invoice->payer_name ?: ($insurance ? $invoice->workOrder?->insurance_company : $customer?->name),
                'tax' => $insurance ? null : $customer?->tax_code,
                'rate' => $invoice->vat_rate,
                'before' => (float) $invoice->amount_before_vat,
                'vat' => (float) $invoice->vat_amount,
                'total' => (float) $invoice->total_amount,
                'reason' => $invoice->vat_rate === 0 ? ($invoice->vat_zero_reason ?: 'Cần xác minh căn cứ áp dụng 0%') : null,
                'date_source' => match (true) {
                    $invoice->einvoice_status === EInvoiceStatus::Canceled => 'HĐĐT đã hủy',
                    $invoice->einvoice_issued_at !== null => 'Phát hành điện tử',
                    default => 'Ngày tạo nội bộ',
                },
                'id' => $invoice->id,
            ];
        });
        $purchases = $in->map(fn (SupplierBill $bill): array => [
            'code' => $bill->bill_number,
            'date' => $bill->bill_date?->format('d/m/Y'),
            'name' => $bill->supplier?->name,
            'tax' => $bill->supplier?->tax_code,
            'rate' => $bill->vat_rate,
            'before' => (float) $bill->amount_before_vat,
            'vat' => (float) $bill->vat_amount,
            'total' => (float) $bill->total_amount,
            'reason' => null,
            'date_source' => 'Ngày hóa đơn đầu vào',
            'id' => $bill->id,
        ]);

        return [
            'period' => $from->format('d/m/Y').' – '.$to->format('d/m/Y'),
            'net' => round($sales->sum('vat') - $purchases->sum('vat'), 2),
            'refunded' => CreditNote::refundedBetween($from, $to),
            'sections' => [
                'Đầu ra' => ['rows' => $sales, 'party' => 'Bên trả'],
                'Đầu vào' => ['rows' => $purchases, 'party' => 'Nhà cung cấp'],
            ],
        ];
    }

    public function applyPeriod(): void
    {
        $this->validate(
            ['data.from' => 'required|date', 'data.to' => 'required|date|after_or_equal:data.from'],
            ['data.to.after_or_equal' => 'Đến ngày phải bằng hoặc sau Từ ngày.'],
        );
    }

    public function exportExcel(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $this->applyPeriod();
        $report = $this->report();
        $sheets = ['Tổng hợp' => [['Kỳ báo cáo', $report['period']]]];
        foreach ($report['sections'] as $name => $section) {
            $rows = $section['rows'];
            $sheets[$name] = [['Số hóa đơn', 'Ngày', $section['party'], 'Mã số thuế', 'VAT (%)', 'Trước thuế', 'VAT', 'Tổng', 'Lý do 0%', 'Nguồn ngày']];
            foreach ($rows as $row) {
                unset($row['id']);
                $sheets[$name][] = array_values($row);
            }
            $sheets[$name][] = ['Tổng', null, null, null, null, $rows->sum('before'), $rows->sum('vat'), $rows->sum('total')];
            $sheets['Tổng hợp'][] = ['VAT '.$name, $rows->sum('vat')];
        }
        $sheets['Tổng hợp'][] = ['Chênh lệch tạm tính nếu đủ điều kiện khấu trừ', $report['net']];
        $sheets['Tổng hợp'][] = ['Đã hoàn lại khách trong kỳ (chưa trừ vào VAT đầu ra)', $report['refunded']];

        [$from, $to] = $this->range();

        return ReportWorkbook::download('vat-'.$from->format('Y-m-d').'-'.$to->format('Y-m-d').'.xlsx', $sheets);
    }

    public function money(mixed $amount): string
    {
        return VietnameseMoney::format($amount);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(): array
    {
        $tz = (string) config('garage.timezone');
        $fromValue = filled($this->data['from'] ?? null) ? (string) $this->data['from'] : now($tz)->startOfMonth()->toDateString();
        $toValue = filled($this->data['to'] ?? null) ? (string) $this->data['to'] : now($tz)->endOfMonth()->toDateString();
        $from = Carbon::parse($fromValue, $tz)->startOfDay();
        $to = Carbon::parse($toValue, $tz)->endOfDay();

        return [$from, $to];
    }
}
