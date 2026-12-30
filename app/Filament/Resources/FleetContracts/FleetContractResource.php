<?php

namespace App\Filament\Resources\FleetContracts;

use App\Enums\CustomerType;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\FleetContracts\Pages\CreateFleetContract;
use App\Filament\Resources\FleetContracts\Pages\EditFleetContract;
use App\Filament\Resources\FleetContracts\Pages\ListFleetContracts;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\FleetContract;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class FleetContractResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && (! config('garage.preview') || static::getModel()::query()->exists());
    }

    protected static ?string $model = FleetContract::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Hợp đồng đội xe';

    protected static ?string $modelLabel = 'hợp đồng đội xe';

    protected static ?string $pluralModelLabel = 'hợp đồng đội xe';

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('customer_id')
                ->label('Khách công ty')
                ->relationship(
                    'customer',
                    'name',
                    // Filament truyền tham số theo tên: phải là $query.
                    fn (Builder $query): Builder => $query->where('customer_type', CustomerType::Company)->orderBy('name'),
                )
                // Kế toán hay tra công ty theo số điện thoại hoặc mã số thuế.
                ->searchable(['name', 'phone', 'tax_code'])
                ->preload()
                ->required()
                ->native(false),
            TextInput::make('code')
                ->label('Mã HĐ')
                ->required()
                ->unique(ignoreRecord: true)
                ->maxLength(30),
            TextInput::make('name')
                ->label('Tên hợp đồng')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            DatePicker::make('starts_at')->label('Hiệu lực từ')->required()->native(false),
            DatePicker::make('ends_at')
                ->label('Đến ngày')
                ->native(false)
                ->helperText('Để trống: không thời hạn.')
                ->afterOrEqual('starts_at')
                ->validationMessages(['after_or_equal' => 'Đến ngày phải bằng hoặc sau ngày Hiệu lực từ.']),
            TextInput::make('discount_percent')
                ->label('Chiết khấu %')
                ->helperText('Chưa tự trừ vào lệnh sửa chữa: cố vấn nhập ở ô Giảm giá của lệnh.')
                ->required()
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->default(0),
            MoneyInput::make('credit_limit')->label('Hạn mức công nợ (HĐ)')->maxValue(999999999999)->helperText('Để trống: dùng hạn mức trên hồ sơ khách.'),
            TextInput::make('payment_terms_days')
                ->label('Kỳ hạn thanh toán (ngày)')
                ->required()
                ->integer()
                ->minValue(0)
                ->maxValue(3650)
                ->default(30),
            Toggle::make('is_active')->label('Đang hiệu lực')->default(true)->inline(false),
            Textarea::make('notes')->label('Ghi chú')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Mã')->visibleFrom('md')->searchable(),
                TextColumn::make('customer.name')
                    ->label('Công ty')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'customer',
                        fn (Builder $customer): Builder => LicensePlateHelper::applyCustomerSearch($customer, $search),
                    ))
                    // Điện thoại: các cột mã / hợp đồng / CK / hạn mức / hết hạn bị ẩn nên ghi gọn dưới tên công ty.
                    ->description(fn (FleetContract $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('name')->label('Hợp đồng')->limit(30)->visibleFrom('md')->searchable(),
                TextColumn::make('discount_percent')->label('Chiết khấu')->formatStateUsing(fn (mixed $state): string => self::percent($state))->visibleFrom('md'),
                TextColumn::make('credit_limit')
                    ->label('Hạn mức')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->placeholder('—'),
                TextColumn::make('ends_at')->label('Hết hạn')->date('d/m/Y')->placeholder('Không hạn')->visibleFrom('md'),
                TextColumn::make('is_active')
                    ->label('Hiệu lực')
                    ->badge()
                    ->state(fn (FleetContract $record): string => $record->statusLabel())
                    ->color(fn (string $state): string => match ($state) {
                        'Đang hiệu lực' => 'success',
                        'Chưa tới ngày' => 'info',
                        default => 'gray',
                    }),
            ])
            // Cả chuỗi là một từ khóa: "0912 880 301" không bị tách thành nhiều mảnh.
            ->splitSearchTerms(false)
            ->recordActions([EditAction::make()])
            ->defaultSort('id', 'desc');
    }

    /**
     * Dòng phụ dưới tên công ty, chỉ hiện trên điện thoại: mã · hợp đồng · CK % · hạn mức · hết hạn.
     */
    public static function phoneSummary(FleetContract $record): Htmlable
    {
        return PhoneTable::summary([
            $record->code,
            filled($record->name) ? Str::limit((string) $record->name, 30) : null,
            $record->discount_percent !== null ? 'CK '.self::percent($record->discount_percent) : null,
            $record->credit_limit !== null ? 'Hạn mức '.VietnameseMoney::format($record->credit_limit) : null,
            $record->ends_at !== null ? 'Hết hạn '.$record->ends_at->format('d/m/Y') : 'Không hạn',
        ]);
    }

    /**
     * 10.00 → "10%", 7.50 → "7,5%".
     */
    private static function percent(mixed $value): string
    {
        return str_replace('.', ',', (string) (float) $value).'%';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('customer');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFleetContracts::route('/'),
            'create' => CreateFleetContract::route('/create'),
            'edit' => EditFleetContract::route('/{record}/edit'),
        ];
    }
}
