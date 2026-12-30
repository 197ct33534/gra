<?php

namespace App\Filament\Resources\WarrantyCards;

use App\Enums\WarrantyCardStatus;
use App\Filament\Resources\WarrantyCards\Pages\ListWarrantyCards;
use App\Filament\Resources\WarrantyCards\Pages\ViewWarrantyCard;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\OdoCheck;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WarrantyCard;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Component;
use UnitEnum;

class WarrantyCardResource extends Resource
{
    protected static ?string $model = WarrantyCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Thẻ bảo hành';

    protected static ?string $modelLabel = 'thẻ bảo hành';

    protected static ?string $pluralModelLabel = 'thẻ bảo hành';

    protected static ?string $recordTitleAttribute = 'code';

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

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('code')->label('Mã thẻ'),
            TextEntry::make('status')->label('Trạng thái')->badge()->state(fn (WarrantyCard $record): WarrantyCardStatus => $record->currentStatus()),
            TextEntry::make('item_name')->label('Hạng mục'),
            TextEntry::make('vehicle.license_plate')->label('Biển số'),
            TextEntry::make('customer.name')->label('Khách'),
            TextEntry::make('starts_at')->label('Bắt đầu')->date('d/m/Y'),
            TextEntry::make('ends_at')->label('Hết hạn ngày')->date('d/m/Y')->placeholder('—'),
            TextEntry::make('start_odo')->label('ODO đầu')->formatStateUsing(fn (int $state): string => self::km($state))->placeholder('—'),
            TextEntry::make('end_odo')->label('ODO hết hạn')->formatStateUsing(fn (int $state): string => self::km($state))->placeholder('—'),
            TextEntry::make('workOrder.code')->label('RO gốc'),
            TextEntry::make('redo')->label('Lệnh làm lại')
                ->state(fn (WarrantyCard $record): array => $record->claims()->with('workOrder')->oldest('id')->get()
                    ->map(fn (WarrantyClaim $claim): string => $claim->workOrder?->code.' — '.$claim->symptom)->all())
                ->listWithLineBreaks()
                ->url(fn (WarrantyCard $record): ?string => ($id = $record->claims()->latest('id')->value('work_order_id')) === null
                    ? null
                    : WorkOrderResource::getUrl('view', ['record' => $id]))
                ->hidden(fn (WarrantyCard $record): bool => $record->claims()->doesntExist()),
            TextEntry::make('terms')->label('Điều khoản')->columnSpanFull()
                // Giống phiếu in: thẻ không có điều khoản riêng thì ghi theo hạn ngày/km của chính thẻ.
                ->state(fn (WarrantyCard $record): string => $record->printedTerms()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Mã')->visibleFrom('md')->searchable()->sortable(),
                TextColumn::make('vehicle.license_plate')
                    ->label('Biển số')
                    // Khách mất phiếu: tra theo biển số gõ kiểu gì cũng được ("51g82345", "51G-823.45"),
                    // SĐT hoặc tên chủ xe / chủ thẻ — cùng cách tìm với Lịch hẹn và Lệnh sửa chữa.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->whereHas('vehicle', fn (Builder $vehicle): Builder => LicensePlateHelper::applyVehicleSearch($vehicle, $search))
                            ->orWhereHas('customer', fn (Builder $customer): Builder => LicensePlateHelper::applyCustomerSearch($customer, $search))
                            // Khách mất phiếu nhưng còn hóa đơn, báo giá: trên đó chỉ có mã lệnh.
                            ->orWhereHas('workOrder', fn (Builder $order): Builder => $order->where('code', 'like', '%'.trim($search).'%')),
                    ))
                    // Điện thoại: các cột mã / hạng mục / hết hạn / km hết bị ẩn nên ghi gọn dưới biển số.
                    ->description(fn (WarrantyCard $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('item_name')->label('Hạng mục')->limit(40)->visibleFrom('md')->searchable(),
                TextColumn::make('ends_at')->label('Hết hạn')->date('d/m/Y')->placeholder('—')->visibleFrom('md')->sortable(),
                TextColumn::make('end_odo')->label('Km hết')->formatStateUsing(fn (int $state): string => number_format($state, 0, ',', '.'))->placeholder('—')->visibleFrom('md'),
                TextColumn::make('status')->label('Trạng thái')->badge()->state(fn (WarrantyCard $record): WarrantyCardStatus => $record->currentStatus()),
            ])
            // Cả chuỗi là một từ khóa: "+84 901 234 567" hay "51k 123.45" không bị tách thành nhiều mảnh.
            ->splitSearchTerms(false)
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(WarrantyCardStatus::class)
                    ->query(function (Builder $query, array $data): void {
                        $status = WarrantyCardStatus::tryFrom((string) ($data['value'] ?? ''));

                        if ($status !== null) {
                            $query->withCurrentStatus($status);
                        }
                    }),
            ])
            // Máy tính: nút rời; điện thoại: gom vào nút ⋮ (App\Filament\Support\PhoneTable).
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make(),
                self::printCardAction(),
                self::openClaimAction(),
            ]))
            ->defaultSort('id', 'desc');
    }

    public static function printCardAction(): Action
    {
        return Action::make('printCard')
            ->label('In phiếu')
            ->icon(Heroicon::OutlinedPrinter)
            ->url(fn (WarrantyCard $record): string => route('warranty-cards.pdf', $record))
            ->openUrlInNewTab();
    }

    public static function openClaimAction(): Action
    {
        return Action::make('openClaim')
            ->label('Tiếp nhận bảo hành')
            ->icon(Heroicon::OutlinedWrenchScrewdriver)
            ->color('warning')
            // Thẻ vừa được người khác dùng khi hộp đang mở: giữ nút để lần gửi này báo được lý do.
            ->visible(fn (WarrantyCard $record, Component $livewire, Action $action): bool => $record->currentStatus() === WarrantyCardStatus::Active
                || OpenModal::isFilling($livewire, $action->getName()))
            ->schema([
                Textarea::make('symptom')->label('Triệu chứng / lý do BH')->required()->rows(3),
                TextInput::make('reception_odo')
                    ->label('ODO hiện tại')
                    ->helperText(fn (WarrantyCard $record): string => 'Xem trên đồng hồ xe. Lần ghi trước: '.self::km($record->vehicle?->current_odo).'.')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(9999999)
                    ->suffix('km'),
                OdoCheck::confirm(fn (WarrantyCard $record): ?Vehicle => $record->vehicle),
            ])
            ->action(function (WarrantyCard $record, array $data, Component $livewire): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                try {
                    $order = app(WarrantyService::class)->openClaim($record, $user->id, (string) $data['symptom'], (int) $data['reception_odo']);
                } catch (DomainException $e) {
                    $record->refresh();
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Đã tạo lệnh bảo hành '.$order->code)
                    ->success()
                    ->send();
                $livewire->redirect(WorkOrderResource::getUrl('edit', ['record' => $order]));
            });
    }

    private static function km(?int $value): string
    {
        return number_format((int) $value, 0, ',', '.').' km';
    }

    /**
     * Dòng phụ dưới biển số, chỉ hiện trên điện thoại: mã phiếu · hạng mục · hết hạn · km hết.
     */
    public static function phoneSummary(WarrantyCard $record): Htmlable
    {
        return PhoneTable::summary([
            $record->code,
            filled($record->item_name) ? Str::limit((string) $record->item_name, 40) : null,
            $record->ends_at !== null ? 'Hết hạn '.$record->ends_at->format('d/m/Y') : null,
            $record->end_odo !== null ? 'Đến '.number_format($record->end_odo, 0, ',', '.').' km' : null,
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['vehicle', 'customer', 'workOrder']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarrantyCards::route('/'),
            'view' => ViewWarrantyCard::route('/{record}'),
        ];
    }
}
