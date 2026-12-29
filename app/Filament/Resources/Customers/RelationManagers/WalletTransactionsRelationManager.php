<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\PhoneTable;
use App\Models\CustomerWalletTransaction;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Từng lần nạp, trừ ví: để trả lời "tôi nạp 500 sao còn 300". Chỉ xem.
 */
class WalletTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'walletTransactions';

    protected static ?string $title = 'Lịch sử ví';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedWallet;

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['invoice', 'creator']))
            ->columns([
                TextColumn::make('created_at')->label('Lúc')->dateTime('d/m/Y H:i')->visibleFrom('md'),
                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->formatStateUsing(fn (mixed $state): string => ((float) $state > 0 ? '+' : '').VietnameseMoney::format($state))
                    ->color(fn (mixed $state): string => (float) $state > 0 ? 'success' : 'danger')
                    ->weight('bold')
                    ->description(fn (CustomerWalletTransaction $record): Htmlable => PhoneTable::summary([
                        $record->created_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
                        $record->reason,
                        $record->creator?->name,
                    ])),
                TextColumn::make('balance_after')
                    ->label('Còn lại')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state)),
                TextColumn::make('reason')->label('Nội dung')->wrap()->visibleFrom('md'),
                TextColumn::make('invoice.invoice_number')
                    ->label('Hóa đơn')
                    ->placeholder('—')
                    ->color('primary')
                    ->url(fn (CustomerWalletTransaction $record): ?string => $record->invoice !== null
                        ? InvoiceResource::getUrl('index', ['search' => $record->invoice->invoice_number])
                        : null)
                    ->visibleFrom('md'),
                TextColumn::make('creator.name')->label('Người ghi')->placeholder('Tự động')->visibleFrom('md'),
            ])
            ->emptyStateHeading('Khách chưa nạp hay dùng ví lần nào')
            ->defaultSort('id', 'desc');
    }
}
