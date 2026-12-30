<?php

namespace App\Filament\Resources\Parts;

use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Parts\Pages\CreatePart;
use App\Filament\Resources\Parts\Pages\EditPart;
use App\Filament\Resources\Parts\Pages\ListParts;
use App\Filament\Resources\Parts\RelationManagers\CostHistoryRelationManager;
use App\Filament\Support\AccentlessSearch;
use App\Filament\Support\PhoneTable;
use App\Models\Branch;
use App\Models\Part;
use App\Models\User;
use App\Support\VietnameseMoney;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PartResource extends Resource
{
    protected static ?string $model = Part::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Phụ tùng';

    protected static ?string $modelLabel = 'phụ tùng';

    protected static ?string $pluralModelLabel = 'phụ tùng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('branch_id')
                    ->label('Chi nhánh')
                    ->options(fn () => Branch::query()->active()->orderBy('name')->pluck('name', 'id'))
                    ->default(fn (): ?int => Part::defaultBranchIdForCurrentUser())
                    ->required()
                    ->visible(fn (string $operation): bool => $operation === 'create' && User::current()?->isAdmin()),
                TextInput::make('sku')
                    ->label('SKU')
                    ->required()
                    ->maxLength(255)
                    // "cast-5w30 " và "CAST-5W30" là một mã; unique của database phân biệt chữ hoa nên phải tự so.
                    ->rule(fn (Get $get, ?Part $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        $branchId = $record ? $record->branch_id : ($get('branch_id') ?? Part::defaultBranchIdForCurrentUser());
                        $same = Part::findBySku((string) $value, $branchId === null ? null : (int) $branchId, $record?->id);

                        if ($same !== null) {
                            $fail("SKU này đã có: {$same->sku} — {$same->name}.");
                        }
                    })
                    ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),
                TextInput::make('oem_code')
                    ->label('Mã OEM')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                TextInput::make('name')
                    ->label('Tên phụ tùng')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Select::make('category_id')
                    ->label('Nhóm phụ tùng')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->native(false),
                TextInput::make('unit')
                    ->label('Đơn vị tính')
                    ->required()
                    ->maxLength(50),
                MoneyInput::make('cost_price')
                    ->label('Giá vốn')
                    ->required()
                    ->helperText('Chỉ chủ gara xem lại được giá vốn sau khi lưu.')
                    // Cố vấn nhập giá mua khi tạo mã mới, nhưng không xem lại giá vốn hàng cũ.
                    ->visible(fn (mixed $livewire): bool => User::currentCanSeeCosts() || $livewire instanceof CreateRecord),
                MoneyInput::make('selling_price')
                    ->label('Giá bán')
                    // Tạo mã mới thì cố vấn phải ghi được giá; sửa giá có sẵn là việc của chủ gara, nếu không mức giảm tối đa trên lệnh hết tác dụng.
                    ->disabled(fn (mixed $livewire): bool => $livewire instanceof EditRecord && ! self::canEditSellingPrice())
                    ->helperText(fn (mixed $livewire): ?string => $livewire instanceof EditRecord && ! self::canEditSellingPrice() ? 'Chỉ chủ gara sửa giá bán.' : null)
                    ->required(),
                TextInput::make('stock_quantity')
                    ->label('Tồn kho')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->default(0)
                    ->helperText(fn (mixed $livewire, ?Part $record): ?string => $livewire instanceof EditRecord
                        ? ($record?->reserved_quantity > 0 ? "Đang giữ cho xe {$record->reserved_quantity}, có thể bán {$record->availableQuantity()}. " : '').'Sửa số này sẽ ghi một dòng "Điều chỉnh kiểm kê" vào thẻ kho và nhật ký.'
                        : null)
                    ->visible(fn (): bool => User::currentCanSeeCosts()),
                TextInput::make('adjustment_reason')
                    ->label('Lý do điều chỉnh tồn')
                    ->placeholder('VD: Kiểm kê cuối tháng thiếu 2 cái')
                    ->maxLength(255)
                    ->dehydrated(false)
                    ->visible(fn (mixed $livewire): bool => User::currentCanSeeCosts() && $livewire instanceof EditRecord),
                TextInput::make('min_stock_alert')
                    ->label('Ngưỡng cảnh báo tồn')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->default(5),
                TextInput::make('shelf_location')
                    ->label('Vị trí kệ kho')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                TextInput::make('warranty_months')
                    ->label('BH (tháng)')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(999)
                    ->helperText('Để trống = dùng mặc định gara.'),
                TextInput::make('warranty_km')
                    ->label('BH (km)')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(9999999),
            ]);
    }

    public static function canEditSellingPrice(): bool
    {
        return User::current()?->isAdmin() !== false || config('garage.policies.advisor_edits_selling_price');
    }

    /**
     * Bán dưới giá vốn có thể là cố ý (xả hàng) nên chỉ nhắc, không chặn.
     */
    public static function warnIfBelowCost(Part $part): void
    {
        $loss = (float) $part->cost_price - (float) $part->selling_price;

        if ($loss > 0) {
            Notification::make()
                ->title('Giá bán thấp hơn giá vốn')
                ->body('Giá bán '.VietnameseMoney::format($part->selling_price).', giá vốn '.VietnameseMoney::format($part->cost_price).': bán mỗi '.mb_strtolower($part->unit).' lỗ '.VietnameseMoney::format($loss).'. Kiểm tra lại xem có gõ thiếu số 0 không.')
                ->warning()
                ->persistent()
                ->send();
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')
                    ->label('SKU')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('name')->wrap()
                    ->label('Tên phụ tùng')
                    // Thợ kho đọc mã in trên hộp (OEM) hoặc vị trí kệ, không chỉ SKU và tên.
                    ->searchable(query: AccentlessSearch::in(['sku', 'name', 'oem_code', 'shelf_location']))
                    ->sortable()
                    // Điện thoại: SKU / nhóm / giá bán / đang giữ bị ẩn nên ghi gọn dưới tên.
                    ->description(fn (Part $record): Htmlable => PhoneTable::summary([
                        $record->sku,
                        $record->category?->name,
                        VietnameseMoney::format($record->selling_price),
                        $record->reserved_quantity > 0 ? 'Đang giữ '.$record->reserved_quantity : null,
                    ])),
                TextColumn::make('branch.name')
                    ->label('Chi nhánh')
                    ->visible(fn (): bool => Branch::query()->active()->count() > 1),
                TextColumn::make('category.name')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('Nhóm phụ tùng')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('selling_price')
                    ->label('Giá bán')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('stock_quantity')
                    ->label('Tồn kho')
                    ->badge()
                    ->color(fn (Part $record): string => $record->isLowStock() ? 'danger' : 'success')
                    ->description(fn (Part $record): ?string => $record->reserved_quantity > 0 ? 'Có thể bán '.$record->availableQuantity() : null)
                    ->sortable(),
                TextColumn::make('reserved_quantity')
                    ->toggleable()
                    ->label('Đang giữ cho xe')
                    ->badge()
                    ->color(fn (Part $record): string => $record->reserved_quantity > $record->stock_quantity ? 'danger' : 'gray')
                    ->tooltip('Đã duyệt báo giá, chờ bàn giao xe mới trừ tồn')
                    ->visibleFrom('md')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Nhóm phụ tùng')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
                Filter::make('low_stock')
                    ->label('Sắp hết hàng')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->lowStock()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getRelations(): array
    {
        return [
            CostHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParts::route('/'),
            'create' => CreatePart::route('/create'),
            'edit' => EditPart::route('/{record}/edit'),
        ];
    }
}
