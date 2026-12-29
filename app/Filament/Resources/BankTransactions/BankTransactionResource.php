<?php

namespace App\Filament\Resources\BankTransactions;

use App\Enums\BankTransactionStatus;
use App\Enums\InvoicePayer;
use App\Filament\Resources\BankTransactions\Pages\ListBankTransactions;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\OpenModal;
use App\Filament\Support\PhoneTable;
use App\Helpers\LicensePlateHelper;
use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Support\VietnameseMoney;
use BackedEnum;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use UnitEnum;

class BankTransactionResource extends Resource
{
    protected static ?string $model = BankTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Thu ngân';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tiền chuyển khoản';

    protected static ?string $modelLabel = 'giao dịch';

    protected static ?string $pluralModelLabel = 'tiền chuyển khoản';

    public static function getNavigationBadge(): ?string
    {
        $count = BankTransaction::query()->where('status', BankTransactionStatus::Unmatched)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transacted_at')
                    ->label('Thời gian')
                    ->dateTime('H:i d/m/Y')
                    ->visibleFrom('md')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Số tiền')
                    ->formatStateUsing(fn (BankTransaction $record): string => VietnameseMoney::format($record->signedAmount()))
                    ->weight('bold')
                    // Điện thoại: thời gian / nội dung / hóa đơn / ghi chú bị ẩn nên ghi gọn dưới số tiền.
                    ->description(fn (BankTransaction $record): Htmlable => self::phoneSummary($record)),
                TextColumn::make('content')
                    ->label('Nội dung chuyển khoản')
                    ->description(fn (BankTransaction $record): string => self::bankReference($record))
                    ->visibleFrom('md')
                    ->wrap()
                    // Khách hỏi "tôi chuyển rồi mà": tra bằng tên, số điện thoại, biển số, số hóa đơn hoặc mã giao dịch.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('content', 'like', '%'.$search.'%')
                        ->orWhere('reference_code', 'like', '%'.$search.'%')
                        ->orWhereHas('invoice', fn (Builder $query): Builder => self::searchInvoice($query, $search)))),
                TextColumn::make('status')
                    ->label('Đối soát')
                    ->badge(),
                TextColumn::make('invoice.invoice_number')
                    ->label('Hóa đơn')
                    ->placeholder('—')
                    ->url(fn (BankTransaction $record): ?string => $record->invoice !== null
                        ? InvoiceResource::getUrl('index', ['search' => $record->invoice->invoice_number])
                        : null)
                    ->color(fn (BankTransaction $record): ?string => $record->invoice !== null ? 'primary' : null)
                    ->description(fn (BankTransaction $record): ?string => self::matchedLabel($record))
                    ->visibleFrom('md'),
                TextColumn::make('note')
                    ->label('Ghi chú')
                    ->wrap()
                    ->visibleFrom('md')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Đối soát')
                    ->options(BankTransactionStatus::class),
            ])
            // Máy tính: nút rời; điện thoại: gom vào nút ⋮ (App\Filament\Support\PhoneTable).
            ->recordActions(PhoneTable::actions(fn (): array => [
                Action::make('match')
                    ->label('Gán vào hóa đơn')
                    ->modalDescription('Chỉ gán khi đã kiểm tra sao kê và xác nhận đây là khoản thu mới. Tiền vượt quá công nợ sẽ tự động cộng vào ví khách hàng.')
                    ->icon(Heroicon::OutlinedLink)
                    ->color('success')
                    ->visible(fn (BankTransaction $record, Action $action, Component $livewire): bool => $record->status === BankTransactionStatus::Unmatched
                        || OpenModal::isFilling($livewire, $action->getName()))
                    ->schema([
                        Select::make('invoice_id')
                            ->label('Hóa đơn khách còn nợ')
                            ->options(fn (): array => self::invoiceOptions())
                            ->getSearchResultsUsing(fn (string $search): array => self::invoiceOptions($search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => ($invoice = Invoice::query()->with('workOrder.vehicle.customer')->find($value)) instanceof Invoice
                                ? self::invoiceLabel($invoice)
                                : null)
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (BankTransaction $record, array $data): void {
                        try {
                            $matched = app(BankReconciliationService::class)->matchToInvoice($record, Invoice::query()->findOrFail($data['invoice_id']), (int) auth()->id());
                            Notification::make()
                                ->title('Đã ghi nhận '.VietnameseMoney::format($matched->matched_amount).' vào hóa đơn')
                                ->body($matched->note)
                                ->success()->send();
                        } catch (DomainException $exception) {
                            Notification::make()->title('Không gán được')->body($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('ignore')
                    ->label('Bỏ qua')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->visible(fn (BankTransaction $record, Action $action, Component $livewire): bool => $record->status === BankTransactionStatus::Unmatched
                        || OpenModal::isFilling($livewire, $action->getName()))
                    ->schema([
                        TextInput::make('reason')
                            ->label('Lý do')
                            ->placeholder('VD: Tiền nhà cung cấp hoàn lại'),
                    ])
                    ->action(fn (BankTransaction $record, array $data) => self::attempt(
                        fn () => app(BankReconciliationService::class)->ignore($record, $data['reason'] ?? null),
                        'Đã bỏ qua '.VietnameseMoney::format($record->amount),
                        'Bấm nhầm thì chọn "Lấy lại để gán".',
                    )),
                Action::make('restore')
                    ->label('Lấy lại để gán')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (BankTransaction $record): bool => $record->status === BankTransactionStatus::Ignored && ! $record->isOutgoing())
                    ->action(fn (BankTransaction $record) => self::attempt(
                        fn () => app(BankReconciliationService::class)->restore($record),
                        'Đã đưa về Chưa gán',
                    )),
                Action::make('unmatch')
                    ->label('Gỡ khỏi hóa đơn')
                    ->icon(Heroicon::OutlinedLinkSlash)
                    ->color('danger')
                    ->visible(fn (BankTransaction $record, Action $action, Component $livewire): bool => (User::current()?->isAdmin() ?? false)
                        && $record->provider === BankReconciliationService::PROVIDER_SEPAY
                        && ($record->status === BankTransactionStatus::Matched || OpenModal::isFilling($livewire, $action->getName())))
                    ->requiresConfirmation()
                    ->modalHeading('Gỡ khoản gán nhầm')
                    ->modalDescription(fn (BankTransaction $record): string => 'Hóa đơn '.$record->invoice?->invoice_number.' sẽ nợ lại '.VietnameseMoney::format($record->matched_amount)
                        .((float) $record->amount > (float) $record->matched_amount ? ', phần chuyển thừa '.VietnameseMoney::format((float) $record->amount - (float) $record->matched_amount).' bị rút khỏi ví khách' : '')
                        .'. Khoản này trở về "Chưa gán" để gán lại.')
                    ->schema([
                        Textarea::make('reason')->label('Lý do gỡ')->required()->rows(2)->maxLength(200),
                    ])
                    ->action(fn (BankTransaction $record, array $data) => self::attempt(
                        fn () => app(BankReconciliationService::class)->unmatch($record, (string) $data['reason'], (int) auth()->id()),
                        'Đã gỡ khỏi hóa đơn',
                        'Khoản này đã về Chưa gán.',
                    )),
            ]))
            ->defaultSort('transacted_at', 'desc');
    }

    /**
     * Chạy một thao tác và luôn báo kết quả, kể cả khi khoản này vừa được người khác xử lý.
     */
    private static function attempt(Closure $work, string $done, ?string $body = null): void
    {
        try {
            $work();
            Notification::make()->title($done)->body($body)->success()->send();
        } catch (DomainException $exception) {
            Notification::make()->title('Không thực hiện được')->body($exception->getMessage())->danger()->send();
        }
    }

    /**
     * Hóa đơn khách còn nợ để gán, mới nhất trước.
     *
     * @return array<int, string>
     */
    public static function invoiceOptions(?string $search = null): array
    {
        return Invoice::query()
            ->outstanding()
            ->forPayer(InvoicePayer::Customer)
            ->when(filled($search), fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => self::searchInvoice($query, (string) $search)))
            ->with('workOrder.vehicle.customer')
            ->latest('id')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => self::invoiceLabel($invoice)])
            ->all();
    }

    private static function invoiceLabel(Invoice $invoice): string
    {
        $vehicle = $invoice->workOrder?->vehicle;

        return implode(' · ', array_filter([
            $invoice->invoice_number,
            $vehicle?->license_plate,
            $vehicle?->customer?->name,
            'còn '.VietnameseMoney::format($invoice->outstandingAmount()),
        ]));
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private static function searchInvoice(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where('invoice_number', 'like', '%'.$search.'%')
            ->orWhereHas('workOrder', fn (Builder $query): Builder => $query->where('code', 'like', '%'.$search.'%'))
            ->orWhereHas('workOrder.vehicle', fn (Builder $query): Builder => LicensePlateHelper::applyVehicleSearch($query, $search)));
    }

    /**
     * Dòng phụ dưới số tiền, chỉ hiện trên điện thoại (thay các cột bị ẩn):
     * thời gian · nội dung CK · ngân hàng + mã tham chiếu · hóa đơn (số đã ghi nhận) · ghi chú.
     */
    public static function phoneSummary(BankTransaction $record): Htmlable
    {
        $matched = self::matchedLabel($record);

        return PhoneTable::summary([
            $record->transacted_at?->timezone((string) config('garage.timezone'))->format('H:i d/m/Y'),
            $record->content,
            self::bankReference($record),
            $record->invoice !== null
                ? 'HĐ '.$record->invoice->invoice_number.($matched !== null ? ' ('.$matched.')' : '')
                : null,
            $record->note,
        ]);
    }

    public static function bankReference(BankTransaction $record): string
    {
        return trim(($record->bank ?? '').' '.($record->reference_code ?? ''));
    }

    public static function matchedLabel(BankTransaction $record): ?string
    {
        return $record->status === BankTransactionStatus::Matched ? 'Ghi nhận '.VietnameseMoney::format($record->matched_amount) : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('invoice');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankTransactions::route('/'),
        ];
    }
}
