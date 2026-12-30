<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Filament\Resources\Branches\BranchResource;
use App\Models\Branch;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditBranch extends EditRecord
{
    protected static string $resource = BranchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                // Khóa ngoại chi nhánh là nullOnDelete: xóa vẫn chạy nhưng lệnh, phụ tùng, nhân viên mất chi nhánh.
                ->before(function (DeleteAction $action, Branch $record): void {
                    $usage = $record->usage();

                    if ($usage === []) {
                        return;
                    }

                    Notification::make()
                        ->title('Không xóa được chi nhánh đang dùng')
                        ->body('Đang có '.implode(', ', $usage).'. Chi nhánh không làm nữa thì tắt "Đang hoạt động".')
                        ->danger()
                        ->send();

                    $action->cancel();
                }),
        ];
    }

    /**
     * Tab mở từ trước còn giữ công tắc cũ: đang là mặc định thì giữ nguyên, nếu không sẽ không còn chi nhánh mặc định nào.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (Branch::query()->whereKey($this->getRecord()->getKey())->value('is_default')) {
            $data['is_default'] = true;
            $data['is_active'] = true;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Branch $record */
        $record = $this->record;
        if ($record->is_default) {
            Branch::query()->whereKeyNot($record->id)->update(['is_default' => false]);
        }
    }
}
