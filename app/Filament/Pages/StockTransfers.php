<?php

namespace App\Filament\Pages;

use App\Enums\StockTransferStatus;
use App\Models\Branch;
use App\Models\Part;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\StockTransferService;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class StockTransfers extends Page
{
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation()
            && Branch::query()->where('is_active', true)->count() > 1
            && (! config('garage.preview') || StockTransfer::query()->exists());
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Kho & dịch vụ';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Điều chuyển kho liên chi nhánh';

    protected static ?string $title = 'Điều chuyển kho liên chi nhánh';

    protected static ?string $slug = 'stock-transfers';

    protected string $view = 'filament.pages.stock-transfers';

    /** Ô chọn gửi lên chuỗi rỗng khi bỏ chọn, nên không khai kiểu int. */
    public int|string|null $from_branch_id = null;

    public int|string|null $to_branch_id = null;

    public ?string $notes = null;

    /**
     * @var list<array{part_id: ?int, quantity: int|string|null}>
     */
    public array $lines = [];

    public static function canAccess(): bool
    {
        return User::current()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->from_branch_id = Branch::defaultId();
        $this->lines = [['part_id' => null, 'quantity' => 1]];
    }

    /**
     * @return Collection<int, StockTransfer>
     */
    public function getTransfers(): Collection
    {
        return StockTransfer::query()
            ->with(['fromBranch', 'toBranch', 'items.part', 'creator'])
            ->orderByDesc('id')
            ->limit(40)
            ->get();
    }

    /**
     * @return array<int, string>
     */
    public function branchOptions(): array
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function partOptions(): array
    {
        if (blank($this->from_branch_id)) {
            return [];
        }

        return Part::query()
            ->where('branch_id', (int) $this->from_branch_id)
            ->where('stock_quantity', '>', 0)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Part $part): array => [
                $part->id => $part->sku.' — '.$part->name.' (khả dụng '.$part->availableQuantity().')',
            ])
            ->all();
    }

    /**
     * Phụ tùng thuộc từng chi nhánh: đổi chi nhánh nguồn thì các dòng đã chọn không còn đúng.
     */
    public function updatedFromBranchId(): void
    {
        $this->lines = array_map(fn (array $line): array => ['part_id' => null] + $line, $this->lines);
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines) ?: [['part_id' => null, 'quantity' => 1]];
    }

    public function addLine(): void
    {
        $this->lines[] = ['part_id' => null, 'quantity' => 1];
    }

    public function createDraft(): void
    {
        $user = User::current();
        if ($user === null) {
            return;
        }

        $lines = collect($this->lines)
            // Chỉ bỏ dòng chưa chọn phụ tùng. Số lượng sai thì để service báo lỗi, không lặng lẽ bỏ dòng.
            ->filter(fn (array $row): bool => filled($row['part_id'] ?? null))
            ->map(fn (array $row): array => [
                'part_id' => (int) $row['part_id'],
                'quantity' => $row['quantity'] ?? null,
            ])
            ->values()
            ->all();

        try {
            $from = Branch::query()->active()->find((int) $this->from_branch_id);
            $to = Branch::query()->active()->find((int) $this->to_branch_id);

            if (! $from instanceof Branch || ! $to instanceof Branch) {
                throw new DomainException('Chọn chi nhánh nguồn và chi nhánh đến.');
            }

            $transfer = app(StockTransferService::class)->createDraft($from, $to, $lines, $user->id, $this->notes);
            Notification::make()
                ->title('Đã tạo phiếu nháp '.$transfer->code)
                ->body('Bấm Hoàn tất ở danh sách bên dưới để trừ và cộng tồn hai chi nhánh.')
                ->success()
                ->send();
            $this->lines = [['part_id' => null, 'quantity' => 1]];
            $this->notes = null;
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function completeTransfer(int $id): void
    {
        $user = User::current();
        if ($user === null) {
            return;
        }

        try {
            $transfer = StockTransfer::query()->findOrFail($id);
            $done = app(StockTransferService::class)->complete($transfer, $user->id);
            Notification::make()
                ->title('Đã hoàn tất '.$done->code)
                ->success()
                ->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function cancelTransfer(int $id): void
    {
        try {
            $canceled = app(StockTransferService::class)->cancel(StockTransfer::query()->findOrFail($id));
            Notification::make()->title('Đã hủy phiếu '.$canceled->code)->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function statusLabel(StockTransferStatus $status): string
    {
        return $status->getLabel();
    }
}
