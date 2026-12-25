<?php

namespace App\Filament\Resources\Stocktakes\Pages;

use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Models\Stocktake;
use Filament\Resources\Pages\EditRecord;

class EditStocktake extends EditRecord
{
    protected static string $resource = StocktakeResource::class;

    protected function getHeaderActions(): array
    {
        // Service cập nhật một bản ghi khác (đã khóa) nên phải nạp lại; phiếu đã chốt thì rời trang sửa.
        $refresh = function (): void {
            /** @var Stocktake $record */
            $record = $this->getRecord()->refresh();

            if (! $record->status->canEditCounts()) {
                $this->redirect(StocktakeResource::getUrl('view', ['record' => $record]));
            }
        };

        return [
            StocktakeResource::startCountingAction()->after($refresh),
            StocktakeResource::applyAction()->after($refresh),
            StocktakeResource::cancelAction()->after($refresh),
        ];
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        /** @var Stocktake $record */
        $record = $this->getRecord();
        abort_unless($record->status->canEditCounts(), 403, 'Phiếu này không còn sửa được.');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->loadMissing('items.part');

        return $data;
    }
}
