<?php

namespace App\Filament\Resources\SupplierBills\Pages;

use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Models\SupplierBill;
use App\Support\ReportWorkbook;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListSupplierBills extends ListRecords
{
    protected static string $resource = SupplierBillResource::class;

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
        $bills = ($this->getFilteredTableQuery() ?? SupplierBillResource::getEloquentQuery())
            ->with(['supplier', 'goodsReceipt'])
            ->orderByDesc('id')
            ->get();

        $rows = [[
            'NCC',
            'Số HĐ',
            'Phiếu nhập',
            'Ngày HĐ',
            'Hạn trả',
            'Phải trả',
            'Đã trả',
            'Còn nợ',
            'Trạng thái',
        ]];

        foreach ($bills as $bill) {
            /** @var SupplierBill $bill */
            $rows[] = [
                $bill->supplier?->name ?? '',
                $bill->bill_number ?? '',
                $bill->goodsReceipt?->code ?? '',
                $bill->bill_date?->format('d/m/Y') ?? '',
                $bill->due_date?->format('d/m/Y') ?? 'Trả ngay',
                (float) $bill->total_amount,
                (float) $bill->paid_amount,
                $bill->outstandingAmount(),
                $bill->status?->getLabel() ?? '',
            ];
        }

        return ReportWorkbook::download('cong-no-ncc-'.now((string) config('garage.timezone'))->format('Ymd-His').'.xlsx', [
            'Công nợ NCC' => $rows,
        ]);
    }
}
