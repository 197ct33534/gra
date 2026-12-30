<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\ReportWorkbook;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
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
        $canSeeCosts = User::currentCanSeeCosts();

        $orders = ($this->getFilteredTableQuery() ?? PurchaseOrderResource::getEloquentQuery())
            ->with(['supplier', 'goodsReceipts'])
            ->orderByDesc('id')
            ->get();

        $rows = [[
            'Mã đơn',
            'Nhà cung cấp',
            'Trạng thái',
            'Ngày đặt',
            'Dự kiến nhận',
            'Tạm tính',
            'Số phiếu nhập',
            'Ghi chú',
        ]];

        foreach ($orders as $order) {
            /** @var PurchaseOrder $order */
            $rows[] = [
                $order->code,
                $order->supplier?->name ?? '',
                $order->status?->getLabel() ?? '',
                $order->ordered_at?->timezone($tz)->format('d/m/Y H:i') ?? '',
                $order->expected_at?->format('d/m/Y') ?? '',
                $canSeeCosts ? (float) $order->subtotal : null,
                $order->goodsReceipts->count(),
                $order->notes ?? '',
            ];
        }

        return ReportWorkbook::download('don-mua-hang-'.now($tz)->format('Ymd-His').'.xlsx', [
            'Đơn mua hàng' => $rows,
        ]);
    }
}
