<?php

namespace App\Filament\Resources\Appointments;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Appointments\Pages\EditAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\OdoCheck;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AppointmentService;
use App\Services\QuickReceptionService;
use BackedEnum;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Component;
use UnitEnum;

class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Lịch hẹn';

    protected static ?string $modelLabel = 'lịch hẹn';

    protected static ?string $pluralModelLabel = 'lịch hẹn';

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        $bays = collect(config('garage.lift_bays', []))
            ->mapWithKeys(fn (string $bay): array => [$bay => $bay])
            ->all();

        return $schema->components([
            Select::make('customer_id')
                ->label('Khách hàng')
                ->relationship('customer', 'name')
                ->getOptionLabelFromRecordUsing(fn (Customer $record): string => "{$record->name} — {$record->phone}")
                ->getSearchResultsUsing(fn (string $search): array => LicensePlateHelper::applyCustomerSearch(Customer::query(), $search)
                    ->orderBy('name')->limit(50)->get()
                    ->mapWithKeys(fn (Customer $customer): array => [$customer->id => "{$customer->name} — {$customer->phone}"])->all())
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    // Xe đang chọn không phải của khách này thì chọn lại xe.
                    if (filled($get('vehicle_id')) && Vehicle::query()->whereKey($get('vehicle_id'))->where('customer_id', $state)->doesntExist()) {
                        $set('vehicle_id', null);
                    }
                })
                ->native(false),
            Select::make('vehicle_id')
                ->label('Xe')
                ->relationship('vehicle', 'license_plate', fn (Builder $query, Get $get): Builder => $query->with('customer')
                    ->when(filled($get('customer_id')), fn (Builder $query): Builder => $query->where('customer_id', $get('customer_id'))))
                ->getOptionLabelFromRecordUsing(fn (Vehicle $record): string => WorkOrderResource::vehicleLabel($record))
                ->getSearchResultsUsing(fn (string $search): array => LicensePlateHelper::applyVehicleSearch(Vehicle::query()->with('customer'), $search)
                    ->orderBy('license_plate')->limit(50)->get()
                    ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => WorkOrderResource::vehicleLabel($vehicle)])->all())
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function (mixed $state, Set $set): void {
                    if (filled($state)) {
                        $set('customer_id', Vehicle::query()->whereKey($state)->value('customer_id'));
                    }
                })
                ->helperText('Chọn xe thì khách tự điền theo chủ xe.')
                ->native(false),
            TextInput::make('walk_in_name')
                ->label('Tên khách (chưa có hồ sơ)')
                ->required(fn (Get $get): bool => self::isGuest($get))
                ->maxLength(255),
            TextInput::make('walk_in_phone')
                ->label('SĐT (chưa có hồ sơ)')
                ->tel()
                ->maxLength(20)
                ->required(fn (Get $get): bool => self::isGuest($get))
                ->mutateStateForValidationUsing(fn (?string $state): ?string => filled($state) ? QuickReceptionService::cleanPhone($state) : null)
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? QuickReceptionService::cleanPhone($state) : null)
                ->regex('/^0(3|5|7|8|9)\d{8}$/')
                ->validationMessages(['regex' => 'Số điện thoại phải là số di động Việt Nam, ví dụ 0901234567.']),
            TextInput::make('walk_in_plate')
                ->label('Biển số (chưa có hồ sơ)')
                ->maxLength(20),
            DateTimePicker::make('scheduled_start')
                ->label('Giờ hẹn')
                ->required()
                ->seconds(false)
                ->native(false)
                ->rule(fn (?Appointment $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    // Ô chọn giờ đưa vào đây giờ Việt Nam. Sửa lịch cũ mà không đổi giờ thì cho qua.
                    $start = Carbon::parse((string) $value, (string) config('garage.timezone'));

                    if ($start->lt(now()->startOfMinute()) && ! $record?->scheduled_start?->equalTo($start)) {
                        $fail('Giờ hẹn phải ở tương lai.');
                    }
                })
                ->default(now()->addHour()->startOfHour()),
            DateTimePicker::make('scheduled_end')
                ->label('Dự kiến xong')
                ->seconds(false)
                ->native(false)
                ->helperText('Để trống = +'.((int) config('garage.appointments.default_duration_minutes', 60)).' phút'),
            Select::make('lift_bay')
                ->label('Cầu nâng')
                ->options($bays)
                ->native(false),
            Select::make('service_advisor_id')
                ->label('Cố vấn')
                ->options(fn (?Appointment $record): array => User::query()
                    ->where(fn (Builder $query) => $query->active()->whereIn('role', ['admin', 'service_advisor']))
                    // Cố vấn đã đổi vai trò vẫn phải còn trong danh sách, nếu không lịch cũ không lưu được.
                    ->when($record?->service_advisor_id, fn (Builder $query, int $id) => $query->orWhere('id', $id))
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->native(false)
                ->default(fn (): ?int => User::current()?->id),
            Textarea::make('customer_request')
                ->label('Yêu cầu khách')
                ->rows(3)
                ->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('code')->label('Mã lịch'),
            TextEntry::make('status')->label('Trạng thái')->badge(),
            TextEntry::make('scheduled_start')->label('Giờ hẹn')->dateTime('d/m/Y H:i'),
            TextEntry::make('scheduled_end')->label('Dự kiến xong')->dateTime('d/m/Y H:i')->placeholder('—'),
            TextEntry::make('lift_bay')->label('Cầu')->placeholder('—'),
            TextEntry::make('customer.name')->label('Khách')->placeholder(fn (Appointment $r): string => $r->walk_in_name ?? '—'),
            TextEntry::make('phone')->label('SĐT')->state(fn (Appointment $r): string => $r->displayPhone() ?? '—'),
            TextEntry::make('plate')->label('Biển số')->state(fn (Appointment $r): string => $r->displayPlate() ?? '—'),
            TextEntry::make('workOrder.code')
                ->label('Lệnh RO')
                ->placeholder('Chưa tiếp nhận')
                ->color(fn (Appointment $record): ?string => $record->workOrder ? 'primary' : null)
                ->url(function (Appointment $record): ?string {
                    $order = $record->workOrder;

                    return $order && WorkOrderResource::canView($order)
                        ? WorkOrderResource::getUrl('view', ['record' => $order])
                        : null;
                }),
            TextEntry::make('advisor.name')->label('Cố vấn')->placeholder('Chưa phân công'),
            TextEntry::make('reminder_sent_at')->label('Đã xếp tin nhắc lúc')->dateTime('d/m/Y H:i')->placeholder('Chưa nhắc'),
            TextEntry::make('canceled_reason')
                ->label('Lý do hủy')
                ->placeholder('Không ghi lý do')
                ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Canceled),
            TextEntry::make('customer_request')->label('Yêu cầu')->placeholder('—')->columnSpanFull(),
        ]);
    }

    /**
     * Chưa chọn khách hay xe có hồ sơ thì phải có tên và số điện thoại để gọi.
     */
    private static function isGuest(Get $get): bool
    {
        return blank($get('customer_id')) && blank($get('vehicle_id'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->description(fn (Appointment $record) => str_starts_with((string) $record->customer_request, 'Website · ') ? 'Website' : null)->label('Mã')->visibleFrom('md')->searchable()->sortable(),
                TextColumn::make('scheduled_start')->label('Giờ hẹn')->dateTime('d/m/Y H:i')->timezone(config('garage.timezone'))->visibleFrom('md')->sortable(),
                TextColumn::make('plate')
                    ->label('Biển số')
                    ->state(fn (Appointment $r): string => $r->displayPlate() ?? '—')
                    // Điện thoại: các cột giờ hẹn / khách / mã / cầu / RO bị ẩn nên ghi gọn dưới biển số.
                    ->description(fn (Appointment $r): Htmlable => self::phoneSummary($r))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        // Như các ô tìm xe khác: "51k12345", "51K-123.45" đều ra cùng một xe.
                        $plate = LicensePlateHelper::clean($search);

                        return $query->where(function (Builder $q) use ($search, $plate): void {
                            if ($plate !== '') {
                                $q->whereRaw(LicensePlateHelper::cleanedColumnSql('appointments.walk_in_plate').' like ?', ['%'.$plate.'%']);
                            }

                            $phone = QuickReceptionService::cleanPhone($search);
                            $q->orWhere('appointments.walk_in_name', 'like', '%'.$search.'%')
                                ->when(strlen($phone) >= 3, fn (Builder $q): Builder => $q->orWhere('appointments.walk_in_phone', 'like', '%'.$phone.'%'))
                                ->orWhereHas('customer', fn (Builder $c): Builder => LicensePlateHelper::applyCustomerSearch($c, $search))
                                ->orWhereHas('vehicle', fn (Builder $v): Builder => LicensePlateHelper::applyVehicleSearch($v, $search));
                        });
                    }),
                TextColumn::make('guest')
                    ->label('Khách')
                    ->state(fn (Appointment $r): string => $r->displayName())
                    ->visibleFrom('md'),
                TextColumn::make('lift_bay')->label('Cầu')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('workOrder.code')->label('RO')->placeholder('—')->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(AppointmentStatus::class),
                Filter::make('today')
                    ->label('Hôm nay')
                    ->query(function (Builder $query): Builder {
                        $tz = (string) config('garage.timezone');
                        $start = now($tz)->startOfDay()->utc();
                        $end = now($tz)->endOfDay()->utc();

                        return $query->whereBetween('scheduled_start', [$start, $end]);
                    }),
            ])
            // Máy tính: nút rời; điện thoại: gom vào nút ⋮ (App\Filament\Support\PhoneTable).
            ->recordActions(PhoneTable::actions(fn (): array => [
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Scheduled),
            ]))
            // Hôm nay và sắp tới lên trước, gần nhất trước; lịch đã qua xuống dưới, mới nhất trước.
            ->defaultSort(function (Builder $query): Builder {
                $today = now((string) config('garage.timezone'))->startOfDay()->utc()->toDateTimeString();

                return $query
                    ->orderByRaw('case when scheduled_start >= ? then 0 else 1 end', [$today])
                    ->orderByRaw('case when scheduled_start >= ? then scheduled_start end', [$today])
                    ->orderByDesc('scheduled_start');
            });
    }

    /**
     * Dòng phụ dưới biển số, chỉ hiện trên điện thoại: giờ hẹn · khách · mã hẹn · cầu · lệnh RO.
     */
    public static function phoneSummary(Appointment $record): Htmlable
    {
        return PhoneTable::summary([
            $record->scheduled_start?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'),
            $record->displayName(),
            $record->code,
            $record->lift_bay,
            $record->workOrder?->code !== null ? 'RO '.$record->workOrder->code : null,
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'vehicle', 'workOrder', 'advisor']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointments::route('/'),
            'create' => CreateAppointment::route('/create'),
            'view' => ViewAppointment::route('/{record}'),
            'edit' => EditAppointment::route('/{record}/edit'),
        ];
    }

    public static function checkInAction(): Action
    {
        return Action::make('checkIn')
            ->label('Xe đã tới')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Appointment $record, Component $livewire): bool => $record->status === AppointmentStatus::Scheduled || OpenModal::isFilling($livewire, 'checkIn'))
            ->form([
                TextInput::make('reception_odo')
                    ->label('ODO tiếp nhận')
                    ->numeric()
                    ->minValue(1)
                    ->required(fn (Appointment $record): bool => ! $record->vehicle_id)
                    ->default(fn (Appointment $record): ?int => $record->vehicle?->current_odo),
                OdoCheck::confirm(fn (Appointment $record): ?Vehicle => $record->vehicle),
            ])
            ->action(function (Appointment $record, array $data): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                try {
                    $order = app(AppointmentService::class)->checkIn(
                        $record,
                        $user->id,
                        $data['reception_odo'] ?? null,
                    );
                    Notification::make()
                        ->title('Đã tiếp nhận xe')
                        ->body('Đã tạo lệnh '.$order->code)
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            })
            ->successRedirectUrl(fn (Appointment $record): ?string => $record->fresh()?->work_order_id
                ? WorkOrderResource::getUrl('edit', ['record' => $record->fresh()->work_order_id])
                : null);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancelAppointment')
            ->label('Hủy lịch')
            ->color('danger')
            ->icon(Heroicon::OutlinedXMark)
            ->requiresConfirmation()
            ->form([
                Textarea::make('canceled_reason')->label('Lý do hủy')->rows(2)->maxLength(255),
            ])
            ->visible(fn (Appointment $record, Component $livewire): bool => $record->status === AppointmentStatus::Scheduled || OpenModal::isFilling($livewire, 'cancelAppointment'))
            ->action(function (Appointment $record, array $data): void {
                try {
                    app(AppointmentService::class)->cancel($record, $data['canceled_reason'] ?? null);
                    $record->refresh();
                    Notification::make()->title('Đã hủy lịch hẹn.')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Mở lại lịch')
            ->color('gray')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->requiresConfirmation()
            ->modalDescription('Dùng khi bấm nhầm, hoặc khách tới trễ sau khi đã ghi là không đến.')
            ->visible(fn (Appointment $record): bool => in_array($record->status, [AppointmentStatus::NoShow, AppointmentStatus::Canceled], true))
            ->action(function (Appointment $record): void {
                try {
                    $bay = $record->lift_bay;
                    $opened = app(AppointmentService::class)->reopen($record);
                    $record->refresh();
                    Notification::make()
                        ->title('Đã mở lại lịch hẹn.')
                        ->body($bay !== null && $opened->lift_bay === null ? $bay.' đã có người khác đặt, chọn lại cầu khi sửa lịch.' : null)
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function noShowAction(): Action
    {
        return Action::make('noShow')
            ->label('Không đến')
            ->color('warning')
            ->icon(Heroicon::OutlinedUserMinus)
            ->requiresConfirmation()
            ->visible(fn (Appointment $record, Component $livewire): bool => ($record->status === AppointmentStatus::Scheduled && $record->scheduled_start->isPast())
                || OpenModal::isFilling($livewire, 'noShow'))
            ->action(function (Appointment $record): void {
                try {
                    app(AppointmentService::class)->markNoShow($record);
                    $record->refresh();
                    Notification::make()->title('Đã đánh dấu không đến.')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
