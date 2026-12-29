<?php

namespace App\Filament\Resources\SupplierBills;

use App\Enums\SupplierBillStatus;
use App\Enums\SupplierPaymentMethod;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Filament\Resources\SupplierBills\Pages\ListSupplierBills;
use App\Filament\Support\PhoneTable;
use App\Models\CashMovement;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\PurchasingService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use UnitEnum;

class SupplierBillResource extends Resource
{
    protected static ?string $model = SupplierBill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Mua hàng';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Công nợ NCC';

    protected static ?string $modelLabel = 'công nợ NCC';

    protected static ?string $pluralModelLabel = 'công nợ NCC';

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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('supplier.name')
                    ->label('NCC')
                    ->searchable()
                    ->sortable()
                    // Điện thoại: số HĐ / phiếu nhập / ngày / hạn trả / phải trả / trạng thái bị ẩn nên ghi gọn dưới NCC.
                    ->description(fn (SupplierBill $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('bill_number')
                    ->label('Số HĐ')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->searchable(),
                TextColumn::make('goodsReceipt.code')
                    ->label('Phiếu nhập')
                    ->placeholder('—')
                    ->searchable()
                    ->url(fn (SupplierBill $record): ?string => $record->goods_receipt_id
                        ? GoodsReceiptResource::getUrl('view', ['record' => $record->goods_receipt_id])
                        : null)
                    ->color(fn (SupplierBill $record): ?string => $record->goods_receipt_id ? 'primary' : null)
                    ->visibleFrom('md'),
                TextColumn::make('bill_date')
                    ->label('Ngày HĐ')
                    ->date('d/m/Y')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('due_date')
                    ->label('Hạn trả')
                    ->date('d/m/Y')
                    ->placeholder('Trả ngay')
                    ->color(fn (SupplierBill $record): ?string => $record->due_date !== null
                        && $record->status !== SupplierBillStatus::Paid
                        && $record->due_date->isPast()
                        ? 'danger'
                        : null)
                    ->visibleFrom('md'),
                TextColumn::make('total_amount')
                    ->label('Phải trả')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visibleFrom('md'),
                TextColumn::make('paid_amount')
                    ->label('Đã trả')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visibleFrom('md')
                    ->toggleable(),
                TextColumn::make('outstanding')
                    ->label('Còn nợ')
                    ->state(fn (SupplierBill $record): string => VietnameseMoney::format($record->outstandingAmount()))
                    ->color(fn (SupplierBill $record): ?string => $record->outstandingAmount() > 0 ? 'danger' : 'success'),
                TextColumn::make('status')
                    ->label('TT')
                    ->badge()
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(SupplierBillStatus::class),
                SelectFilter::make('supplier_id')
                    ->label('Nhà cung cấp')
                    ->relationship('supplier', 'name')
                    ->searchable()
                    ->preload(),
                Filter::make('overdue')
                    ->label('Quá hạn thanh toán')
                    ->query(fn (Builder $query): Builder => $query
                        ->open()
                        ->whereNotNull('due_date')
                        ->whereDate('due_date', '<', now()->toDateString())),
            ])
            ->recordActions(PhoneTable::actions(fn (): array => [
                self::paymentsAction(),
                self::payAction(),
            ]))
            ->defaultSort('id', 'desc');
    }

    public static function paymentsAction(): Action
    {
        return Action::make('payments')
            ->label('Lịch sử thanh toán')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->modalWidth('3xl')
            ->modalHeading(fn (SupplierBill $record): string => 'Lịch sử thanh toán — '.($record->bill_number ?: ($record->goodsReceipt?->code ?? 'Công nợ #'.$record->id)))
            ->modalDescription(fn (SupplierBill $record): string => ($record->supplier?->name ?? 'NCC')
                .' · Phải trả '.VietnameseMoney::format($record->total_amount)
                .' · Đã trả '.VietnameseMoney::format($record->paid_amount)
                .' · Còn nợ '.VietnameseMoney::format($record->outstandingAmount()))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng')
            ->schema([
                TextEntry::make('no_payments')
                    ->hiddenLabel()
                    ->state('Chưa có lượt thanh toán nào.')
                    ->visible(fn (SupplierBill $record): bool => $record->payments->isEmpty()),
                RepeatableEntry::make('payments')
                    ->hiddenLabel()
                    ->visible(fn (SupplierBill $record): bool => $record->payments->isNotEmpty())
                    ->schema([
                        TextEntry::make('paid_at')
                            ->label('Thời điểm')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('amount')
                            ->label('Số tiền')
                            ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state)),
                        TextEntry::make('method')
                            ->label('Hình thức')
                            ->badge(),
                        TextEntry::make('reference')
                            ->label('Mã giao dịch')
                            ->placeholder('—'),
                        TextEntry::make('creator.name')
                            ->label('Người thực hiện')
                            ->placeholder('—'),
                        TextEntry::make('notes')
                            ->label('Ghi chú')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ])
                    ->columns(['md' => 3, 'xl' => 5]),
            ]);
    }

    public static function payAction(): Action
    {
        return Action::make('pay')
            ->label('Thanh toán')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (SupplierBill $record): bool => $record->outstandingAmount() > 0 && (User::current()?->isAdmin() ?? false))
            ->schema([
                MoneyInput::make('amount')
                    ->label('Số tiền')
                    ->required()
                    ->default(fn (SupplierBill $record): int => (int) round($record->outstandingAmount())),
                Select::make('method')
                    ->label('Hình thức')
                    ->options(SupplierPaymentMethod::class)
                    ->helperText('Tiền mặt được trừ vào ca quỹ đang mở.')
                    ->required()
                    ->native(false)
                    ->default(SupplierPaymentMethod::BankTransfer),
                DateTimePicker::make('paid_at')
                    ->label('Thời điểm')
                    ->default(now())
                    ->required()
                    ->native(false),
                TextInput::make('reference')
                    ->label('Mã giao dịch / phiếu chi')
                    ->maxLength(255),
                Textarea::make('notes')
                    ->label('Ghi chú')
                    ->rows(2),
            ])
            ->action(function (SupplierBill $record, array $data): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                try {
                    $payment = app(PurchasingService::class)->recordSupplierPayment(
                        $record,
                        $data['amount'],
                        $data['method'] instanceof SupplierPaymentMethod
                            ? $data['method']
                            : SupplierPaymentMethod::from((string) $data['method']),
                        $user->id,
                        $data['reference'] ?? null,
                        $data['notes'] ?? null,
                        isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
                    );
                    $outsideDrawer = $payment->method === SupplierPaymentMethod::Cash
                        && ! CashMovement::query()->whereMorphedTo('reference', $payment)->exists();
                    Notification::make()
                        ->title('Đã ghi nhận thanh toán NCC.')
                        ->body($outsideDrawer ? 'Không trừ vào ca quỹ đang mở, vì khoản này trả từ trước lúc mở ca.' : null)
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    /**
     * Dòng phụ dưới tên NCC, chỉ hiện trên điện thoại (thay các cột bị ẩn):
     * số HĐ · phiếu nhập · ngày HĐ · hạn trả (đỏ nếu quá hạn) · phải trả · trạng thái.
     */
    public static function phoneSummary(SupplierBill $record): Htmlable
    {
        $due = 'Trả ngay';

        if ($record->due_date !== null) {
            $late = $record->status !== SupplierBillStatus::Paid && $record->due_date->isPast();
            $text = e('Hạn '.$record->due_date->format('d/m/Y'));
            $due = new HtmlString($late ? '<span style="color:var(--gv-danger);font-weight:600">'.$text.'</span>' : $text);
        }

        return PhoneTable::summary([
            filled($record->bill_number) ? 'HĐ '.$record->bill_number : null,
            $record->goodsReceipt?->code,
            $record->bill_date?->format('d/m/Y'),
            $due,
            'Phải trả '.VietnameseMoney::format($record->total_amount),
            $record->status?->getLabel(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'goodsReceipt', 'payments.creator']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierBills::route('/'),
        ];
    }
}
