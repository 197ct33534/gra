<?php

namespace App\Filament\Resources\CustomerMessages;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Filament\Pages\CustomerCare;
use App\Filament\Resources\CustomerMessages\Pages\ListCustomerMessages;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\CustomerMessage;
use App\Services\MessagingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Component;
use UnitEnum;

class CustomerMessageResource extends Resource
{
    protected static ?string $model = CustomerMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Tin nhắn khách';

    protected static ?string $modelLabel = 'tin nhắn';

    protected static ?string $pluralModelLabel = 'tin nhắn khách';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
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
                TextColumn::make('created_at')->label('Tạo')->dateTime('d/m/Y H:i')->visibleFrom('md')->sortable(),
                TextColumn::make('customer.name')
                    ->label('Khách')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => LicensePlateHelper::applyOrderSearch($query, $search)
                        ->orWhere('phone', 'like', "%{$search}%")))
                    // Điện thoại: các cột SĐT / loại / kênh / giờ tạo / lỗi bị ẩn nên ghi gọn dưới tên khách.
                    ->description(fn (CustomerMessage $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('phone')->label('SĐT')->visibleFrom('md'),
                TextColumn::make('vehicle.license_plate')->label('Biển số')->placeholder('—')->visibleFrom('md')->extraCellAttributes(['style' => 'min-width: 120px']),
                TextColumn::make('type')->label('Loại')->badge()->visibleFrom('md'),
                TextColumn::make('body')->label('Nội dung')->limit(80)->tooltip(fn (CustomerMessage $record): string => (string) $record->body)->wrap()->visibleFrom('md'),
                TextColumn::make('channel')->label('Kênh')->visibleFrom('md')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('attempts')->label('Số lần gửi')->visibleFrom('md')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error')->label('Lỗi / lý do')->state(fn (CustomerMessage $record): ?string => CustomerCare::displayError($record->error))->limit(40)->tooltip(fn (CustomerMessage $record): ?string => CustomerCare::displayError($record->error))->wrap()->placeholder('—')->visibleFrom('md')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(CustomerMessageStatus::class),
                SelectFilter::make('type')->label('Loại tin')->options(CustomerMessageType::class),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label('Gửi lại')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (CustomerMessage $record, Component $livewire): bool => in_array($record->status, [
                        CustomerMessageStatus::Failed,
                        CustomerMessageStatus::Pending,
                    ], true) || OpenModal::isFilling($livewire, 'retry'))
                    ->requiresConfirmation()
                    ->modalHeading('Gửi tin này cho khách?')
                    ->modalDescription(fn (CustomerMessage $record): string => ($record->customer?->name ?? '').' ('.MessagingService::currentPhone($record).'): '.$record->body)
                    ->modalSubmitActionLabel('Gửi')
                    ->action(function (CustomerMessage $record): void {
                        CustomerCare::sendNow($record);
                        $record->refresh();
                    }),
            ])
            // Số điện thoại gõ có dấu cách là một cụm, không tách ra tìm từng khúc.
            ->splitSearchTerms(false)
            ->defaultSort('id', 'desc');
    }

    /**
     * Dòng phụ dưới tên khách, chỉ hiện trên điện thoại: SĐT · biển số · loại tin · giờ tạo · nội dung · lỗi (rút gọn, chữ đỏ).
     */
    public static function phoneSummary(CustomerMessage $record): Htmlable
    {
        return PhoneTable::summary([
            $record->phone,
            $record->vehicle?->license_plate,
            $record->type?->getLabel(),
            $record->created_at?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
            Str::limit((string) $record->body, 80),
            filled($record->error)
                ? new HtmlString('<span style="color:var(--gv-danger)">'.e(Str::limit((string) CustomerCare::displayError($record->error), 40)).'</span>')
                : null,
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'vehicle']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerMessages::route('/'),
        ];
    }
}
