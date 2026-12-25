<?php

namespace App\Filament\Resources\Stocktakes\Pages;

use App\Filament\Resources\Stocktakes\StocktakeResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStocktake extends ViewRecord
{
    protected static string $resource = StocktakeResource::class;

    protected function getHeaderActions(): array
    {
        // Service cập nhật một bản ghi khác (đã khóa) nên phải nạp lại để nút và trạng thái đúng ngay.
        $refresh = function (): void {
            $this->getRecord()->refresh();
        };

        return [
            StocktakeResource::startCountingAction()->after($refresh),
            StocktakeResource::applyAction()->after($refresh),
            StocktakeResource::cancelAction()->after($refresh),
            EditAction::make()
                ->visible(fn (): bool => $this->getRecord()->status->canEditCounts()),
        ];
    }
}
