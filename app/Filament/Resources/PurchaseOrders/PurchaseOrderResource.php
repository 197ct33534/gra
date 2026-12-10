<?php

namespace App\Filament\Resources\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Support\PhoneTable;
use App\Models\GoodsReceipt;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\PurchasingService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Mua hàng';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Đơn mua hàng';

    protected static ?string $modelLabel = 'đơn mua hàng';

    protected static ?string $pluralModelLabel = 'đơn mua hàng';

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Mã đơn')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            Select::make('supplier_id')
                ->label('Nhà cung cấp')
                ->relationship('supplier', 'name', fn (Builder $query): Builder => $query->active()->orderBy('name'))
                ->getOptionLabelFromRecordUsing(fn ($record): string => $record->displayLabel())
                ->searchable()
                ->preload()
                ->required()
                ->native(false)
                ->disabled(fn (?PurchaseOrder $record): bool => $record instanceof PurchaseOrder && ! $record->status->canEditItems()),
            DatePicker::make('expected_at')
                ->label('Ngày nhận dự kiến')
                ->native(false),
            Textarea::make('notes')
                ->label('Ghi chú')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Dòng phụ tùng')
                ->relationship()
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
                    TextInput::make('quantity_ordered')
                        ->label('SL đặt')
                        ->numeric()
                        ->minValue(1)
                        ->default(1)
                        ->required(),
                    MoneyInput::make('unit_cost')
                        ->label('Giá nhập')
                        ->required(),
                    TextInput::make('note')
                        ->label('Ghi chú dòng')
                        ->maxLength(255),
                ])
                ->columns(4)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Thêm phụ tùng')
                ->disabled(fn (?PurchaseOrder $record): bool => $record instanceof PurchaseOrder && ! $record->status->canEditItems()),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('code')->label('Mã đơn'),
            TextEntry::make('supplier.name')->label('NCC'),
            TextEntry::make('status')->label('Trạng thái')->badge(),
            TextEntry::make('expected_at')->label('Dự kiến nhận')->date('d/m/Y')->placeholder('—'),
            TextEntry::make('ordered_at')->label('Ngày đặt')->dateTime('d/m/Y H:i')->placeholder('—'),
            TextEntry::make('creator.name')->label('Người tạo')->placeholder('—'),
            TextEntry::make('subtotal')
                ->label('Tạm tính')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                ->visible(fn (): bool => User::currentCanSeeCosts()),
            TextEntry::make('notes')->label('Ghi chú')->placeholder('—')->columnSpanFull(),
            RepeatableEntry::make('goodsReceipts')
                ->label('Phiếu nhập & Công nợ NCC')
                ->visible(fn (PurchaseOrder $record): bool => $record->goodsReceipts->isNotEmpty())
                ->schema([
                    TextEntry::make('code')->label('Phiếu nhập')
                        ->url(fn (GoodsReceipt $record): string => GoodsReceiptResource::getUrl('view', ['record' => $record])),
                    TextEntry::make('received_at')->label('Ngày nhập')->dateTime('d/m/Y H:i'),
                    TextEntry::make('total_amount')
                        ->label('Tổng phiếu')
                        ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                    TextEntry::make('bill.bill_number')
                        ->label('Số HĐ NCC')
                        ->placeholder('—'),
                    TextEntry::make('bill.status')
                        ->label('TT công nợ')
                        ->badge()
                        ->placeholder('—'),
                    TextEntry::make('bill_outstanding')
                        ->label('Còn nợ NCC')
                        ->state(fn (GoodsReceipt $record): string => $record->bill
                            ? VietnameseMoney::format($record->bill->outstandingAmount())
                            : '—')
                        ->color(fn (GoodsReceipt $record): ?string => ($record->bill?->outstandingAmount() ?? 0) > 0 ? 'danger' : 'success')
                        ->url(fn (GoodsReceipt $record): ?string => $record->bill
                            ? SupplierBillResource::getUrl('index', ['tableSearch' => $record->code])
                            : null)
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                ])->columns(['md' => 3, 'xl' => 6])->columnSpanFull(),
            RepeatableEntry::make('items')
                ->label('Dòng phụ tùng')
                ->schema([
                    TextEntry::make('part.sku')->label('Mã phụ tùng'),
                    TextEntry::make('part.name')->label('Phụ tùng'),
                    TextEntry::make('quantity_ordered')->label('SL đặt')->numeric(decimalPlaces: 0),
                    TextEntry::make('quantity_received')->label('SL đã nhập')->numeric(decimalPlaces: 0),
                    TextEntry::make('remaining_quantity')
                        ->label('SL còn lại')
                        ->state(fn (PurchaseOrderItem $record): float => $record->remainingQuantity())
                        ->numeric(decimalPlaces: 0)
                        ->color(fn (PurchaseOrderItem $record): string => $record->remainingQuantity() > 0 ? 'warning' : 'success'),
                    TextEntry::make('unit_cost')
                        ->label('Giá nhập')
                        ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                    TextEntry::make('line_total')
                        ->label('Thành tiền')
                        ->state(fn (PurchaseOrderItem $record): float => $record->lineTotal())
                        ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                        ->visible(fn (): bool => User::currentCanSeeCosts()),
                ])
                ->columns(['md' => 4, 'xl' => 7])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã')
                    ->searchable()
                    ->sortable()
                    // Điện thoại: NCC / tạm tính / dự kiến nhận / ngày đặt bị ẩn nên ghi gọn dưới mã.
                    ->description(fn (PurchaseOrder $record): Htmlable => PhoneTable::summary([
                        $record->supplier?->name,
                        User::currentCanSeeCosts() ? VietnameseMoney::format($record->subtotal) : null,
                        $record->expected_at !== null ? 'Dự kiến '.$record->expected_at->format('d/m/Y') : null,
                        $record->ordered_at !== null
                            ? 'Đặt '.$record->ordered_at->timezone((string) config('garage.timezone'))->format('d/m/Y H:i')
                            : null,
                    ])),
                TextColumn::make('supplier.name')
                    ->label('NCC')
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge(),
                TextColumn::make('subtotal')
                    ->label('Tạm tính')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visible(fn (): bool => User::currentCanSeeCosts())
                    ->visibleFrom('md'),
                TextColumn::make('expected_at')
                    ->label('Dự kiến nhận')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->visibleFrom('md'),
                TextColumn::make('ordered_at')
                    ->label('Ngày đặt')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(PurchaseOrderStatus::class),
            ])
            // Máy tính: nút rời; điện thoại: gom vào nút ⋮ (App\Filament\Support\PhoneTable).
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (PurchaseOrder $record): bool => $record->status->canEditItems()),
                self::markOrderedAction(),
                self::receiveAction(),
            ]))
            ->defaultSort('id', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'creator', 'items.part', 'goodsReceipts.bill']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }

    public static function markOrderedAction(): Action
    {
        return Action::make('markOrdered')
            ->label('Đặt hàng')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading('Xác nhận đã đặt hàng NCC?')
            ->visible(fn (PurchaseOrder $record): bool => $record->status === PurchaseOrderStatus::Draft)
            ->action(function (PurchaseOrder $record, mixed $livewire): void {
                try {
                    app(PurchasingService::class)->markOrdered($record);
                    Notification::make()->title('Đã chuyển đơn sang trạng thái Đã đặt.')->success()->send();

                    if ($livewire instanceof EditPurchaseOrder) {
                        $livewire->redirect(self::getUrl('view', ['record' => $record]));
                    }
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancelOrder')
            ->label('Hủy đơn')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [
                PurchaseOrderStatus::Draft,
                PurchaseOrderStatus::Ordered,
            ], true))
            ->action(function (PurchaseOrder $record, mixed $livewire): void {
                try {
                    app(PurchasingService::class)->cancelPurchaseOrder($record);
                    Notification::make()->title('Đã hủy đơn mua.')->success()->send();

                    if ($livewire instanceof EditPurchaseOrder) {
                        $livewire->redirect(self::getUrl('view', ['record' => $record]));
                    }
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function receiveAction(): Action
    {
        return Action::make('receiveGoods')
            ->label('Nhập kho theo đơn')
            ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
            ->color('success')
            ->visible(fn (PurchaseOrder $record): bool => $record->status->canReceive())
            ->modalWidth('3xl')
            ->schema(fn (PurchaseOrder $record): array => [
                TextInput::make('invoice_no_supplier')
                    ->label('Số HĐ NCC')
                    ->maxLength(50),
                DatePicker::make('invoice_date')
                    ->label('Ngày HĐ NCC')
                    ->native(false)
                    ->default(now()),
                TextInput::make('vat_rate')
                    ->label('VAT %')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(20)
                    ->default((int) config('garage.purchasing.default_vat_rate', 8))
                    ->required(),
                Repeater::make('lines')
                    ->label('Chi tiết nhập kho (mặc định nhận đủ SL còn lại)')
                    ->schema([
                        Hidden::make('purchase_order_item_id'),
                        TextInput::make('part_label')
                            ->label('Phụ tùng')
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('quantity')
                            ->label('SL nhập đợt này')
                            ->numeric()
                            ->minValue(0)
                            ->required(),
                        MoneyInput::make('unit_cost')
                            ->label('Giá nhập')
                            ->required(),
                    ])
                    ->columns(3)
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->default(fn (): array => $record->items()
                        ->with('part')
                        ->get()
                        ->filter(fn (PurchaseOrderItem $item): bool => $item->remainingQuantity() > 0)
                        ->values()
                        ->map(fn (PurchaseOrderItem $item): array => [
                            'purchase_order_item_id' => $item->id,
                            'part_label' => ($item->part?->sku ? $item->part->sku.' — ' : '').($item->part?->name ?? '#'.$item->part_id).' (còn '.$item->remainingQuantity().')',
                            'quantity' => (int) round($item->remainingQuantity()),
                            'unit_cost' => (int) round((float) $item->unit_cost),
                        ])
                        ->all()),
                Textarea::make('notes')
                    ->label('Ghi chú phiếu nhập')
                    ->rows(2),
            ])
            ->action(function (PurchaseOrder $record, array $data): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                $overrides = [];
                foreach ($data['lines'] ?? [] as $line) {
                    $poItemId = isset($line['purchase_order_item_id']) ? (int) $line['purchase_order_item_id'] : 0;
                    if ($poItemId <= 0) {
                        continue;
                    }
                    $overrides[$poItemId] = [
                        'quantity' => $line['quantity'] ?? 0,
                        'unit_cost' => $line['unit_cost'] ?? 0,
                    ];
                }

                try {
                    $receipt = app(PurchasingService::class)->receiveFromPurchaseOrder(
                        $record,
                        $user->id,
                        $overrides,
                        $data['invoice_no_supplier'] ?? null,
                        isset($data['invoice_date']) ? Carbon::parse($data['invoice_date']) : null,
                        $data['notes'] ?? null,
                        isset($data['vat_rate']) ? (int) $data['vat_rate'] : null,
                    );

                    Notification::make()
                        ->title('Đã nhập kho '.$receipt->code)
                        ->body('Tổng '.VietnameseMoney::format($receipt->total_amount).' (đã gồm VAT).')
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()
                        ->title($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
