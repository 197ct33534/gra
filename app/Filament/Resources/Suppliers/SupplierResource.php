<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Filament\Support\PhoneTable;
use App\Models\Supplier;
use App\Models\User;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Mua hàng';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Nhà cung cấp';

    protected static ?string $modelLabel = 'nhà cung cấp';

    protected static ?string $pluralModelLabel = 'nhà cung cấp';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Mã NCC')
                ->required()
                ->maxLength(30)
                ->unique(ignoreRecord: true)
                // Kiểm tra trùng trên đúng mã sẽ lưu: "ncc-ad" và "NCC-AD" là một.
                ->mutateStateForValidationUsing(fn (?string $state): ?string => filled($state) ? mb_strtoupper(trim($state)) : $state)
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? mb_strtoupper(trim($state)) : $state),
            TextInput::make('name')
                ->label('Tên nhà cung cấp')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            TextInput::make('phone')
                ->label('Số điện thoại')
                ->tel()
                ->maxLength(20),
            TextInput::make('email')
                ->label('Email')
                ->email()
                ->maxLength(255),
            TextInput::make('tax_code')
                ->label('Mã số thuế')
                ->maxLength(20),
            TextInput::make('payment_terms_days')
                ->label('Hạn thanh toán (ngày)')
                ->integer()
                ->minValue(0)
                ->maxValue(365)
                ->default(0)
                ->dehydrateStateUsing(fn (mixed $state): int => (int) $state)
                ->helperText('0 = trả ngay khi nhập.'),
            Textarea::make('address')
                ->label('Địa chỉ')
                ->rows(2)
                ->columnSpanFull(),
            TextInput::make('bank_name')
                ->label('Ngân hàng')
                ->maxLength(255),
            TextInput::make('bank_account_no')
                ->label('Số tài khoản')
                ->maxLength(50),
            TextInput::make('bank_account_name')
                ->label('Chủ tài khoản')
                ->maxLength(255),
            Textarea::make('note')
                ->label('Ghi chú')
                ->rows(2)
                ->columnSpanFull(),
            Toggle::make('is_active')
                ->label('Đang hợp tác')
                ->default(true)
                ->inline(false),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('code')->label('Mã NCC')->badge(),
            TextEntry::make('name')->label('Tên nhà cung cấp'),
            TextEntry::make('phone')->label('SĐT')->placeholder('—'),
            TextEntry::make('email')->label('Email')->placeholder('—'),
            TextEntry::make('tax_code')->label('Mã số thuế')->placeholder('—'),
            TextEntry::make('payment_terms_days')->label('Hạn thanh toán')->suffix(' ngày'),
            TextEntry::make('open_debt')
                ->label('Công nợ hiện tại')
                ->state(fn (Supplier $record): string => VietnameseMoney::format(self::openDebt($record)))
                ->color(fn (Supplier $record): string => self::openDebt($record) > 0 ? 'danger' : 'success')
                ->url(fn (Supplier $record): ?string => self::openDebt($record) > 0
                    ? SupplierBillResource::getUrl('index', ['filters' => ['supplier_id' => ['value' => $record->id]]])
                    : null)
                ->visible(fn (): bool => User::currentCanSeeCosts()),
            TextEntry::make('purchase_orders_count')->label('Số đơn mua')->numeric(decimalPlaces: 0),
            TextEntry::make('goods_receipts_count')->label('Số phiếu nhập')->numeric(decimalPlaces: 0),
            TextEntry::make('address')->label('Địa chỉ')->placeholder('—')->columnSpanFull(),
            TextEntry::make('bank_name')->label('Ngân hàng')->placeholder('—'),
            TextEntry::make('bank_account_no')->label('Số tài khoản')->placeholder('—'),
            TextEntry::make('bank_account_name')->label('Chủ tài khoản')->placeholder('—'),
            TextEntry::make('note')->label('Ghi chú')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã')
                    ->badge()
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Tên NCC')
                    ->searchable()
                    ->sortable()
                    // Điện thoại: mã / SĐT / MST / hạn TT / đơn mua / phiếu nhập bị ẩn nên ghi gọn dưới tên.
                    ->description(fn (Supplier $record): Htmlable => PhoneTable::summary([
                        $record->code,
                        $record->phone,
                        filled($record->tax_code) ? 'MST '.$record->tax_code : null,
                        'Hạn TT '.$record->payment_terms_days.' ngày',
                        ($record->purchase_orders_count ?? 0).' đơn mua',
                        ($record->goods_receipts_count ?? 0).' phiếu nhập',
                    ])),
                TextColumn::make('phone')
                    ->label('SĐT')
                    ->visibleFrom('md')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('tax_code')
                    ->label('MST')
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable()
                    ->placeholder('—'),
                TextColumn::make('payment_terms_days')
                    ->label('Hạn thanh toán')
                    ->suffix(' ngày')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('purchase_orders_count')
                    ->label('Số đơn mua')
                    ->counts('purchaseOrders')
                    ->numeric(decimalPlaces: 0)
                    ->alignEnd()
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('goods_receipts_count')
                    ->label('Số phiếu nhập')
                    ->counts('goodsReceipts')
                    ->numeric(decimalPlaces: 0)
                    ->alignEnd()
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('open_debt')
                    ->label('Công nợ hiện tại')
                    ->state(fn (Supplier $record): string => VietnameseMoney::format(self::openDebt($record)))
                    ->color(fn (Supplier $record): ?string => self::openDebt($record) > 0 ? 'danger' : 'gray')
                    ->url(fn (Supplier $record): ?string => self::openDebt($record) > 0
                        ? SupplierBillResource::getUrl('index', ['filters' => ['supplier_id' => ['value' => $record->id]]])
                        : null)
                    ->alignEnd()
                    ->visible(fn (): bool => User::currentCanSeeCosts()),
                IconColumn::make('is_active')
                    ->label('Hoạt động')
                    ->boolean()
                    ->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Đang hợp tác')
                    ->trueLabel('Chỉ đang hợp tác')
                    ->falseLabel('Ngừng hợp tác')
                    ->placeholder('Tất cả'),
                Filter::make('has_debt')
                    ->label('Đang có công nợ')
                    ->query(fn (Builder $query): Builder => $query->whereHas('bills', fn (Builder $q): Builder => $q->open())),
            ])
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make(),
                EditAction::make(),
            ]))
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount(['purchaseOrders', 'goodsReceipts'])
            ->withSum(['bills as open_total_sum' => fn (Builder $query): Builder => $query->open()], 'total_amount')
            ->withSum(['bills as open_paid_sum' => fn (Builder $query): Builder => $query->open()], 'paid_amount');
    }

    public static function openDebt(Supplier $record): float
    {
        $total = (float) ($record->getAttribute('open_total_sum') ?? 0);
        $paid = (float) ($record->getAttribute('open_paid_sum') ?? 0);

        if ($total === 0.0 && $paid === 0.0 && $record->relationLoaded('bills')) {
            return max(0.0, round((float) $record->bills->sum(fn ($bill): float => $bill->outstandingAmount()), 2));
        }

        return max(0.0, round($total - $paid, 2));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'create' => CreateSupplier::route('/create'),
            'edit' => EditSupplier::route('/{record}/edit'),
        ];
    }
}
