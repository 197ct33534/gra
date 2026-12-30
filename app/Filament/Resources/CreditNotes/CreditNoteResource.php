<?php

namespace App\Filament\Resources\CreditNotes;

use App\Enums\CreditNoteStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\LocalDateRange;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CreditNoteService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Component;
use UnitEnum;

class CreditNoteResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && (! config('garage.preview') || static::getModel()::query()->exists());
    }

    protected static ?string $model = CreditNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static string|UnitEnum|null $navigationGroup = 'Thu ngân';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Phiếu điều chỉnh giảm';

    protected static ?string $modelLabel = 'phiếu điều chỉnh giảm';

    protected static ?string $pluralModelLabel = 'phiếu điều chỉnh giảm';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextEntry::make('amount')
                    ->label('Số tiền hoàn')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state)),
                TextEntry::make('refund_method')->label('Trả lại khách bằng')->placeholder(self::UNKNOWN_METHOD),
                TextEntry::make('customer')->label('Khách')->state(fn (CreditNote $record): string => self::customerName($record)),
                TextEntry::make('workOrder.vehicle.license_plate')->label('Biển số')->placeholder('—'),
                TextEntry::make('invoice.invoice_number')
                    ->label('Hóa đơn')
                    ->color('primary')
                    ->url(fn (CreditNote $record): ?string => self::invoiceUrl($record)),
                TextEntry::make('workOrder.code')->label('Lệnh sửa chữa')->placeholder('—'),
                TextEntry::make('reason')->label('Lý do')->columnSpanFull(),
                TextEntry::make('notes')->label('Ghi chú thêm')->placeholder('—')->columnSpanFull(),
                TextEntry::make('creator.name')->label('Người lập')->placeholder('—'),
                TextEntry::make('issued_at')->label('Ngày lập')->dateTime('d/m/Y H:i'),
                TextEntry::make('restock')->label('Hoàn kho phụ tùng')->formatStateUsing(fn (mixed $state): string => $state ? 'Có' : 'Không'),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('void_reason')
                    ->label('Lý do hủy')
                    ->visible(fn (CreditNote $record): bool => $record->status === CreditNoteStatus::Void)
                    ->helperText(fn (CreditNote $record): string => trim(($record->voider?->name ?? '').' · '.($record->voided_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i') ?? ''), ' ·')),
            ]);
    }

    private const UNKNOWN_METHOD = 'Chưa rõ cách trả';

    private static function customerName(CreditNote $record): string
    {
        return $record->invoice instanceof Invoice ? InvoiceResource::payerDisplay($record->invoice) : '—';
    }

    private static function invoiceUrl(CreditNote $record): ?string
    {
        return $record->invoice instanceof Invoice
            ? InvoiceResource::getUrl('index', ['search' => $record->invoice->invoice_number])
            : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã')
                    // Khách quay lại hỏi tiền hoàn thì chỉ đọc biển số, tên hoặc số điện thoại.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('code', 'like', '%'.$search.'%')
                        ->orWhereHas('invoice', fn (Builder $query): Builder => $query->matchingSearch($search))))
                    // Điện thoại: các cột còn lại bị ẩn nên ghi gọn dưới mã.
                    ->description(fn (CreditNote $record): Htmlable => PhoneTable::summary([
                        self::customerName($record),
                        $record->workOrder?->vehicle?->license_plate,
                        $record->invoice?->invoice_number,
                        $record->workOrder?->code,
                        $record->status?->getLabel(),
                        $record->restock ? 'Hoàn kho' : null,
                        $record->issued_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
                        filled($record->reason) ? Str::limit($record->reason, 40) : null,
                    ])),
                TextColumn::make('customer')
                    ->label('Khách')
                    ->state(fn (CreditNote $record): string => self::customerName($record))
                    ->description(fn (CreditNote $record): ?string => $record->workOrder?->vehicle?->license_plate)
                    ->visibleFrom('md')
                    ->wrap(),
                TextColumn::make('invoice.invoice_number')
                    ->label('Hóa đơn')
                    ->url(fn (CreditNote $record): ?string => self::invoiceUrl($record))
                    ->color('primary')
                    ->description(fn (CreditNote $record): ?string => $record->workOrder?->code)
                    ->visibleFrom('md'),
                TextColumn::make('amount')
                    ->label('Số hoàn')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->description(fn (CreditNote $record): string => $record->refund_method?->getLabel() ?? self::UNKNOWN_METHOD)
                    ->summarize(Sum::make()
                        ->label('Tổng đã hoàn')
                        ->query(fn (BaseBuilder $query): BaseBuilder => $query->where('status', CreditNoteStatus::Issued->value))
                        ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state ?? 0))),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->limit(40)
                    ->tooltip(fn (CreditNote $record): string => $record->reason)
                    ->wrap()
                    ->visibleFrom('md'),
                IconColumn::make('restock')->label('Hoàn kho')->boolean()->visibleFrom('md'),
                TextColumn::make('status')->label('TT')->badge()->visibleFrom('md'),
                TextColumn::make('issued_at')->label('Ngày lập')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (CreditNote $record): ?string => $record->creator?->name)
                    ->visibleFrom('md'),
            ])
            ->filters([
                Filter::make('issued_at')
                    ->schema([
                        DatePicker::make('from')->label('Lập từ ngày')->native(false),
                        DatePicker::make('until')->label('Đến ngày')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => LocalDateRange::apply($query, 'issued_at', $data))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        filled($data['from'] ?? null) ? 'Từ '.Carbon::parse($data['from'])->format('d/m/Y') : null,
                        filled($data['until'] ?? null) ? 'Đến '.Carbon::parse($data['until'])->format('d/m/Y') : null,
                    ])),
                SelectFilter::make('status')->label('Trạng thái')->options(CreditNoteStatus::class),
            ])
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make()->modalHeading(fn (CreditNote $record): string => 'Phiếu '.$record->code),
                self::voidAction(),
            ]))
            ->defaultSort('id', 'desc');
    }

    public static function voidAction(): Action
    {
        return Action::make('void')
            ->label('Hủy phiếu')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('void')
            // Người khác vừa hủy khi hộp đang mở: giữ nút để lần gửi này báo được lý do.
            ->visible(fn (CreditNote $record, Component $livewire, Action $action): bool => $record->status === CreditNoteStatus::Issued || OpenModal::isFilling($livewire, $action->getName()))
            ->modalHeading(fn (CreditNote $record): string => 'Hủy phiếu '.$record->code.'?')
            ->modalDescription(fn (CreditNote $record): string => 'Hóa đơn '.($record->invoice?->invoice_number ?? '').' được cộng lại '.VietnameseMoney::format($record->amount)
                .($record->restock ? ', phụ tùng đã hoàn kho được trừ lại' : '').'. Phiếu vẫn còn trong danh sách, ghi "Đã hủy". Không khôi phục được.')
            ->schema([
                Textarea::make('reason')->label('Lý do hủy')->placeholder('VD: gõ thừa một số 0')->required()->maxLength(255)->rows(2),
            ])
            ->modalSubmitActionLabel('Hủy phiếu')
            ->action(function (CreditNote $record, array $data): void {
                try {
                    $returned = app(CreditNoteService::class)->void($record, (string) $data['reason'], (int) User::current()?->id);
                } catch (DomainException $exception) {
                    Notification::make()->title('Không hủy được phiếu')->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Đã hủy phiếu '.$record->code)
                    ->body($record->refund_method === PaymentMethod::Cash
                        ? ($returned ? 'Ca quỹ đang mở đã ghi thu lại '.VietnameseMoney::format($record->amount).'.' : 'Ca lập phiếu đã đóng nên két hôm nay không đổi.')
                        : null)
                    ->success()
                    ->send();
            });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['invoice.workOrder.customer', 'invoice.workOrder.vehicle', 'workOrder.vehicle', 'creator', 'voider']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditNotes::route('/'),
        ];
    }
}
