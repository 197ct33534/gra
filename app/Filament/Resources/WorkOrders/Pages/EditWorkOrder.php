<?php

namespace App\Filament\Resources\WorkOrders\Pages;

use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\WorkOrderService;
use App\Support\VietnameseMoney;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditWorkOrder extends EditRecord
{
    protected static string $resource = WorkOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            WorkOrderResource::printJobCardAction(),
            WorkOrderResource::printQuotationAction(),
            $this->requireSavedQuote(WorkOrderResource::createInvoiceAction()),
            WorkOrderResource::collectInvoiceAction(),
            WorkOrderResource::printInvoiceAction(),
            $this->requireSavedQuote(WorkOrderResource::approveQuoteAction()),
            $this->requireSavedQuote(WorkOrderResource::approveAddendumAction()),
            WorkOrderResource::cancelApprovalAction(),
            $this->requireSavedQuote(WorkOrderResource::completeDeliveryAction()),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Các nút này chạy trên báo giá ĐÃ LƯU. Còn dòng chưa lưu mà bấm thì khách duyệt một đằng, lệnh ghi một nẻo.
     */
    private function requireSavedQuote(Action $action): Action
    {
        return $action->before(function (Action $action): void {
            if (! $this->hasUnsavedQuote()) {
                return;
            }

            Notification::make()
                ->title('Báo giá còn thay đổi chưa lưu')
                ->body('Bấm "Lưu" ở cuối trang trước, rồi thao tác lại.')
                ->warning()
                ->send();

            $action->cancel();
        });
    }

    private function hasUnsavedQuote(): bool
    {
        /** @var WorkOrder $order */
        $order = $this->getRecord();
        $saved = $order->items()->get()->keyBy(fn (WorkOrderItem $item): string => 'record-'.$item->getKey());
        $lines = (array) ($this->data['items'] ?? []);

        if ($saved->count() !== count($lines) || $saved->keys()->diff(array_keys($lines))->isNotEmpty()) {
            return true;
        }

        foreach ($lines as $key => $line) {
            if (self::quoteLine((array) $line) !== self::quoteLine($saved[$key]->attributesToArray())) {
                return true;
            }
        }

        return (int) VietnameseMoney::parse($this->data['discount_amount'] ?? 0) !== (int) VietnameseMoney::parse($order->discount_amount)
            || (float) ($this->data['vat_rate'] ?? 0) !== (float) $order->vat_rate;
    }

    /**
     * Những gì khách nhìn thấy trên báo giá và việc giao cho thợ, đưa về cùng kiểu để so sánh.
     *
     * @param  array<string, mixed>  $line
     * @return list<int|float|string|bool|null>
     */
    private static function quoteLine(array $line): array
    {
        return [
            WorkOrderResource::itemTypeValue($line['item_type'] ?? null),
            WorkOrderResource::sourceValue($line['item_source'] ?? null),
            (int) ($line['item_id'] ?? 0),
            (float) ($line['quantity'] ?? 0),
            (int) VietnameseMoney::parse($line['unit_price'] ?? 0),
            (int) VietnameseMoney::parse($line['discount_amount'] ?? 0),
            ! WorkOrderResource::isDeclined($line['is_approved'] ?? true),
            (int) ($line['technician_id'] ?? 0),
        ];
    }

    protected function afterSave(): void
    {
        app(WorkOrderService::class)->recalculateTotals($this->getRecord());
        // Chiết khấu hợp đồng tính lại lúc lưu: nạp số mới, nếu không trang tưởng còn thay đổi chưa lưu.
        $this->refreshFormData(['discount_amount']);
    }
}
