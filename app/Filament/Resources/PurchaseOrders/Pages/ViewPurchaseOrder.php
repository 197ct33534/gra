<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        // The service updates a separately locked order. Refresh the instance bound to the infolist.
        $refreshOrder = function (): void {
            $this->getRecord()->refresh()->loadMissing(['items.part', 'goodsReceipts.bill']);
        };

        return [
            PurchaseOrderResource::markOrderedAction()->after($refreshOrder),
            PurchaseOrderResource::receiveAction()->after($refreshOrder),
            PurchaseOrderResource::cancelAction()->after($refreshOrder),
            PurchaseOrderResource::closeAction()->after($refreshOrder),
            EditAction::make()
                ->visible(fn (): bool => $this->getRecord()->status->canEditItems()),
        ];
    }
}
