<?php

namespace App\Filament\Resources\Parts\Pages;

use App\Filament\Resources\Parts\PartResource;
use App\Models\Part;
use App\Services\InventoryService;
use Filament\Resources\Pages\CreateRecord;

class CreatePart extends CreateRecord
{
    protected static string $resource = PartResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Part
    {
        return app(InventoryService::class)->createPart($data, auth()->id());
    }

    protected function afterCreate(): void
    {
        PartResource::warnIfBelowCost($this->getRecord());
    }
}
