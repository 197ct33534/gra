<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Enums\ActivityEvent;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\LocalDateRange;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WorkOrder;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use UnitEnum;

class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Nhật ký thao tác';

    protected static ?string $modelLabel = 'nhật ký';

    protected static ?string $pluralModelLabel = 'nhật ký thao tác';

    public static function canViewAny(): bool
    {
        return User::current()?->isAdmin() ?? false;
    }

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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Thời gian')
                    ->dateTime('H:i d/m/Y')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Người thực hiện')
                    ->visibleFrom('md')
                    ->placeholder(fn (ActivityLog $record): string => $record->actorName())
                    ->searchable(),
                TextColumn::make('event')
                    ->label('Thao tác')
                    ->badge(),
                TextColumn::make('description')
                    ->label('Chi tiết')
                    ->wrap()
                    // Điện thoại: thời gian, người thực hiện, chứng từ ghi gọn dưới chi tiết (CSS ẩn dòng này từ 768px).
                    ->description(fn (ActivityLog $record): Htmlable => PhoneTable::summary([
                        $record->created_at?->timezone((string) config('garage.timezone'))->format('H:i d/m/Y'),
                        $record->actorName(),
                        $record->subject_label,
                    ]))
                    ->searchable(),
                TextColumn::make('subject_label')
                    ->label('Chứng từ')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    // Lệnh đã xóa thì không còn trang để mở.
                    ->url(fn (ActivityLog $record): ?string => $record->subject instanceof WorkOrder
                        ? WorkOrderResource::getUrl('view', ['record' => $record->subject])
                        : null)
                    // Chủ gara nhớ biển số, không nhớ mã: tìm được theo mã chứng từ, biển số, tên và số điện thoại khách.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $query): Builder => $query
                            ->where('subject_label', 'like', '%'.$search.'%')
                            ->orWhereHasMorph('subject', [WorkOrder::class], fn (Builder $query): Builder => LicensePlateHelper::applyOrderSearch($query, $search))
                            ->orWhereHasMorph('subject', [Invoice::class], fn (Builder $query): Builder => $query->matchingSearch($search)))),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Thao tác')
                    ->options(ActivityEvent::class)
                    ->multiple(),
                SelectFilter::make('user_id')
                    ->label('Người thực hiện')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload(),
                Filter::make('created_at')
                    ->label('Khoảng ngày')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày'),
                        DatePicker::make('until')->label('Đến ngày'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => LocalDateRange::apply($query, 'created_at', $data))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'Từ '.Carbon::parse($data['from'])->format('d/m/Y') : null,
                        filled($data['until'] ?? null) ? 'Đến '.Carbon::parse($data['until'])->format('d/m/Y') : null,
                    ]))),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'subject']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
        ];
    }
}
