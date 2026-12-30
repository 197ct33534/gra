<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReorderService;
use App\Support\VietnameseMoney;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ReorderSuggestions extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Đề xuất nhập hàng';

    protected static ?string $title = 'Đề xuất nhập hàng (tồn thấp)';

    protected static ?string $slug = 'reorder-suggestions';

    protected string $view = 'filament.pages.reorder-suggestions';

    /**
     * @var list<string|int>
     */
    public array $selected = [];

    /** Ô chọn gửi lên chuỗi rỗng khi bỏ chọn, nên không khai kiểu int. */
    public int|string|null $supplier_id = null;

    public static function canAccess(): bool
    {
        return User::current()?->canSeeMoney() ?? false;
    }

    /**
     * @return list<array{part: Part, available: int, incoming: int, incoming_codes: list<string>, suggest_qty: int, gap: int}>
     */
    public function getSuggestions(): array
    {
        return app(ReorderService::class)->suggestions()->all();
    }

    public function createDraftPo(): void
    {
        $user = User::current();
        if ($user === null) {
            return;
        }

        $suggestions = collect($this->getSuggestions())->keyBy(fn (array $row): int => $row['part']->id);
        $lines = [];
        $ordered = [];
        foreach ($this->selected as $partId) {
            $row = $suggestions->get((int) $partId);
            if ($row === null) {
                continue;
            }
            // Người khác vừa đặt trong lúc trang này đang mở.
            if ($row['suggest_qty'] <= 0) {
                array_push($ordered, ...$row['incoming_codes']);

                continue;
            }
            $lines[] = [
                'part_id' => (int) $partId,
                'quantity' => $row['suggest_qty'],
            ];
        }

        try {
            $supplier = filled($this->supplier_id) ? Supplier::query()->active()->find((int) $this->supplier_id) : null;
            if (! $supplier instanceof Supplier) {
                throw new DomainException('Chọn nhà cung cấp đang hợp tác.');
            }
            if ($lines === [] && $ordered !== []) {
                $this->selected = [];
                throw new DomainException('Phụ tùng đã chọn đã có trong đơn '.str_replace(' (nháp)', '', implode(', ', array_unique($ordered))).', không cần đặt thêm.');
            }
            $po = app(ReorderService::class)->createDraftPurchaseOrder($supplier, $lines, $user->id);
            Notification::make()
                ->title('Đã tạo đơn mua nháp '.$po->code)
                ->body((User::currentCanSeeCosts() ? 'Tạm tính '.VietnameseMoney::format($po->subtotal).'. ' : '').'Mở đơn mua để chỉnh số lượng và đặt hàng.')
                ->success()
                ->send();
            $this->selected = [];
            $this->redirect(PurchaseOrderResource::getUrl('view', ['record' => $po]));
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function money(float $amount): string
    {
        return VietnameseMoney::format($amount);
    }
}
