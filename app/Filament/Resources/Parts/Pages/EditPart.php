<?php

namespace App\Filament\Resources\Parts\Pages;

use App\Filament\Resources\Parts\PartResource;
use App\Models\Part;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PartCostHistoryService;
use App\Support\VietnameseMoney;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class EditPart extends EditRecord
{
    protected static string $resource = PartResource::class;

    /** Tồn và giá vốn lúc trang nạp số: để biết người dùng có thật sự sửa hai ô này không. */
    #[Locked]
    public ?int $loadedStock = null;

    #[Locked]
    public ?int $loadedCost = null;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (! $this->getRecord() instanceof Part || ! User::currentCanSeeCosts()) {
            return;
        }

        $summary = app(PartCostHistoryService::class)->summary($this->getRecord());
        $trendLabel = match ($summary['trend']) {
            'up' => '↗ tăng',
            'down' => '↘ giảm',
            default => '→ ổn định',
        };

        Notification::make()
            ->title('Xu hướng giá vốn: '.$trendLabel)
            ->body(
                'Hiện tại '.VietnameseMoney::format($summary['current'])
                .($summary['last'] !== null ? ' · nhập gần nhất '.VietnameseMoney::format($summary['last']) : '')
                .($summary['avg'] !== null ? ' · TB '.VietnameseMoney::format($summary['avg']) : '')
                .' ('.$summary['samples'].' lần nhập)'
            )
            ->info()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! User::currentCanSeeCosts()) {
            // Dữ liệu form nằm trong mã nguồn trang: người không được xem giá vốn thì không gửi xuống.
            unset($data['cost_price']);

            return $data;
        }

        $this->loadedStock = (int) $data['stock_quantity'];
        $this->loadedCost = VietnameseMoney::parse($data['cost_price']);

        return $data;
    }

    /**
     * Tồn kho không được ghi thẳng: đi qua phiếu điều chỉnh kiểm kê để có dấu vết trên thẻ kho.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Trang mở sẵn trong lúc kho xuất / nhập: ô không sửa thì không được ghi số cũ đè lên số mới.
        if (($data['cost_price'] ?? null) === $this->loadedCost) {
            unset($data['cost_price']);
        }

        if ($record instanceof Part && array_key_exists('stock_quantity', $data) && (int) $data['stock_quantity'] !== $this->loadedStock) {
            $this->assertStockUnchanged($record);
            app(InventoryService::class)->adjustStock(
                $record,
                (int) $data['stock_quantity'],
                (int) auth()->id(),
                $this->data['adjustment_reason'] ?? null,
            );
        }

        unset($data['stock_quantity']);

        return parent::handleRecordUpdate($record, $data);
    }

    protected function afterSave(): void
    {
        /** @var Part $part */
        $part = $this->getRecord();
        $priceChanged = $part->wasChanged(['selling_price', 'cost_price']);

        if (! User::currentCanSeeCosts()) {
            return;
        }

        if ($priceChanged) {
            PartResource::warnIfBelowCost($part);
        }

        $this->refreshFormData(['stock_quantity', 'cost_price']);
        $this->data['adjustment_reason'] = null;
    }

    /**
     * Người dùng sửa tồn dựa trên số đã cũ thì không ghi: nạp số mới cho họ xem lại.
     */
    private function assertStockUnchanged(Part $part): void
    {
        $current = (int) $part->newQuery()->whereKey($part->getKey())->value('stock_quantity');

        if ($current === $this->loadedStock) {
            return;
        }

        Notification::make()
            ->title("Tồn kho vừa đổi từ {$this->loadedStock} thành {$current}")
            ->body('Có người xuất, nhập hoặc chỉnh tồn trong lúc bạn mở trang này. Đã nạp lại số mới, chưa lưu gì. Xem lại rồi nhập lại tồn.')
            ->danger()
            ->persistent()
            ->send();

        $part->refresh();
        $this->refreshFormData(['stock_quantity', 'cost_price']);
        $this->halt();
    }
}
