<?php

namespace App\Filament\Resources\WarrantyCards\Pages;

use App\Filament\Resources\WarrantyCards\WarrantyCardResource;
use Filament\Resources\Pages\ViewRecord;

class ViewWarrantyCard extends ViewRecord
{
    protected static string $resource = WarrantyCardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            WarrantyCardResource::printCardAction(),
            WarrantyCardResource::openClaimAction(),
        ];
    }
}
