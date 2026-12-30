<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Enums\CreditNoteStatus;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\ReportWorkbook;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCreditNotes extends ListRecords
{
    protected static string $resource = CreditNoteResource::class;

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

    /**
     * Xuất đúng những phiếu đang lọc trên màn hình; dòng tổng không tính phiếu đã hủy.
     */
    public function exportExcel(): StreamedResponse
    {
        $timezone = (string) config('garage.timezone');
        $notes = ($this->getFilteredTableQuery() ?? CreditNoteResource::getEloquentQuery())
            ->with(['invoice.workOrder.customer', 'workOrder.vehicle', 'creator'])
            ->orderBy('issued_at')
            ->get();

        $rows = [['Mã phiếu', 'Ngày lập', 'Khách', 'Biển số', 'Hóa đơn', 'Lệnh', 'Số hoàn', 'Trả lại bằng', 'Hoàn kho', 'Lý do', 'Trạng thái', 'Người lập']];

        foreach ($notes as $note) {
            /** @var CreditNote $note */
            $rows[] = [
                $note->code,
                $note->issued_at?->timezone($timezone)->format('d/m/Y H:i') ?? '',
                $note->invoice instanceof Invoice ? InvoiceResource::payerDisplay($note->invoice) : '',
                $note->workOrder?->vehicle?->license_plate ?? '',
                $note->invoice?->invoice_number ?? '',
                $note->workOrder?->code ?? '',
                (float) $note->amount,
                $note->refund_method?->getLabel() ?? '',
                $note->restock ? 'Có' : 'Không',
                $note->reason,
                $note->status?->getLabel() ?? '',
                $note->creator?->name ?? '',
            ];
        }

        $rows[] = ['Tổng (không tính phiếu đã hủy)', '', '', '', '', '', (float) $notes->where('status', CreditNoteStatus::Issued)->sum('amount')];

        return ReportWorkbook::download('phieu-dieu-chinh-giam-'.now($timezone)->format('Ymd-His').'.xlsx', [
            'Phiếu điều chỉnh giảm' => $rows,
        ]);
    }
}
