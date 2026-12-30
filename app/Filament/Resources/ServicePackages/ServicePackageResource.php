<?php

namespace App\Filament\Resources\ServicePackages;

use App\Enums\WorkOrderItemType;
use App\Filament\Resources\ServicePackages\Pages\CreateServicePackage;
use App\Filament\Resources\ServicePackages\Pages\EditServicePackage;
use App\Filament\Resources\ServicePackages\Pages\ListServicePackages;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\AccentlessSearch;
use App\Filament\Support\PhoneTable;
use App\Models\Part;
use App\Models\ServicePackage;
use App\Models\User;
use App\Support\VietnameseMoney;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class ServicePackageResource extends Resource
{
    protected static ?string $model = ServicePackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Gói dịch vụ';

    protected static ?string $modelLabel = 'gói dịch vụ';

    protected static ?string $pluralModelLabel = 'gói dịch vụ';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Mã gói')
                ->required()
                ->maxLength(50)
                ->unique(ignoreRecord: true)
                // Viết hoa ngay khi rời ô: kiểm tra trùng trên chữ thường rồi mới viết hoa lúc lưu thì trùng mã thành lỗi trang.
                ->live(onBlur: true)
                ->afterStateUpdated(fn (?string $state, Set $set): mixed => $set('code', filled($state) ? mb_strtoupper(trim($state)) : $state))
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? mb_strtoupper(trim($state)) : $state),
            TextInput::make('name')
                ->label('Tên gói')
                ->placeholder('VD: Bảo dưỡng 10.000 km Vios')
                ->required()
                ->maxLength(255),
            TextInput::make('vehicle_hint')
                ->label('Dòng xe phù hợp')
                ->placeholder('VD: Toyota Vios, Yaris')
                ->maxLength(255),
            TextInput::make('sort_order')
                ->label('Thứ tự hiển thị')
                ->integer()
                ->minValue(0)
                ->default(0)
                ->dehydrateStateUsing(fn (mixed $state): int => (int) $state),
            Toggle::make('is_active')
                ->label('Đang dùng')
                ->default(true)
                ->inline(false),
            Repeater::make('items')
                ->label('Hạng mục trong gói')
                ->relationship()
                ->schema([
                    Select::make('item_type')
                        ->label('Loại')
                        ->options([
                            WorkOrderItemType::Service->value => 'Dịch vụ',
                            WorkOrderItemType::Part->value => 'Phụ tùng',
                        ])
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (Set $set): mixed => $set('item_id', null)),
                    Select::make('item_id')
                        ->label('Hạng mục')
                        ->options(fn (Get $get): array => self::itemOptions($get('item_type')))
                        ->searchable()
                        ->required()
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $same = collect($get('../../items'))->filter(fn (array $row): bool => (string) ($row['item_id'] ?? '') === (string) $value
                                && WorkOrderResource::itemTypeValue($row['item_type'] ?? null) === WorkOrderResource::itemTypeValue($get('item_type')));

                            if ($same->count() > 1) {
                                $fail('Hạng mục này đã có trong gói. Tăng số lượng thay vì thêm dòng nữa.');
                            }
                        })
                        ->native(false),
                    TextInput::make('quantity')
                        ->label('Số lượng')
                        ->numeric()
                        ->minValue(0.01)
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            // Kho chỉ xuất số nguyên: để lọt ở đây thì tới lúc duyệt báo giá mới bị chặn.
                            if (WorkOrderResource::itemTypeValue($get('item_type')) === WorkOrderItemType::Part->value && fmod((float) $value, 1.0) !== 0.0) {
                                $fail('Số lượng phụ tùng phải là số nguyên.');
                            }
                        })
                        ->default(1)
                        ->required(),
                ])
                ->columns(3)
                ->columnSpanFull()
                ->minItems(1)
                ->addActionLabel('Thêm hạng mục'),
        ]);
    }

    /**
     * Phụ tùng ghi kèm SKU để tìm được bằng mã; không ghi tồn vì gói dùng lâu dài.
     *
     * @return array<int|string, string>
     */
    private static function itemOptions(mixed $itemType): array
    {
        if (WorkOrderResource::itemTypeValue($itemType) !== WorkOrderItemType::Part->value) {
            return WorkOrderResource::itemOptions($itemType);
        }

        return Part::query()->orderBy('name')->get(['id', 'name', 'sku'])->mapWithKeys(fn (Part $part): array => [$part->id => "{$part->name} — {$part->sku}"])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Mã gói')
                    ->badge()
                    ->color('gray')
                    ->visibleFrom('md'),
                TextColumn::make('name')
                    ->label('Tên gói')
                    // Dòng xe phù hợp (mọi màn hình) + trên điện thoại: mã gói / số hạng mục / ngưng dùng.
                    ->description(fn (ServicePackage $record): Htmlable => new HtmlString(
                        e($record->vehicle_hint).PhoneTable::summary([
                            $record->code,
                            $record->items_count.' hạng mục',
                            $record->is_active ? null : 'Ngưng dùng',
                        ])->toHtml(),
                    ))
                    ->searchable(query: AccentlessSearch::in(['code', 'name', 'vehicle_hint'])),
                TextColumn::make('items_count')
                    ->label('Số hạng mục')
                    ->visibleFrom('md')
                    ->counts('items'),
                TextColumn::make('catalog_total')
                    ->label('Giá theo bảng giá')
                    ->state(fn (ServicePackage $record): string => VietnameseMoney::format($record->catalogTotal())),
                ToggleColumn::make('is_active')
                    ->label('Đang dùng')
                    ->visibleFrom('md')
                    ->disabled(fn (): bool => ! (User::current()?->isAdmin() ?? false)),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('sort_order');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('items');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServicePackages::route('/'),
            'create' => CreateServicePackage::route('/create'),
            'edit' => EditServicePackage::route('/{record}/edit'),
        ];
    }
}
