<?php

namespace App\Filament\Resources\Branches;

use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Support\PhoneTable;
use App\Models\Branch;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Chi nhánh';

    protected static ?string $modelLabel = 'chi nhánh';

    protected static ?string $pluralModelLabel = 'chi nhánh';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Mã')
                ->required()
                ->maxLength(20)
                ->dehydrateStateUsing(fn (?string $state): string => Branch::cleanCode($state))
                ->rule(fn (?Branch $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (Branch::query()->whereRaw('upper(code) = ?', [Branch::cleanCode((string) $value)])->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Mã đã tồn tại trong hệ thống.');
                    }
                }),
            TextInput::make('name')
                ->label('Tên chi nhánh')
                ->required()
                ->maxLength(255),
            TextInput::make('address')
                ->label('Địa chỉ')
                ->maxLength(255),
            TextInput::make('hotline')
                ->label('Hotline')
                ->tel()
                ->maxLength(20),
            Toggle::make('is_active')
                ->label('Đang hoạt động')
                ->default(true)
                ->disabled(fn (?Branch $record): bool => (bool) $record?->is_default)
                ->inline(false),
            Toggle::make('is_default')
                ->label('Chi nhánh mặc định')
                ->disabled(fn (?Branch $record): bool => (bool) $record?->is_default)
                ->helperText(fn (?Branch $record): string => $record?->is_default
                    ? 'Luôn phải có một chi nhánh mặc định. Muốn đổi thì bật công tắc này ở chi nhánh khác.'
                    : 'Dùng khi nhân viên chưa gán chi nhánh.')
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if ($value && ! $get('is_active')) {
                        $fail('Chi nhánh mặc định phải đang hoạt động.');
                    }
                })
                ->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Mã')->badge()->searchable(),
                TextColumn::make('name')->label('Tên')->searchable()
                    // Điện thoại: hotline, trạng thái, số nhân viên ghi gọn dưới tên (CSS ẩn dòng này từ 768px).
                    ->description(fn (Branch $record): Htmlable => PhoneTable::summary([
                        $record->hotline,
                        $record->is_active ? null : 'Ngừng hoạt động',
                        $record->is_default ? 'Mặc định' : null,
                        isset($record->users_count) ? $record->users_count.' NV' : null,
                    ])),
                TextColumn::make('hotline')->label('Hotline')->placeholder('—')->visibleFrom('md'),
                IconColumn::make('is_active')->label('Hoạt động')->boolean()->visibleFrom('md'),
                IconColumn::make('is_default')->label('Mặc định')->boolean()->visibleFrom('md'),
                TextColumn::make('users_count')->label('NV')->counts('users')->visibleFrom('md'),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
