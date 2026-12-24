<?php

namespace App\Filament\Resources\StockTransactions;

use App\Enums\StockTransactionType;
use App\Filament\Resources\StockTransactions\Pages\ListStockTransactions;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\PhoneTable;
use App\Models\Part;
use App\Models\StockTransaction;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

class StockTransactionResource extends Resource
{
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
                    ->url(fn (StockTransaction $record): ?string => self::workOrderUrl($record))
                    ->color(fn (StockTransaction $record): ?string => self::workOrderUrl($record) !== null ? 'primary' : null)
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
                        e($record->part?->sku ?? '').self::phoneSummary($record)->toHtml(),
                    ))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('part', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                    }),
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
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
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
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date));
                    }),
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
            ->with(['part', 'creator', 'workOrder'])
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
     * loại giao dịch · ngày giờ · mã phiếu (bấm được nếu là lệnh sửa chữa) · đơn giá · người thực hiện · ghi chú.
     */
    public static function phoneSummary(StockTransaction $record): Htmlable
    {
        $reference = self::referenceLabel($record);
        $url = self::workOrderUrl($record);

        return PhoneTable::summary([
            $record->transaction_type?->getLabel(),
            'Tồn sau GD: '.(int) ($record->getAttribute('running_balance') ?? 0),
            $record->created_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
            $url !== null
                ? new HtmlString('<a href="'.e($url).'" style="color:#2563eb;text-decoration:underline">'.e($reference).'</a>')
                : ($reference !== '—' ? $reference : null),
            VietnameseMoney::format($record->unit_price),
            $record->creator?->name,
            $record->note,
        ]);
    }

    public static function referenceLabel(StockTransaction $record): string
    {
        if (self::linksToWorkOrder($record) && $record->workOrder !== null) {
            return $record->workOrder->code;
        }

        if ($record->transaction_type === StockTransactionType::Import && $record->note === 'Tồn đầu kỳ' && $record->reference_id === null) {
            return 'Tồn đầu kỳ';
        }

        return $record->reference_id !== null ? '#'.$record->reference_id : '—';
    }

    public static function workOrderUrl(StockTransaction $record): ?string
    {
        if (! self::linksToWorkOrder($record) || $record->workOrder === null) {
            return null;
        }

        return WorkOrderResource::getUrl('view', ['record' => $record->workOrder]);
    }

    private static function linksToWorkOrder(StockTransaction $record): bool
    {
        return in_array($record->transaction_type, [
            StockTransactionType::ExportWorkOrder,
            StockTransactionType::Return,
        ], true);
    }
}
