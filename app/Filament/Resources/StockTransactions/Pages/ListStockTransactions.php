<?php

namespace App\Filament\Resources\StockTransactions\Pages;

use App\Filament\Resources\StockTransactions\StockTransactionResource;
use App\Models\StockTransaction;
use App\Support\ReportWorkbook;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListStockTransactions extends ListRecords
{
    protected static string $resource = StockTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Xuất Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportExcel()),
        ];
    }

    public function exportExcel(): StreamedResponse
    {
        $tz = (string) config('garage.timezone');

        $transactions = ($this->getFilteredTableQuery() ?? StockTransactionResource::getEloquentQuery())
            ->with(['part', 'creator', 'workOrder'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $rows = [[
            'Mã phiếu',
            'Ngày giao dịch',
            'SKU',
            'Phụ tùng',
            'Loại giao dịch',
            'Số lượng',
            'Tồn lũy kế',
            'Đơn giá',
            'Ghi chú',
            'Người thực hiện',
        ]];

        foreach ($transactions as $transaction) {
            /** @var StockTransaction $transaction */
            $rows[] = [
                StockTransactionResource::referenceLabel($transaction),
                $transaction->created_at?->timezone($tz)->format('d/m/Y H:i') ?? '',
                $transaction->part?->sku ?? '',
                $transaction->part?->name ?? '',
                $transaction->transaction_type?->getLabel() ?? '',
                (int) $transaction->quantity,
                (int) ($transaction->getAttribute('running_balance') ?? 0),
                (float) $transaction->unit_price,
                $transaction->note ?? '',
                $transaction->creator?->name ?? '',
            ];
        }

        return ReportWorkbook::download('the-kho-'.now()->format('Ymd-His').'.xlsx', [
            'Thẻ kho' => $rows,
        ]);
    }
}
