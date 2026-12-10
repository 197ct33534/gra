<?php

namespace App\Filament\Resources\BankTransactions\Pages;

use App\Filament\Resources\BankTransactions\BankTransactionResource;
use App\Models\BankTransaction;
use App\Services\BankReconciliationService;
use App\Support\ReportWorkbook;
use App\Support\VietnameseMoney;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListBankTransactions extends ListRecords
{
    protected static string $resource = BankTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Xuất Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportExcel()),
            // Chạy thử khi chưa nối SePay; ẩn trên môi trường production.
            Action::make('simulate')
                ->label('Giả lập chuyển khoản')
                ->icon(Heroicon::OutlinedBeaker)
                ->color('gray')
                ->visible(fn (): bool => app()->environment(['local', 'dev']) && config('garage.bank_simulation') && ! config('garage.preview'))
                ->schema([
                    TextInput::make('content')
                        ->label('Nội dung chuyển khoản')
                        ->placeholder('VD: TT RO-20261019-0001')
                        ->required(),
                    TextInput::make('amount')
                        ->label('Số tiền')
                        ->numeric()
                        ->minValue(1000)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $transaction = app(BankReconciliationService::class)->ingestSepay(
                        BankReconciliationService::fakeSepayPayload((float) $data['amount'], (string) $data['content']),
                    );
                    Notification::make()
                        ->title('Đã nhận '.VietnameseMoney::format($transaction->amount).': '.$transaction->status->getLabel())
                        ->body($transaction->note)
                        ->success()
                        ->send();
                }),
        ];
    }

    public function exportExcel(): StreamedResponse
    {
        $tz = (string) config('garage.timezone');

        $transactions = ($this->getFilteredTableQuery() ?? BankTransactionResource::getEloquentQuery())
            ->with('invoice')
            ->orderByDesc('transacted_at')
            ->orderByDesc('id')
            ->get();

        $rows = [[
            'Thời gian',
            'Ngân hàng / Mã tham chiếu',
            'Nội dung chuyển khoản',
            'Số tiền',
            'Đã gán',
            'Đối soát',
            'Hóa đơn',
            'Ghi chú',
        ]];

        foreach ($transactions as $transaction) {
            /** @var BankTransaction $transaction */
            $rows[] = [
                $transaction->transacted_at?->timezone($tz)->format('d/m/Y H:i') ?? '',
                BankTransactionResource::bankReference($transaction),
                $transaction->content ?? '',
                (float) $transaction->amount,
                (float) $transaction->matched_amount,
                $transaction->status?->getLabel() ?? '',
                $transaction->invoice?->invoice_number ?? '',
                $transaction->note ?? '',
            ];
        }

        return ReportWorkbook::download('giao-dich-chuyen-khoan-'.now($tz)->format('Ymd-His').'.xlsx', [
            'Tiền chuyển khoản' => $rows,
        ]);
    }
}
