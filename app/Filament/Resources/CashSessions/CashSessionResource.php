<?php

namespace App\Filament\Resources\CashSessions;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\CashSessionStatus;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Filament\Resources\CashSessions\Pages\ViewCashSession;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Models\CashSession;
use App\Models\User;
use App\Services\CashService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use UnitEnum;

class CashSessionResource extends Resource
{
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && (! config('garage.preview') || static::getModel()::query()->exists());
    }

    protected static ?string $model = CashSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Thu ngân';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Sổ quỹ tiền mặt';

    protected static ?string $modelLabel = 'ca quỹ';

    protected static ?string $pluralModelLabel = 'Sổ quỹ tiền mặt';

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
            TextEntry::make('status')->label('Trạng thái')->badge(),
            TextEntry::make('opened_at')->label('Mở lúc')->dateTime('d/m/Y H:i'),
            TextEntry::make('opener.name')->label('Người mở'),
            TextEntry::make('opening_balance')
                ->label('Dư đầu')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state)),
            TextEntry::make('expected')
                ->label('Dự kiến trong két')
                ->state(fn (CashSession $r): string => VietnameseMoney::format(
                    $r->status === CashSessionStatus::Closed
                        ? (float) $r->expected_balance
                        : $r->computedExpectedBalance()
                )),
            TextEntry::make('closing_counted')
                ->label('Đếm thực tế')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                ->placeholder('—'),
            TextEntry::make('difference')
                ->label('Lệch')
                ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                ->placeholder('—'),
            TextEntry::make('closed_at')->label('Đóng lúc')->dateTime('d/m/Y H:i')->placeholder('—'),
            TextEntry::make('closer.name')->label('Người đóng')->placeholder('—'),
            TextEntry::make('note')
                ->label('Ghi chú mở ca, đóng ca')
                ->placeholder('—')
                ->separator("\n")
                ->listWithLineBreaks(),
            RepeatableEntry::make('movements')
                ->label('Biến động')
                ->schema([
                    TextEntry::make('occurred_at')->label('Lúc')->dateTime('d/m/Y H:i'),
                    TextEntry::make('direction')->label('Chiều')->badge(),
                    TextEntry::make('category')->label('Loại')->badge(),
                    TextEntry::make('amount')->label('Số tiền')->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state)),
                    TextEntry::make('creator.name')->label('Người ghi')->placeholder('—'),
                    TextEntry::make('note')->label('Ghi chú')->placeholder('—'),
                ])
                ->columns(['md' => 3, 'xl' => 6])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('opened_at')
                    ->label('Mở')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    // Điện thoại: người mở / dư đầu / dự kiến / lệch bị ẩn nên ghi gọn dưới giờ mở.
                    ->description(fn (CashSession $r): Htmlable => PhoneTable::summary([
                        $r->opener?->name,
                        'Dư đầu '.VietnameseMoney::format($r->opening_balance),
                        'Dự kiến '.VietnameseMoney::format(self::expectedBalance($r)),
                        $r->difference !== null ? 'Lệch '.VietnameseMoney::format($r->difference) : null,
                    ])),
                TextColumn::make('opener.name')->label('Người mở')->visibleFrom('md'),
                TextColumn::make('status')->label('TT')->badge(),
                TextColumn::make('opening_balance')
                    ->label('Dư đầu')
                    ->formatStateUsing(fn (mixed $state): string => VietnameseMoney::format($state))
                    ->visibleFrom('md'),
                TextColumn::make('expected_balance')
                    ->label('Dự kiến')
                    ->state(fn (CashSession $r): string => VietnameseMoney::format(self::expectedBalance($r)))
                    ->visibleFrom('md'),
                TextColumn::make('difference')
                    ->label('Lệch')
                    ->formatStateUsing(fn (mixed $state): string => $state === null ? '—' : VietnameseMoney::format($state))
                    ->placeholder('—')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(CashSessionStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    /** Ca đã đóng: số dự kiến đã chốt; ca đang mở: tính lại từ biến động. */
    public static function expectedBalance(CashSession $r): float
    {
        return $r->status === CashSessionStatus::Closed
            ? (float) ($r->expected_balance ?? 0)
            : $r->computedExpectedBalance();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['opener', 'closer', 'movements.creator']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashSessions::route('/'),
            'view' => ViewCashSession::route('/{record}'),
        ];
    }

    /**
     * Tiền mở ca lệch bao nhiêu so với ca trước đã đếm; null nếu khớp hoặc chưa có ca nào.
     */
    private static function openingGap(mixed $openingBalance): ?string
    {
        $last = app(CashService::class)->lastCounted();
        $gap = $last === null ? 0.0 : (float) VietnameseMoney::parse($openingBalance) - (float) $last->closing_counted;

        return abs($gap) < 1 ? null : ($gap < 0 ? 'Thiếu ' : 'Thừa ').VietnameseMoney::format(abs($gap)).' so với ca trước';
    }

    public static function openSessionAction(): Action
    {
        return Action::make('openSession')
            ->label('Mở ca quỹ')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('success')
            ->visible(fn (Component $livewire): bool => (User::current()?->isAdmin() ?? false)
                && (app(CashService::class)->currentOpenSession() === null || OpenModal::isFilling($livewire, 'openSession')))
            ->form([
                MoneyInput::make('opening_balance')
                    ->label('Tiền trong két lúc mở')
                    ->helperText(function (): ?string {
                        $last = app(CashService::class)->lastCounted();

                        return $last instanceof CashSession
                            ? 'Ca trước đếm được '.VietnameseMoney::format($last->closing_counted).' lúc đóng ('.$last->closed_at?->timezone((string) config('garage.timezone'))->format('H:i d/m').').'
                            : null;
                    })
                    ->required()
                    ->live(onBlur: true)
                    ->default(0),
                Textarea::make('note')
                    ->label(fn (Get $get): string => self::openingGap($get('opening_balance')) === null ? 'Ghi chú' : 'Vì sao lệch với ca trước')
                    ->helperText(fn (Get $get): ?string => self::openingGap($get('opening_balance')))
                    ->placeholder(fn (Get $get): ?string => self::openingGap($get('opening_balance')) === null ? null : 'VD: chủ gara rút tối qua')
                    ->required(fn (Get $get): bool => self::openingGap($get('opening_balance')) !== null)
                    ->validationMessages(['required' => 'Tiền mở ca khác số ca trước đã đếm. Ghi lý do rồi gửi lại.'])
                    ->rows(2),
            ])
            ->action(function (array $data): void {
                $user = User::current();
                if ($user === null) {
                    return;
                }

                try {
                    $gap = self::openingGap($data['opening_balance']);
                    app(CashService::class)->openSession($user->id, $data['opening_balance'], trim(($data['note'] ?? '').($gap === null ? '' : ' ('.$gap.')')) ?: null);
                    Notification::make()->title('Đã mở ca quỹ.')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function closeSessionAction(): Action
    {
        return Action::make('closeSession')
            ->label('Đóng ca')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('danger')
            ->visible(fn (Component $livewire): bool => (User::current()?->isAdmin() ?? false)
                && (app(CashService::class)->currentOpenSession() !== null || OpenModal::isFilling($livewire, 'closeSession')))
            ->form([
                Hidden::make('session_id')->default(fn (): ?int => app(CashService::class)->currentOpenSession()?->id),
                MoneyInput::make('closing_counted')->label('Đếm tiền thực tế trong két')->required(),
                Textarea::make('note')->label('Ghi chú đóng ca')->rows(2),
            ])
            ->requiresConfirmation()
            ->action(function (array $data): void {
                $user = User::current();
                $session = app(CashService::class)->currentOpenSession();
                if ($user === null) {
                    return;
                }

                // Ca đã đóng ở tab khác, có khi còn mở ca mới: không đóng nhầm ca mới bằng số đếm của ca cũ.
                if ($session === null || $session->id !== (int) ($data['session_id'] ?? 0)) {
                    Notification::make()->title('Ca quỹ này đã được đóng ở nơi khác.')->danger()->send();

                    return;
                }

                try {
                    $closed = app(CashService::class)->closeSession(
                        $session,
                        $user->id,
                        $data['closing_counted'],
                        $data['note'] ?? null,
                    );
                    Notification::make()
                        ->title('Đã đóng ca')
                        ->body('Lệch: '.VietnameseMoney::format($closed->difference))
                        ->success()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function pettyExpenseAction(): Action
    {
        return Action::make('pettyExpense')
            ->label('Chi phí nhỏ')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (Component $livewire): bool => (User::current()?->isAdmin() ?? false)
                && (app(CashService::class)->currentOpenSession() !== null || OpenModal::isFilling($livewire, 'pettyExpense')))
            ->form([
                MoneyInput::make('amount')->label('Số tiền chi')->required(),
                Textarea::make('note')->label('Nội dung chi')->rows(2)->required(),
            ])
            ->action(function (array $data): void {
                $user = User::current();
                $session = app(CashService::class)->currentOpenSession();
                if ($user === null) {
                    return;
                }

                if ($session === null) {
                    Notification::make()->title('Ca quỹ vừa được đóng ở nơi khác. Khoản chi này chưa được ghi.')->danger()->send();

                    return;
                }

                try {
                    app(CashService::class)->recordMovement(
                        $session,
                        CashMovementDirection::Out,
                        $data['amount'],
                        CashMovementCategory::PettyExpense,
                        $user->id,
                        null,
                        $data['note'] ?? null,
                    );
                    Notification::make()->title('Đã ghi chi quỹ.')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
