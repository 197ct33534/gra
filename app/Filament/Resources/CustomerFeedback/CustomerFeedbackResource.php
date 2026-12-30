<?php

namespace App\Filament\Resources\CustomerFeedback;

use App\Filament\Resources\CustomerFeedback\Pages\ListCustomerFeedback;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\User;
use App\Models\WorkOrder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CustomerFeedbackResource extends Resource
{
    protected static ?string $model = WorkOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Đánh giá KH';

    protected static ?string $modelLabel = 'đánh giá';

    protected static ?string $pluralModelLabel = 'đánh giá';

    protected static ?string $slug = 'customer-feedback';

    /**
     * Cùng quyền với Báo cáo NPS: thợ không xem lời khách chê, trừ khi gara cho phép.
     */
    public static function canViewAny(): bool
    {
        return parent::canViewAny() && (! User::current()?->isTechnician() || config('garage.policies.technician_sees_feedback'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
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
                TextColumn::make('code')->label('Mã lệnh')->visibleFrom('md')->extraCellAttributes(['style' => 'min-width: 160px'])
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => LicensePlateHelper::applyOrderSearch($query, $search)
                        ->orWhere('code', 'like', "%{$search}%"))),
                TextColumn::make('vehicle.license_plate')
                    ->label('Biển số')
                    ->extraCellAttributes(['style' => 'min-width: 120px'])
                    // Điện thoại: các cột mã lệnh / khách / nhận xét / lúc bị ẩn nên ghi gọn dưới biển số.
                    ->description(fn (WorkOrder $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('customer.name')->label('Khách')->visibleFrom('md'),
                TextColumn::make('feedback_score')
                    ->label('Điểm')
                    ->formatStateUsing(fn (?int $state): string => $state ? str_repeat('★', $state).str_repeat('☆', 5 - $state) : '—')
                    ->sortable(),
                TextColumn::make('feedback_comment')->label('Nhận xét')->placeholder('—')->wrap()->visibleFrom('md'),
                TextColumn::make('feedback_at')->label('Ngày đánh giá')->dateTime('d/m/Y H:i')->visibleFrom('md')->sortable(),
            ])
            // Khách chê thì mở lệnh ra xem lần đó đã làm gì.
            ->recordUrl(fn (WorkOrder $record): string => WorkOrderResource::getUrl('view', ['record' => $record]))
            ->splitSearchTerms(false)
            ->defaultSort('feedback_at', 'desc');
    }

    /**
     * Dòng phụ dưới biển số, chỉ hiện trên điện thoại: mã lệnh · khách · lúc đánh giá · nhận xét.
     */
    public static function phoneSummary(WorkOrder $record): Htmlable
    {
        return PhoneTable::summary([
            $record->code,
            $record->customer?->name,
            $record->feedback_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
            filled($record->feedback_comment) ? '“'.$record->feedback_comment.'”' : null,
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereNotNull('feedback_at')
            ->with(['customer', 'vehicle']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerFeedback::route('/'),
        ];
    }
}
