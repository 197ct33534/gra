<?php

namespace App\Filament\Resources\GoodsReceipts;

use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use App\Filament\Resources\GoodsReceipts\Pages\ListGoodsReceipts;
use App\Filament\Resources\GoodsReceipts\Pages\ViewGoodsReceipt;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Support\PhoneTable;
use App\Models\GoodsReceipt;
use App\Models\Part;
use App\Models\User;
use App\Rules\NotInFuture;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class GoodsReceiptResource extends Resource
{
    protected static ?string $model = GoodsReceipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Mua hàng';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Phiếu nhập kho';

    protected static ?string $modelLabel = 'phiếu nhập kho';

    protected static ?string $pluralModelLabel = 'phiếu nhập kho';

    protected static ?string $recordTitleAttribute = 'code';

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')
                ->label('Nhà cung cấp')
                ->relationship('supplier', 'name', fn (Builder $query): Builder => $query->active()->orderBy('name'))
                ->getOptionLabelFromRecordUsing(fn ($record): string => $record->displayLabel())
                ->searchable(['code', 'name'])
                ->preload()
                ->required()
                ->native(false),
            DateTimePicker::make('received_at')
                ->label('Thời điểm nhập')
                ->default(now())
                ->rule(new NotInFuture)
                ->required()
                ->native(false),
            TextInput::make('invoice_no_supplier')
                ->label('Số HĐ NCC')
                ->maxLength(50),
            DatePicker::make('invoice_date')
                ->label('Ngày HĐ NCC')
                ->native(false)
                ->rule(new NotInFuture)
                ->default(fn (): string => now((string) config('garage.timezone'))->toDateString()),
            TextInput::make('vat_rate')
                ->label('VAT %')
                ->integer()
                ->minValue(0)
                ->maxValue(20)
                ->default((int) config('garage.purchasing.default_vat_rate', 8))
                ->required(),
            Textarea::make('notes')
                ->label('Ghi chú')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('lines')
                ->label('Dòng nhập')
                ->schema([
                    Select::make('part_id')
                        ->label('Phụ tùng')
                        ->options(fn (): array => Part::query()->orderBy('name')->get()
                            ->mapWithKeys(fn (Part $part): array => [$part->id => $part->sku.' — '.$part->name])
                            ->all())
                        ->searchable()
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set): void {
                            $part = Part::query()->find($state);
                            if ($part instanceof Part) {
                                $set('unit_cost', (int) round((float) $part->cost_price));
                            }
                        }),
                    TextInput::make('quantity')
                        ->label('Số lượng')
                        ->integer()
                        ->minValue(1)
                        ->default(1)
                        ->required(),
                    MoneyInput::make('unit_cost')
                        ->label('Giá nhập')
                        ->required(),
                ])
                ->columns(3)
                ->columnSpanFull()
                ->minItems(1)
                ->defaultItems(1)
                ->addActionLabel('Thêm dòng')
                ->dehydrated(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('code')->label('Mã phiếu'),
            TextEntry::make('supplier.name')->label('NCC'),
            TextEntry::make('purchaseOrder.code')->label('Đơn mua')->placeholder('Nhập lẻ')
                ->url(fn (GoodsReceipt $record): ?string => $record->purchase_order_id
                    ? PurchaseOrderResource::getUrl('view', ['record' => $record->purchase_order_id]) : null),
            TextEntry::make('received_at')->label('Nhập lúc')->dateTime('d/m/Y H:i'),
            TextEntry::make('invoice_no_supplier')->label('Số HĐ NCC')->placeholder('—'),
            TextEntry::make('invoice_date')->label('Ngày hóa đơn')->date('d/m/Y')->placeholder('—'),
            RepeatableEntry::make('items')
                ->label('Phụ tùng đã nhập')
                ->schema([
                    TextEntry::make('part.sku')->label('Mã phụ tùng'),
                    TextEntry::make('part.name')->label('Phụ tùng'),
                    TextEntry::make('quantity')->label('Số lượng')->numeric(decimalPlaces: 0),
                    TextEntry::make('unit_cost')->label('Đơn giá')
                        ->formatStateUsing(fn ($state): string => VietnameseMoney::format($state))
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                    TextEntry::make('line_total')->label('Thành tiền trước thuế')
                        ->formatStateUsing(fn ($state): string => VietnameseMoney::format($state))
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                ])->columns(['md' => 3, 'xl' => 5])->columnSpanFull(),
            TextEntry::make('amount_before_vat')->label('Cộng trước thuế')
                ->formatStateUsing(fn ($state): string => VietnameseMoney::format($state))
                ->visible(fn (): bool => User::currentCanSeeCosts()),
            TextEntry::make('vat_amount')->label(fn (GoodsReceipt $record): string => 'VAT ('.$record->vat_rate.'%)')
                ->formatStateUsing(fn ($state): string => VietnameseMoney::format($state))
                ->visible(fn (): bool => User::currentCanSeeCosts()),
            TextEntry::make('total_amount')
                ->label('Tổng có VAT')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                ->visible(fn (): bool => User::currentCanSeeCosts()),
            TextEntry::make('bill.status')
                ->label('Trạng thái công nợ')
                ->badge()
                ->placeholder('—')
                ->url(fn (GoodsReceipt $record): ?string => $record->bill
                    ? SupplierBillResource::getUrl('index', ['search' => $record->code])
                    : null),
            TextEntry::make('bill.due_date')
                ->label('Hạn thanh toán')
                ->date('d/m/Y')
                ->placeholder('Trả ngay')
                ->visible(fn (GoodsReceipt $record): bool => $record->bill !== null),
            TextEntry::make('bill.paid_amount')
                ->label('Đã trả NCC')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                ->visible(fn (GoodsReceipt $record): bool => $record->bill !== null && User::currentCanSeeCosts()),
            TextEntry::make('bill_outstanding')
                ->label('Còn nợ NCC')
                ->state(fn (GoodsReceipt $record): string => $record->bill
                    ? VietnameseMoney::format($record->bill->outstandingAmount())
                    : '—')
                ->color(fn (GoodsReceipt $record): ?string => ($record->bill?->outstandingAmount() ?? 0) > 0 ? 'danger' : 'success')
                ->url(fn (GoodsReceipt $record): ?string => $record->bill
                    ? SupplierBillResource::getUrl('index', ['search' => $record->code])
                    : null)
                ->visible(fn (GoodsReceipt $record): bool => $record->bill !== null && User::currentCanSeeCosts()),
            TextEntry::make('notes')->label('Ghi chú')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã')
                    // Cầm hóa đơn giấy thì tìm theo số hóa đơn; hoặc theo đơn mua, phụ tùng đã nhập.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('code', 'like', "%{$search}%")
                        ->orWhere('invoice_no_supplier', 'like', "%{$search}%")
                        ->orWhereHas('purchaseOrder', fn (Builder $query): Builder => $query->where('code', 'like', "%{$search}%"))
                        ->orWhereHas('items.part', fn (Builder $query): Builder => $query
                            ->where(fn (Builder $query): Builder => $query->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))))
                    ->sortable()
                    // Điện thoại: NCC / ngày nhập / đơn mua / công nợ / người nhập bị ẩn nên ghi gọn dưới mã.
                    ->description(fn (GoodsReceipt $record): Htmlable => PhoneTable::summary([
                        $record->supplier?->name,
                        filled($record->invoice_no_supplier) ? 'HĐ '.$record->invoice_no_supplier : null,
                        $record->received_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
                        $record->purchaseOrder?->code ?? 'Nhập lẻ',
                        $record->bill?->status?->getLabel(),
                        $record->creator?->name,
                    ])),
                TextColumn::make('supplier.name')
                    ->label('NCC')
                    ->visibleFrom('md')
                    ->searchable(),
                TextColumn::make('invoice_no_supplier')
                    ->label('Số HĐ NCC')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->toggleable(),
                TextColumn::make('purchaseOrder.code')
                    ->label('Đơn mua')
                    ->placeholder('Nhập lẻ')
                    ->url(fn (GoodsReceipt $record): ?string => $record->purchase_order_id
                        ? PurchaseOrderResource::getUrl('view', ['record' => $record->purchase_order_id])
                        : null)
                    ->color(fn (GoodsReceipt $record): ?string => $record->purchase_order_id ? 'primary' : null)
                    ->visibleFrom('md')
                    ->toggleable(),
                TextColumn::make('received_at')
                    ->label('Ngày nhập')
                    ->dateTime('d/m/Y H:i')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('total_amount')
                    ->label('Tổng')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visible(fn (): bool => User::currentCanSeeCosts()),
                TextColumn::make('bill.status')
                    ->label('Công nợ')
                    ->badge()
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label('Người nhập')
                    ->visibleFrom('md')
                    ->toggleable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'purchaseOrder', 'creator', 'items.part', 'bill']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGoodsReceipts::route('/'),
            'create' => CreateGoodsReceipt::route('/create'),
            'view' => ViewGoodsReceipt::route('/{record}'),
        ];
    }
}
