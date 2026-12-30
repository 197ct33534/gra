<?php

namespace App\Filament\Resources\PartCategories;

use App\Filament\Resources\PartCategories\Pages\CreatePartCategory;
use App\Filament\Resources\PartCategories\Pages\EditPartCategory;
use App\Filament\Resources\PartCategories\Pages\ListPartCategories;
use App\Filament\Support\AccentlessSearch;
use App\Filament\Support\PhoneTable;
use App\Models\PartCategory;
use App\Models\Vehicle;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class PartCategoryResource extends Resource
{
    protected static ?string $model = PartCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Nhóm phụ tùng';

    protected static ?string $modelLabel = 'nhóm phụ tùng';

    protected static ?string $pluralModelLabel = 'nhóm phụ tùng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Tên nhóm')
                ->required()
                ->maxLength(255)
                ->rule(fn (?PartCategory $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $same = PartCategory::findByName((string) $value, $record?->id);

                    if ($same !== null) {
                        $fail("Đã có nhóm \"{$same->name}\".");
                    }
                })
                ->dehydrateStateUsing(fn (?string $state): string => Str::squish((string) $state))
                // Vehicle tìm lần thay nhớt gần nhất theo đúng tên nhóm này.
                ->disabled(fn (?PartCategory $record): bool => self::isOilGroup($record))
                ->helperText(fn (?PartCategory $record): ?string => self::isOilGroup($record) ? 'Nhắc bảo dưỡng dựa vào tên nhóm này để biết xe đã thay nhớt, nên không đổi được.' : null),
            Select::make('parent_id')
                ->label('Nhóm cha')
                ->relationship('parent', 'name', fn (Builder $query, ?PartCategory $record): Builder => $query
                    ->when($record !== null, fn (Builder $query): Builder => $query->whereKeyNot($record->branchIds())))
                ->searchable()
                ->preload()
                ->native(false),
        ]);
    }

    private static function isOilGroup(?PartCategory $record): bool
    {
        return $record?->name === Vehicle::OIL_CATEGORY_NAME;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Tên')
                    ->searchable(query: AccentlessSearch::in(['name']))
                    ->sortable()
                    // Điện thoại: cột Nhóm cha bị ẩn nên ghi gọn dưới tên.
                    ->description(fn (PartCategory $record): Htmlable => PhoneTable::summary([
                        $record->parent?->name !== null ? 'Thuộc '.$record->parent->name : null,
                    ])),
                TextColumn::make('parent.name')->label('Nhóm cha')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('parts_count')->label('Số mã')->counts('parts'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartCategories::route('/'),
            'create' => CreatePartCategory::route('/create'),
            'edit' => EditPartCategory::route('/{record}/edit'),
        ];
    }
}
