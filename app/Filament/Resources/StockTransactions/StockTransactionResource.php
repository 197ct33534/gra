<?php

namespace App\Filament\Resources\StockTransactions;

use App\Enums\StockTransactionType;
use App\Filament\Pages\StockTransfers;
use App\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Filament\Resources\StockTransactions\Pages\ListStockTransactions;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\Part;
use App\Models\Stocktake;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\VietnameseMoney;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

class StockTransactionResource extends Resource
{
    /** @var list<string> */
    public const RELATIONS = ['part.branch', 'creator', 'workOrder.vehicle', 'goodsReceipt', 'stocktake', 'stockTransfer'];

    protected static ?string $model = StockTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Thẻ kho';

    protected static ?string $modelLabel = 'thẻ kho';

    protected static ?string $pluralModelLabel = 'thẻ kho';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')
                    ->label('Mã phiếu')
                    ->state(fn (StockTransaction $record): string => self::referenceLabel($record))
                    ->url(fn (StockTransaction $record): ?string => self::referenceUrl($record))
                    ->color(fn (StockTransaction $record): ?string => self::referenceUrl($record) !== null ? 'primary' : null)
                    ->description(fn (StockTransaction $record): ?string => self::licensePlate($record))
                    ->visibleFrom('md'),
                TextColumn::make('created_at')
                    ->label('Ngày giao dịch')
                    ->dateTime('d/m/Y H:i')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('part.name')->wrap()
                    ->label('Phụ tùng')
                    // SKU (mọi màn hình) + trên điện thoại: loại / ngày / mã phiếu / đơn giá / người thực hiện.
                    ->description(fn (StockTransaction $record): Htmlable => new HtmlString(
                        e($record->part?->sku.(Branch::isMultiple() && $record->part?->branch !== null ? ' · '.$record->part->branch->code : '')).self::phoneSummary($record)->toHtml(),
                    ))
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::applySearch($query, $search)),
                TextColumn::make('transaction_type')
                    ->label('Loại giao dịch')
                    ->badge()
                    ->formatStateUsing(fn (StockTransactionType $state): string => $state->getLabel())
                    ->color(fn (StockTransactionType $state): string|array|null => $state->getColor())
                    ->visibleFrom('md'),
                TextColumn::make('quantity')
                    ->label('Số lượng')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success')
                    ->alignEnd(),
                TextColumn::make('running_balance')
                    ->label('Tồn lũy kế')
                    ->state(fn (StockTransaction $record): int => (int) ($record->getAttribute('running_balance') ?? 0))
                    ->numeric(decimalPlaces: 0)
                    ->alignEnd(),
                TextColumn::make('unit_price')
                    ->label('Đơn giá')
                    ->state(fn (StockTransaction $record): ?string => self::priceLabel($record))
                    ->description(fn (StockTransaction $record): ?string => self::priceLabel($record) !== null ? self::priceKind($record) : null)
                    ->placeholder('—')
                    ->visibleFrom('md'),
                TextColumn::make('note')->toggleable(isToggledHiddenByDefault: true)
                    ->label('Ghi chú')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->wrap(),
                TextColumn::make('creator.name')->toggleable(isToggledHiddenByDefault: true)
                    ->label('Người thực hiện')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('transaction_type')
                    ->label('Loại giao dịch')
                    ->options(StockTransactionType::class),
                SelectFilter::make('part_id')
                    ->label('Phụ tùng')
                    ->relationship('part', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Part $record): string => $record->name.' ('.$record->sku.')')
                    ->searchable()
                    ->preload(),
                Filter::make('created_at')
                    ->label('Ngày giao dịch')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày'),
                        DatePicker::make('until')->label('Đến ngày'),
                    ])
                    // Ngày là ngày ở Việt Nam, còn created_at lưu giờ UTC.
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', self::localDay($date)->utc()))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<', self::localDay($date)->addDay()->utc())))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        filled($data['from'] ?? null) ? Indicator::make('Từ ngày '.self::localDay($data['from'])->format('d/m/Y'))->removeField('from') : null,
                        filled($data['until'] ?? null) ? Indicator::make('Đến ngày '.self::localDay($data['until'])->format('d/m/Y'))->removeField('until') : null,
                    ])),
            ])
            ->recordActions([])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * @return array<class-string>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListStockTransactions::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(self::RELATIONS)
            ->select('stock_transactions.*')
            ->selectSub(
                // Trừ các biến động về sau để tính cả tồn đầu chưa ghi trên thẻ kho cũ.
                <<<'SQL'
                SELECT p.stock_quantity - COALESCE((
                    SELECT SUM(later.quantity)
                    FROM stock_transactions AS later
                    WHERE later.part_id = p.id
                      AND (later.created_at > stock_transactions.created_at
                        OR (later.created_at = stock_transactions.created_at AND later.id > stock_transactions.id))
                ), 0)
                FROM parts AS p
                WHERE p.id = stock_transactions.part_id
                SQL,
                'running_balance',
            );
    }

    /**
     * Dòng phụ dưới tên phụ tùng, chỉ hiện trên điện thoại (thay các cột bị ẩn):
     * loại giao dịch · ngày giờ · mã phiếu (bấm được) · biển số · đơn giá · người thực hiện · ghi chú.
     */
    public static function phoneSummary(StockTransaction $record): Htmlable
    {
        $reference = self::referenceLabel($record);
        $url = self::referenceUrl($record);
        $price = self::priceLabel($record);

        return PhoneTable::summary([
            $record->transaction_type?->getLabel(),
            'Tồn sau GD: '.(int) ($record->getAttribute('running_balance') ?? 0),
            $record->created_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
            $url !== null
                ? new HtmlString('<a href="'.e($url).'" style="color:#2563eb;text-decoration:underline">'.e($reference).'</a>')
                : ($reference !== '—' ? $reference : null),
            self::licensePlate($record),
            $price !== null ? $price.' ('.self::priceKind($record).')' : null,
            $record->creator?->name,
            $record->note,
        ]);
    }

    public static function referenceLabel(StockTransaction $record): string
    {
        $relation = $record->referenceRelation();

        if ($relation !== null) {
            return $record->{$relation}?->code ?? '#'.$record->reference_id;
        }

        return $record->transaction_type === StockTransactionType::Import && str_starts_with((string) $record->note, 'Tồn đầu kỳ') ? 'Tồn đầu kỳ' : '—';
    }

    public static function referenceUrl(StockTransaction $record): ?string
    {
        $relation = $record->referenceRelation();
        $document = $relation !== null ? $record->{$relation} : null;

        return match (true) {
            $document instanceof WorkOrder => WorkOrderResource::getUrl('view', ['record' => $document]),
            $document instanceof GoodsReceipt => GoodsReceiptResource::getUrl('view', ['record' => $document]),
            $document instanceof Stocktake => StocktakeResource::getUrl('view', ['record' => $document]),
            $document instanceof StockTransfer && StockTransfers::canAccess() => StockTransfers::getUrl(),
            default => null,
        };
    }

    public static function licensePlate(StockTransaction $record): ?string
    {
        return $record->referenceRelation() === 'workOrder' ? $record->workOrder?->vehicle?->license_plate : null;
    }

    /**
     * Giá nhập, giá vốn chỉ chủ gara được xem; giá bán của hàng xuất cho xe thì cố vấn xem được. Null = để trống.
     */
    public static function visiblePrice(StockTransaction $record): ?float
    {
        return $record->isSellingPrice() || User::currentCanSeeCosts() ? (float) $record->unit_price : null;
    }

    public static function priceKind(StockTransaction $record): string
    {
        return $record->isSellingPrice() ? 'giá bán' : 'giá vốn';
    }

    private static function priceLabel(StockTransaction $record): ?string
    {
        $price = self::visiblePrice($record);

        return $price === null ? null : VietnameseMoney::format($price);
    }

    private static function localDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($date, 0, 10), (string) config('garage.timezone'));
    }

    /**
     * Tìm theo phụ tùng (tên, SKU, mã OEM), mã phiếu, hoặc xe / khách của lệnh đã lấy hàng.
     *
     * @param  Builder<StockTransaction>  $query
     * @return Builder<StockTransaction>
     */
    private static function applySearch(Builder $query, string $search): Builder
    {
        $like = '%'.trim($search).'%';
        $forOrders = fn (Builder $query): Builder => $query
            ->whereIn('transaction_type', [StockTransactionType::ExportWorkOrder, StockTransactionType::Return])
            ->orWhere(fn (Builder $query): Builder => $query
                ->where('transaction_type', StockTransactionType::Import)
                ->where('note', 'like', StockTransaction::DIRECT_PURCHASE_NOTE.'%'));

        return $query->where(fn (Builder $query): Builder => $query
            ->whereHas('part', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('oem_code', 'like', $like)))
            // Dưới 3 ký tự thì biển số, số điện thoại nào cũng khớp.
            ->when(mb_strlen(trim($search)) >= 3, fn (Builder $query): Builder => $query
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where($forOrders)
                    ->whereHas('workOrder', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('code', 'like', $like)
                        ->orWhere(fn (Builder $query): Builder => LicensePlateHelper::applyOrderSearch($query, $search)))))
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where('transaction_type', StockTransactionType::Import)
                    ->where(fn (Builder $query): Builder => $query->whereNull('note')->orWhere('note', 'not like', StockTransaction::DIRECT_PURCHASE_NOTE.'%'))
                    ->whereHas('goodsReceipt', fn (Builder $query): Builder => $query->where('code', 'like', $like)))
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where('transaction_type', StockTransactionType::StocktakeAdjustment)
                    ->whereHas('stocktake', fn (Builder $query): Builder => $query->where('code', 'like', $like)))
                ->orWhere(fn (Builder $query): Builder => $query
                    ->whereIn('transaction_type', [StockTransactionType::TransferOut, StockTransactionType::TransferIn])
                    ->whereHas('stockTransfer', fn (Builder $query): Builder => $query->where('code', 'like', $like)))));
    }
}
