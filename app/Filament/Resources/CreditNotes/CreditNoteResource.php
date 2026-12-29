<?php

namespace App\Filament\Resources\CreditNotes;

use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\PhoneTable;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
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
                    ->description(fn (CreditNote $record): string => $record->refund_method?->getLabel() ?? self::UNKNOWN_METHOD),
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
            ->recordActions([
                ViewAction::make()->modalHeading(fn (CreditNote $record): string => 'Phiếu '.$record->code),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['invoice.workOrder.customer', 'invoice.workOrder.vehicle', 'workOrder.vehicle', 'creator']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditNotes::route('/'),
        ];
    }
}
