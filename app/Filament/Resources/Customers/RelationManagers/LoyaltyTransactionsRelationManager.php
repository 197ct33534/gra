<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\PhoneTable;
use App\Models\LoyaltyTransaction;
use BackedEnum;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Từng lần cộng, đổi điểm của khách. Chỉ xem.
 */
class LoyaltyTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyTransactions';

    protected static ?string $title = 'Lịch sử điểm';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedStar;

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['workOrder', 'creator']))
            ->columns([
                TextColumn::make('created_at')->label('Lúc')->dateTime('d/m/Y H:i')->visibleFrom('md'),
                TextColumn::make('points')
                    ->label('Điểm')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').number_format($state, 0, ',', '.'))
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger')
                    ->weight('bold')
                    ->description(fn (LoyaltyTransaction $record): Htmlable => PhoneTable::summary([
                        $record->created_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
                        $record->reason,
                        $record->creator?->name,
                    ])),
                TextColumn::make('balance_after')->label('Còn lại')->numeric(decimalPlaces: 0, locale: 'vi'),
                TextColumn::make('reason')->label('Nội dung')->wrap()->visibleFrom('md'),
                TextColumn::make('workOrder.code')
                    ->label('Lệnh')
                    ->placeholder('—')
                    ->color('primary')
                    ->url(fn (LoyaltyTransaction $record): ?string => $record->workOrder !== null
                        ? WorkOrderResource::getUrl('view', ['record' => $record->workOrder])
                        : null)
                    ->visibleFrom('md'),
                TextColumn::make('creator.name')->label('Người ghi')->placeholder('Tự động')->visibleFrom('md'),
            ])
            ->emptyStateHeading('Khách chưa có điểm lần nào')
            ->defaultSort('id', 'desc');
    }
}
