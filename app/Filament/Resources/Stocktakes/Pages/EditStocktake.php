<?php

namespace App\Filament\Resources\Stocktakes\Pages;

use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Livewire\Attributes\Locked;

class EditStocktake extends EditRecord
{
    protected static string $resource = StocktakeResource::class;

    /**
     * Số đếm và ghi chú từng dòng lúc nạp trang, để khi lưu chỉ ghi dòng người này sửa.
     *
     * @var array<int, array{counted_quantity: int|null, note: string|null}>
     */
    #[Locked]
    public array $loadedCounts = [];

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

    /**
     * Phiếu vừa được áp dụng hoặc hủy ở máy khác: không chặn 403 ở đây, để thao tác chạy tới đoạn báo cho người dùng.
     */
    public function hydrate(): void
    {
        /** @var Stocktake $record */
        $record = $this->getRecord();

        if ($record->status->canEditCounts()) {
            parent::hydrate();

            return;
        }

        abort_unless(User::current()?->isAdmin() ?? false, 403);
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        /** @var Stocktake $record */
        $record = $this->getRecord();

        if (! $record->status->canEditCounts()) {
            Notification::make()->title('Phiếu '.mb_strtolower($record->status->getLabel()).' ở máy khác, số vừa nhập không lưu.')->danger()->send();
            $this->redirect(StocktakeResource::getUrl('view', ['record' => $record]));

            return;
        }

        parent::save($shouldRedirect, $shouldSendSavedNotification);
    }

    /**
     * Hai người đếm hai khu của cùng một phiếu: dòng không sửa thì giữ số người kia vừa lưu.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function onlyChangedCount(array $data, StocktakeItem $item): array
    {
        $loaded = $this->loadedCounts[$item->id] ?? [];

        foreach (['counted_quantity', 'note'] as $field) {
            if (array_key_exists($field, $loaded) && (string) ($data[$field] ?? '') === (string) $loaded[$field]) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->unsetRelation('items');
        $this->fillForm();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->loadMissing('items.part.branch');
        $this->loadedCounts = $this->record->items->mapWithKeys(fn (StocktakeItem $item): array => [
            $item->id => ['counted_quantity' => $item->counted_quantity, 'note' => $item->note],
        ])->all();

        return $data;
    }
}
