<?php

namespace Tests\Feature;

use App\Enums\StocktakeStatus;
use App\Enums\StockTransactionType;
use App\Filament\Resources\Stocktakes\Pages\EditStocktake;
use App\Filament\Resources\Stocktakes\Pages\ViewStocktake;
use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Models\Part;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kiểm kê: đếm dở, đếm lúc kho vẫn xuất nhập, nhiều người cùng đếm (PCL KK-C02, C03, C05 đến C10).
 */
class StocktakeCountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
        $this->inventory = app(InventoryService::class);
    }

    private function part(string $sku, int $stock = 10): Part
    {
        return $this->inventory->createPart([
            'sku' => $sku, 'name' => 'PCL '.$sku, 'unit' => 'cái', 'cost_price' => 50000, 'selling_price' => 80000,
            'stock_quantity' => $stock, 'min_stock_alert' => 0,
        ], $this->admin->id);
    }

    private function stocktake(Part ...$parts): Stocktake
    {
        return $this->inventory->createStocktake($this->admin->id, 'PCL', array_map(fn (Part $part): int => $part->id, $parts));
    }

    private function item(Stocktake $stocktake, Part $part): StocktakeItem
    {
        return $stocktake->items()->where('part_id', $part->id)->firstOrFail();
    }

    private function editPage(Stocktake $stocktake): Testable
    {
        return Livewire::test(EditStocktake::class, ['record' => $stocktake->id]);
    }

    private function enter(Testable $page, Stocktake $stocktake, Part $part, mixed $value): Testable
    {
        return $page->set('data.items.record-'.$this->item($stocktake, $part)->id.'.counted_quantity', $value);
    }

    public function test_partial_count_is_saved_and_blank_is_not_zero(): void
    {
        [$a, $b, $c] = [$this->part('PCL-A'), $this->part('PCL-B', 3), $this->part('PCL-C')];
        $stocktake = $this->stocktake($a, $b, $c);
        $page = $this->editPage($stocktake);
        $this->enter($page, $stocktake, $a, '8');
        $this->enter($page, $stocktake, $b, '0')->call('save')->assertHasNoFormErrors();

        $this->assertSame(8, $this->item($stocktake, $a)->counted_quantity);
        $this->assertSame(0, $this->item($stocktake, $b)->counted_quantity);
        $this->assertNull($this->item($stocktake, $c)->counted_quantity);

        $this->editPage($stocktake)->callAction('applyStocktake')->assertNotified('Còn 1 mã chưa nhập số đếm thực tế: PCL-C.');
        $this->assertSame(10, $a->fresh()->stock_quantity);
    }

    public function test_count_must_be_a_reasonable_whole_number(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);

        foreach (['-1', '2.5', '99999999999999999999'] as $value) {
            $this->enter($this->editPage($stocktake), $stocktake, $part, $value)->call('save')
                ->assertHasFormErrors(['items.record-'.$this->item($stocktake, $part)->id.'.counted_quantity']);
            $this->assertNull($this->item($stocktake, $part)->counted_quantity);
        }
    }

    public function test_stock_moved_between_counting_and_applying_is_kept(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);
        $page = $this->editPage($stocktake);
        $this->enter($page, $stocktake, $part, '8')->call('save');
        app(PurchasingService::class)->receiveGoods(Supplier::query()->firstOrFail(), [['part_id' => $part->id, 'quantity' => 4, 'unit_cost' => 50000]], $this->admin->id);

        $this->inventory->applyStocktake($stocktake, $this->admin->id);

        $this->assertSame(12, $part->fresh()->stock_quantity);
        $this->assertSame(-2, (int) StockTransaction::query()->where('reference_id', $stocktake->id)->where('transaction_type', StockTransactionType::StocktakeAdjustment)->value('quantity'));
        $this->assertSame(12, (int) $part->stockTransactions()->sum('quantity'));
    }

    public function test_stock_moved_before_counting_is_taken_into_the_book_quantity(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);
        app(PurchasingService::class)->receiveGoods(Supplier::query()->firstOrFail(), [['part_id' => $part->id, 'quantity' => 4, 'unit_cost' => 50000]], $this->admin->id);
        $page = $this->editPage($stocktake);
        $this->enter($page, $stocktake, $part, '14')->call('save');

        $this->assertSame([14, 0], [$this->item($stocktake, $part)->system_quantity, $this->item($stocktake, $part)->difference]);
        $this->inventory->applyStocktake($stocktake, $this->admin->id);
        $this->assertSame(14, $part->fresh()->stock_quantity);
    }

    public function test_same_loss_counted_twice_is_deducted_once(): void
    {
        $part = $this->part('PCL-A');
        [$first, $second, $third] = [$this->stocktake($part), $this->stocktake($part), $this->stocktake($part)];
        foreach ([$first, $second, $third] as $stocktake) {
            $this->item($stocktake, $part)->update(['counted_quantity' => 8]);
        }

        $this->inventory->applyStocktake($first, $this->admin->id);
        $this->inventory->applyStocktake($second, $this->admin->id);
        $this->assertSame(8, $part->fresh()->stock_quantity);

        // Chỉnh tồn tay ở phiếu phụ tùng cũng là sửa sổ, không phải hàng ra vào.
        $this->inventory->adjustStock($part, 10, $this->admin->id, 'PCL tìm thấy 2 cái');
        $this->inventory->applyStocktake($third, $this->admin->id);
        $this->assertSame(8, $part->fresh()->stock_quantity);
    }

    public function test_apply_uses_numbers_on_screen_even_when_not_saved_yet(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);
        $this->item($stocktake, $part)->update(['counted_quantity' => 9]);

        $this->enter($this->editPage($stocktake), $stocktake, $part, '7')->callAction('applyStocktake');
        $this->assertSame(7, $part->fresh()->stock_quantity);
    }

    public function test_invalid_number_on_screen_stops_apply(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);
        $this->item($stocktake, $part)->update(['counted_quantity' => 9]);

        $this->enter($this->editPage($stocktake), $stocktake, $part, '-3')->mountAction('applyStocktake')->assertHasFormErrors();
        $this->assertSame(10, $part->fresh()->stock_quantity);
        $this->assertSame(StocktakeStatus::Draft, $stocktake->fresh()->status);
    }

    public function test_second_screen_is_told_when_stocktake_is_already_applied(): void
    {
        $part = $this->part('PCL-A');
        $stocktake = $this->stocktake($part);
        $this->item($stocktake, $part)->update(['counted_quantity' => 9]);
        $view = Livewire::test(ViewStocktake::class, ['record' => $stocktake->id])->mountAction('applyStocktake');
        $edit = $this->editPage($stocktake);
        $start = $this->editPage($stocktake);
        $this->inventory->applyStocktake($stocktake, $this->admin->id);

        $view->callMountedAction()->assertNotified('Phiếu ở trạng thái "Đã áp dụng" không áp dụng được.');
        $this->enter($edit, $stocktake, $part, '4')->call('save')
            ->assertNotified('Phiếu đã áp dụng ở máy khác, số vừa nhập không lưu.')
            ->assertRedirect(StocktakeResource::getUrl('view', ['record' => $stocktake]));
        $start->callAction('startCounting')->assertNotified('Chỉ phiếu nháp mới bắt đầu đếm được.');
        $this->assertSame(9, $part->fresh()->stock_quantity);
        $this->assertSame(9, $this->item($stocktake, $part)->counted_quantity);
    }

    public function test_two_people_counting_different_rows_keep_both_numbers(): void
    {
        [$a, $b] = [$this->part('PCL-A'), $this->part('PCL-B')];
        $stocktake = $this->stocktake($a, $b);
        $first = $this->editPage($stocktake);
        $second = $this->editPage($stocktake);
        $this->enter($first, $stocktake, $a, '9')->call('save');
        $this->enter($second, $stocktake, $b, '11')->call('save')
            ->assertSet('data.items.record-'.$this->item($stocktake, $a)->id.'.counted_quantity', 9);

        $this->assertSame(9, $this->item($stocktake, $a)->counted_quantity);
        $this->assertSame(11, $this->item($stocktake, $b)->counted_quantity);
    }
}
