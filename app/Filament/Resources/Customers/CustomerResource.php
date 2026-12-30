<?php

namespace App\Filament\Resources\Customers;

use App\Enums\CustomerType;
use App\Enums\LoyaltyTier;
use App\Enums\PaymentMethod;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\LoyaltyTransactionsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\VehiclesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\WalletTransactionsRelationManager;
use App\Filament\Resources\Vehicles\RelationManagers\WorkOrdersRelationManager;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\Customer;
use App\Models\User;
use App\Services\QuickReceptionService;
use App\Services\WalletService;
use App\Support\VietnameseMoney;
use BackedEnum;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Khách hàng';

    protected static ?string $modelLabel = 'khách hàng';

    protected static ?string $pluralModelLabel = 'khách hàng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Họ tên')
                    ->required()
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label('Số điện thoại')
                    ->tel()
                    ->required()
                    ->maxLength(20)
                    // Số chép từ Zalo hay có dấu cách hoặc +84: quy về một dạng rồi mới kiểm tra và lưu, để một số chỉ có một khách.
                    ->mutateStateForValidationUsing(fn (?string $state): string => QuickReceptionService::cleanPhone($state))
                    ->dehydrateStateUsing(fn (?string $state): string => QuickReceptionService::cleanPhone($state))
                    ->regex('/^0(3|5|7|8|9)\d{8}$/')
                    ->rule(fn (?Customer $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $existing = QuickReceptionService::findCustomer((string) $value, exceptId: $record?->id);

                        if ($existing instanceof Customer) {
                            $fail('Số này đã có khách: '.$existing->name.'.');
                        }
                    })
                    ->validationMessages([
                        'regex' => 'Số điện thoại phải là số di động Việt Nam, ví dụ 0901234567.',
                    ]),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                Select::make('customer_type')
                    ->label('Loại khách')
                    ->options(CustomerType::class)
                    ->required()
                    ->live()
                    ->native(false),
                Textarea::make('address')
                    ->label('Địa chỉ')
                    ->rows(3)
                    ->columnSpanFull()
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                TextInput::make('tax_code')
                    ->label('Mã số thuế')
                    ->maxLength(20)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                MoneyInput::make('credit_limit')
                    ->label('Hạn mức công nợ')
                    ->disabled(fn (): bool => ! self::canEditCreditLimit())
                    ->helperText(fn (): ?string => self::canEditCreditLimit() ? null : 'Chỉ chủ gara sửa hạn mức. Để trống là chưa giới hạn.')
                    ->visible(fn (Get $get): bool => $get('customer_type') === CustomerType::Company->value
                        || $get('customer_type') === CustomerType::Company),
                TextInput::make('payment_terms_days')
                    ->label('Kỳ hạn TT (ngày)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->visible(fn (Get $get): bool => $get('customer_type') === CustomerType::Company->value
                        || $get('customer_type') === CustomerType::Company),
                TextInput::make('loyalty_points')
                    ->label('Điểm loyalty')
                    ->numeric()
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn(['edit', 'view']),
                TextInput::make('loyalty_tier')
                    ->label('Hạng thành viên')
                    ->disabled()
                    ->dehydrated(false)
                    ->formatStateUsing(fn (mixed $state): string => ($state instanceof LoyaltyTier
                        ? $state
                        : LoyaltyTier::tryFrom((string) $state) ?? LoyaltyTier::Member)->getLabel())
                    ->visibleOn(['edit', 'view']),
                TextInput::make('wallet_balance')
                    ->label('Số dư ví trả trước')
                    ->disabled()
                    ->dehydrated(false)
                    ->formatStateUsing(fn ($state): string => VietnameseMoney::format((float) ($state ?? 0)))
                    ->visibleOn(['edit', 'view']),
                Toggle::make('messaging_opt_in')
                    ->label('Đồng ý nhận tin Zalo/SMS')
                    ->helperText(fn (): string => config('garage.policies.service_messages_need_consent')
                        ? 'Tắt thì không gửi tin nào cho khách.'
                        : 'Tắt thì không gửi nhắc bảo dưỡng, hỏi thăm, tiến độ sửa xe. Tin nhắc lịch hẹn, đã nhận tiền và hóa đơn điện tử vẫn gửi.')
                    ->inline(false)
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set): void {
                        if ($state) {
                            $set('messaging_opt_in_at', now());
                            $set('messaging_opt_in_source', 'manual');
                        }
                    }),
                Toggle::make('reminder_opt_out')
                    ->label('Không nhận tin nhắc bảo dưỡng')
                    ->helperText('Khách vẫn nhận tin báo đã nhận tiền.')
                    ->inline(false),
            ]);
    }

    public static function canEditCreditLimit(): bool
    {
        return User::current()?->isAdmin() !== false || config('garage.policies.advisor_edits_credit_limit');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Họ tên')
                    // Khách ở quầy hay đọc biển số; số điện thoại nhận cả dấu cách và +84.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => LicensePlateHelper::applyCustomerSearch($query, $search)
                        ->when(LicensePlateHelper::clean($search) !== '', fn (Builder $query): Builder => $query->orWhereHas(
                            'vehicles',
                            fn (Builder $query): Builder => $query->whereRaw(LicensePlateHelper::cleanedColumnSql('license_plate').' like ?', ['%'.LicensePlateHelper::clean($search).'%']),
                        ))))
                    ->sortable()
                    // Điện thoại: các cột SĐT / loại khách / số xe / hạng / ví bị ẩn nên ghi gọn dưới tên.
                    ->description(fn (Customer $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('phone')
                    ->label('Số điện thoại')
                    ->visibleFrom('md'),
                TextColumn::make('customer_type')
                    ->label('Loại khách')
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn (CustomerType $state): string => $state->getLabel())
                    ->color(fn (CustomerType $state): string => match ($state) {
                        CustomerType::Individual => 'info',
                        CustomerType::Company => 'warning',
                    }),
                TextColumn::make('vehicles_count')
                    ->label('Số xe')
                    ->counts('vehicles')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('loyalty_points')
                    ->label('Điểm')
                    ->visibleFrom('md')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('loyalty_tier')
                    ->label('Hạng')
                    ->visibleFrom('md')
                    ->badge()
                    ->toggleable(),
                TextColumn::make('wallet_balance')
                    ->label('Ví')
                    ->money('VND')
                    ->visibleFrom('md')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('customer_type')
                    ->label('Loại khách')
                    ->options(CustomerType::class),
            ])
            ->recordUrl(fn (Customer $record): string => static::getUrl('view', ['record' => $record]))
            // Máy tính: nút rời; điện thoại: gom vào nút ⋮ (App\Filament\Support\PhoneTable).
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make(),
                EditAction::make(),
                self::depositWalletAction(),
            ]))
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->modalDescription('Xe của các khách được chọn cũng bị xóa theo. Khách đã có lệnh sửa chữa hoặc giao dịch thì được giữ lại.'),
                ]),
            ])
            ->defaultSort('name');
    }

    /**
     * Dòng phụ dưới tên khách, chỉ hiện trên điện thoại: SĐT · loại khách · số xe · hạng · số dư ví (nếu có).
     */
    public static function phoneSummary(Customer $record): Htmlable
    {
        return PhoneTable::summary([
            $record->phone,
            $record->customer_type?->getLabel(),
            $record->vehicles_count !== null ? $record->vehicles_count.' xe' : null,
            $record->loyalty_tier?->getLabel(),
            (float) $record->wallet_balance > 0 ? 'Ví '.VietnameseMoney::format($record->wallet_balance) : null,
        ]);
    }

    public static function getRelations(): array
    {
        return [
            VehiclesRelationManager::class,
            WorkOrdersRelationManager::class,
            WalletTransactionsRelationManager::class,
            LoyaltyTransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }

    public static function depositWalletAction(): Action
    {
        return Action::make('depositWallet')
            ->label('Nạp ví')
            ->icon(Heroicon::OutlinedWallet)
            ->color('success')
            ->visible(fn (): bool => User::current()?->canSeeMoney() ?? false)
            ->form([
                MoneyInput::make('amount')
                    ->label('Số tiền nạp')
                    ->required(),
                Select::make('payment_method')
                    ->label('Khách trả bằng')
                    ->options(collect([PaymentMethod::Cash, PaymentMethod::BankTransfer, PaymentMethod::Card])
                        ->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->getLabel()])
                        ->all())
                    ->helperText('Tiền mặt được cộng vào ca quỹ đang mở.')
                    ->required()
                    ->native(false),
                Textarea::make('reason')
                    ->label('Lý do / ghi chú')
                    ->required()
                    ->rows(2)
                    ->default('Nạp tiền trả trước'),
            ])
            ->action(function (Customer $record, array $data, $livewire): void {
                try {
                    $tx = app(WalletService::class)->deposit(
                        $record,
                        VietnameseMoney::parse($data['amount']) ?? 0,
                        (string) $data['reason'],
                        User::current()?->id,
                        method: PaymentMethod::from((string) $data['payment_method']),
                    );
                    if ($livewire instanceof EditCustomer || $livewire instanceof ViewCustomer) {
                        $livewire->getRecord()->refresh();
                        $livewire->refreshFormData(['wallet_balance']);
                    }
                    Notification::make()
                        ->title('Đã nạp ví '.VietnameseMoney::format((float) $tx->amount))
                        ->body('Số dư: '.VietnameseMoney::format((float) $tx->balance_after))
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
