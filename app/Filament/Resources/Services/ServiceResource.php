<?php

namespace App\Filament\Resources\Services;

use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Filament\Support\AccentlessSearch;
use App\Filament\Support\PhoneTable;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PayrollService;
use App\Support\VietnameseMoney;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Dịch vụ';

    protected static ?string $modelLabel = 'dịch vụ';

    protected static ?string $pluralModelLabel = 'dịch vụ';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Mã dịch vụ')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    // Vehicle tìm lần bảo dưỡng gần nhất theo đúng các mã này.
                    ->disabled(fn (?Service $record): bool => self::isMaintenanceCode($record))
                    ->helperText(fn (?Service $record): ?string => self::isMaintenanceCode($record) ? 'Nhắc bảo dưỡng dựa vào mã này để biết xe đã bảo dưỡng, nên không đổi được.' : null)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, TextInput $component): void {
                        if (blank($state)) {
                            return;
                        }

                        $component->state(mb_strtoupper(trim($state)));
                    })
                    ->dehydrateStateUsing(
                        fn (?string $state): ?string => filled($state) ? mb_strtoupper(trim($state)) : $state,
                    ),
                TextInput::make('name')
                    ->label('Tên dịch vụ')
                    ->required()
                    ->maxLength(255),
                MoneyInput::make('labor_cost')
                    ->label('Tiền công')
                    ->required(),
                MoneyInput::make('technician_payout')
                    ->label('Khoán cố định cho thợ / lần làm')
                    ->helperText(fn (): string => 'Để trống: thợ hưởng theo % tiền công (mặc định '.PayrollService::defaultRate().'%).')
                    ->rules(['nullable', 'integer', 'min:0']),
                TextInput::make('standard_time_minutes')
                    ->label('Thời gian chuẩn')
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(9999)
                    ->suffix('phút')
                    ->default(60),
                TextInput::make('warranty_months')
                    ->label('BH công (tháng)')
                    ->integer()
                    ->minValue(0),
                TextInput::make('warranty_km')
                    ->label('BH công (km)')
                    ->integer()
                    ->minValue(0),
            ]);
    }

    /**
     * Khoán cao hơn tiền công là làm chiếc nào lỗ chiếc đó, thường do gõ nhầm số 0. Chỉ nhắc, không chặn.
     */
    public static function warnIfPayoutTooHigh(Service $service): void
    {
        if ($service->technician_payout !== null && (float) $service->technician_payout > (float) $service->labor_cost) {
            Notification::make()
                ->title('Khoán thợ cao hơn tiền công')
                ->body('Khoán '.VietnameseMoney::format($service->technician_payout).' / lần, tiền công thu của khách '.VietnameseMoney::format($service->labor_cost).'. Kiểm tra lại xem có gõ nhầm không.')
                ->warning()
                ->persistent()
                ->send();
        }
    }

    private static function isMaintenanceCode(?Service $record): bool
    {
        return in_array($record?->code, Vehicle::maintenanceServiceCodes(), true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Tên dịch vụ')
                    ->searchable(query: AccentlessSearch::in(['code', 'name']))
                    ->sortable()
                    // Điện thoại: mã / thời gian chuẩn / khoán thợ bị ẩn nên ghi gọn dưới tên.
                    ->description(fn (Service $record): Htmlable => PhoneTable::summary([
                        $record->code,
                        $record->standard_time_minutes.' phút',
                        User::currentCanSeeCosts()
                            ? 'Khoán thợ '.($record->technician_payout !== null
                                ? VietnameseMoney::format($record->technician_payout)
                                : 'theo % ('.PayrollService::defaultRate().'%)')
                            : null,
                    ])),
                TextColumn::make('labor_cost')
                    ->label('Tiền công')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->sortable(),
                TextColumn::make('technician_payout')
                    ->label('Khoán thợ')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->placeholder(fn (): string => 'Theo % ('.PayrollService::defaultRate().'%)')
                    ->visible(fn (): bool => User::currentCanSeeCosts())
                    ->visibleFrom('md'),
                TextColumn::make('standard_time_minutes')
                    ->label('Thời gian chuẩn')
                    ->suffix(' phút')
                    ->visibleFrom('md')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
        ];
    }
}
