<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PurchaseOrderResource::markOrderedAction(),
            PurchaseOrderResource::cancelAction(),
        ];
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        // Trang đang mở sẵn mà đơn vừa được đặt hoặc hủy ở nơi khác thì để save() báo lý do, không hiện trang 403.
        abort_unless($this->isDraft() || filled($this->data), 403, 'Chỉ sửa được đơn nháp.');
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        if (! $this->isDraft()) {
            Notification::make()
                ->title('Chỉ sửa được đơn nháp.')
                ->body('Đơn này vừa được chuyển trạng thái ở nơi khác, thay đổi chưa được lưu.')
                ->danger()
                ->send();
            $this->redirect(PurchaseOrderResource::getUrl('view', ['record' => $this->getRecord()]));

            return;
        }

        parent::save($shouldRedirect, $shouldSendSavedNotification);
    }

    private function isDraft(): bool
    {
        /** @var PurchaseOrder $record */
        $record = $this->getRecord();

        return $record->status === PurchaseOrderStatus::Draft;
    }

    protected function afterSave(): void
    {
        /** @var PurchaseOrder $record */
        $record = $this->record;
        $record->recalculateSubtotal();
    }
}
