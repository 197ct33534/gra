<?php

namespace Tests\Feature;

use App\Enums\StockTransactionType;
use App\Enums\StockTransferStatus;
use App\Filament\Pages\StockTransfers;
use App\Models\Branch;
use App\Models\Part;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockTransferService;
use DomainException;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Điều chuyển kho: nhập sai, quá tồn, trùng dòng, hủy phiếu, giá vốn bên nhận (PCL DCK-C01, C03 đến C08).
 */
class StockTransferPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Branch $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
        $this->main = Branch::query()->findOrFail(Branch::defaultId());
        $this->second = Branch::query()->create(['code' => 'CN-PCL', 'name' => 'PCL Chi nhánh 2', 'is_active' => true]);
    }

    private function part(string $sku, int $stock, Branch $branch, int $cost = 50000): Part
    {
        return app(InventoryService::class)->createPart([
            'branch_id' => $branch->id, 'sku' => $sku, 'name' => 'PCL '.$sku, 'unit' => 'cái', 'cost_price' => $cost,
            'selling_price' => 200000, 'stock_quantity' => $stock, 'min_stock_alert' => 0,
        ], $this->admin->id);
    }

    /** @param list<array{part_id: mixed, quantity: mixed}> $lines */
    private function submit(array $lines, mixed $to): string
    {
        $mailbox = app(NotificationMailbox::class);
        Livewire::test(StockTransfers::class)->set('to_branch_id', $to)->set('lines', $lines)->call('createDraft')->assertOk();

        $mailbox->flush();

        return (string) collect($mailbox->pull())->pluck('title')->implode(' ');
    }

    public function test_bad_input_is_reported_and_nothing_is_created(): void
    {
        $part = $this->part('PCL-A', 6, $this->main);
        $line = fn (mixed $quantity): array => ['part_id' => (string) $part->id, 'quantity' => $quantity];

        $this->assertSame('Chọn chi nhánh nguồn và chi nhánh đến.', $this->submit([$line('1')], null));
        $this->assertSame('Chọn chi nhánh nguồn và chi nhánh đến.', $this->submit([$line('1')], ''));
        $this->assertSame('Chi nhánh nguồn và đích phải khác nhau.', $this->submit([$line('1')], (string) $this->main->id));
        $this->assertSame('Chọn ít nhất một phụ tùng để chuyển.', $this->submit([['part_id' => '', 'quantity' => 1]], $this->second->id));

        foreach (['-3', '0', '1.5', '', null, 'abc', '99999999999999999999'] as $quantity) {
            $this->assertSame('Số lượng của PCL-A phải là số nguyên từ 1 trở lên.', $this->submit([$line('1'), $line($quantity)], $this->second->id), var_export($quantity, true));
        }

        $this->assertSame('Phụ tùng PCL-A không đủ tồn khả dụng (cần 8, còn 6).', $this->submit([$line('4'), $line('4')], $this->second->id));
        $this->assertSame(0, StockTransfer::query()->count());
    }

    public function test_service_does_not_turn_a_negative_quantity_into_one(): void
    {
        $part = $this->part('PCL-A', 6, $this->main);
        $this->expectException(DomainException::class);
        app(StockTransferService::class)->createDraft($this->main, $this->second, [['part_id' => $part->id, 'quantity' => -5]], $this->admin->id);
    }

    public function test_draft_lists_its_items_and_can_be_canceled(): void
    {
        $part = $this->part('PCL-A', 6, $this->main);
        $transfer = app(StockTransferService::class)->createDraft($this->main, $this->second, [['part_id' => $part->id, 'quantity' => 4]], $this->admin->id, 'PCL ghi chú');
        $stale = Livewire::test(StockTransfers::class)->assertSee('PCL-A')->assertSee('PCL ghi chú');

        Livewire::test(StockTransfers::class)->call('cancelTransfer', $transfer->id)->assertNotified('Đã hủy phiếu '.$transfer->code);
        $this->assertSame(StockTransferStatus::Canceled, $transfer->fresh()->status);
        $stale->call('completeTransfer', $transfer->id)->assertNotified('Chỉ phiếu nháp mới được hoàn tất chuyển kho.');
        $this->assertSame(6, $part->fresh()->stock_quantity);

        $done = app(StockTransferService::class)->createDraft($this->main, $this->second, [['part_id' => $part->id, 'quantity' => 4]], $this->admin->id);
        app(StockTransferService::class)->complete($done, $this->admin->id);
        Livewire::test(StockTransfers::class)->call('cancelTransfer', $done->id)->assertNotified('Chỉ hủy được phiếu nháp.');
    }

    public function test_receiving_branch_cost_is_averaged(): void
    {
        $source = $this->part('PCL-A', 10, $this->main, 100000);
        $dest = $this->part('PCL-A', 10, $this->second, 60000);
        $service = app(StockTransferService::class);
        $transfer = $service->complete($service->createDraft($this->main, $this->second, [['part_id' => $source->id, 'quantity' => 10]], $this->admin->id), $this->admin->id);

        $this->assertSame([20, 80000.0], [$dest->fresh()->stock_quantity, (float) $dest->fresh()->cost_price]);
        $this->assertSame(100000.0, (float) StockTransaction::query()->where('reference_id', $transfer->id)->where('transaction_type', StockTransactionType::TransferIn)->value('unit_price'));
    }

    public function test_changing_source_branch_clears_chosen_parts(): void
    {
        $part = $this->part('PCL-A', 6, $this->main);
        Livewire::test(StockTransfers::class)->set('lines.0.part_id', $part->id)->set('from_branch_id', $this->second->id)->assertSet('lines.0.part_id', null);
    }
}
