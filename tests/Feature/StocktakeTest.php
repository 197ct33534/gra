<?php

namespace Tests\Feature;

use App\Enums\StocktakeStatus;
use App\Enums\StockTransactionType;
use App\Filament\Resources\Parts\Pages\CreatePart;
use App\Filament\Resources\Stocktakes\Pages\EditStocktake;
use App\Filament\Resources\Stocktakes\Pages\ViewStocktake;
use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Models\Branch;
use App\Models\Part;
use App\Models\Stocktake;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StocktakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_count_form_preserves_part_and_snapshot_when_saving_counts(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $service = app(InventoryService::class);
        $stocktake = $service->createStocktake($admin->id);
        $service->startCounting($stocktake);
        $originalItems = $stocktake->items()->get();
        $this->assertNotEmpty($originalItems);
        $page = Livewire::test(EditStocktake::class, ['record' => $stocktake->id]);
        $rows = $page->get('data.items');
        foreach ($rows as $key => $row) {
            $rows[$key]['counted_quantity'] = $row['system_quantity'] + 1;
        }
        $page->set('data.items', $rows)->call('save')->assertHasNoFormErrors();
        foreach ($originalItems as $item) {
            $saved = $item->fresh();
            $this->assertSame($item->part_id, $saved->part_id);
            $this->assertSame($item->system_quantity, $saved->system_quantity);
            $this->assertSame($item->system_quantity + 1, $saved->counted_quantity);
        }
    }

    public function test_branch_defaults_and_sku_uniqueness_per_branch(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $other = Branch::create(['code' => 'QA-B', 'name' => 'Kho B', 'is_active' => true]);
        $data = [
            'sku' => 'QA-SKU', 'name' => 'Lọc', 'unit' => 'Cái',
            'category_id' => Part::firstOrFail()->category_id,
            'cost_price' => 50000, 'selling_price' => 80000, 'stock_quantity' => 10,
        ];
        $part = app(InventoryService::class)->createPart($data, $admin->id);
        $this->assertSame(Branch::defaultId(), $part->branch_id);
        Livewire::test(CreatePart::class)->fillForm($data)
            ->call('create')->assertHasFormErrors(['sku' => 'unique']);
        Livewire::test(CreatePart::class)->fillForm($data + ['branch_id' => $other->id])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('parts', ['sku' => 'QA-SKU', 'branch_id' => $other->id]);
    }

    public function test_applying_from_edit_page_leaves_the_locked_form(): void
    {
        $stocktake = $this->countedStocktake();

        Livewire::test(EditStocktake::class, ['record' => $stocktake->id])
            ->callAction('applyStocktake')
            ->assertRedirect(StocktakeResource::getUrl('view', ['record' => $stocktake]));

        $this->assertSame(StocktakeStatus::Applied, $stocktake->fresh()->status);
    }

    public function test_canceling_from_edit_page_leaves_the_locked_form(): void
    {
        $stocktake = $this->countedStocktake();

        Livewire::test(EditStocktake::class, ['record' => $stocktake->id])
            ->callAction('cancelStocktake')
            ->assertRedirect(StocktakeResource::getUrl('view', ['record' => $stocktake]));
    }

    public function test_start_counting_on_edit_page_hides_its_button_and_stays(): void
    {
        $stocktake = $this->countedStocktake();

        Livewire::test(EditStocktake::class, ['record' => $stocktake->id])
            ->callAction('startCounting')
            ->assertNoRedirect()
            ->assertActionHidden('startCounting')
            ->assertActionVisible('applyStocktake');
    }

    public function test_rejected_apply_stays_on_edit_page(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $stocktake = app(InventoryService::class)->createStocktake($admin->id);

        Livewire::test(EditStocktake::class, ['record' => $stocktake->id])
            ->callAction('applyStocktake')
            ->assertNoRedirect()
            ->assertActionVisible('applyStocktake');
    }

    public function test_view_page_shows_applied_state_immediately(): void
    {
        $stocktake = $this->countedStocktake();

        Livewire::test(ViewStocktake::class, ['record' => $stocktake->id])
            ->callAction('applyStocktake')
            ->assertSee(StocktakeStatus::Applied->getLabel())
            ->assertActionHidden('applyStocktake')
            ->assertActionHidden('cancelStocktake');
    }

    private function countedStocktake(): Stocktake
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $stocktake = app(InventoryService::class)->createStocktake($admin->id);
        foreach ($stocktake->items as $item) {
            $item->update(['counted_quantity' => $item->system_quantity]);
        }

        return $stocktake;
    }

    public function test_create_stocktake_snapshots_all_parts(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $partsCount = Part::query()->count();

        $stocktake = app(InventoryService::class)->createStocktake($admin->id, 'Kiểm kê cuối tháng');

        $this->assertSame(StocktakeStatus::Draft, $stocktake->status);
        $this->assertSame($partsCount, $stocktake->items()->count());
        $this->assertStringStartsWith('KK-', $stocktake->code);
    }

    public function test_apply_stocktake_adjusts_stock_and_ledger(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $service = app(InventoryService::class);
        $oil = Part::query()->where('sku', 'CAST-5W30')->firstOrFail();
        $before = (int) $oil->stock_quantity;

        $stocktake = $service->createStocktake($admin->id);
        $service->startCounting($stocktake);

        foreach ($stocktake->items as $item) {
            $counted = (int) $item->system_quantity;
            if ((int) $item->part_id === (int) $oil->id) {
                $counted = $before - 3;
            }
            $item->update(['counted_quantity' => $counted]);
        }

        $applied = $service->applyStocktake($stocktake->fresh(['items']), $admin->id);
        $oil->refresh();

        $this->assertSame(StocktakeStatus::Applied, $applied->status);
        $this->assertSame($before - 3, (int) $oil->stock_quantity);

        $tx = StockTransaction::query()
            ->where('part_id', $oil->id)
            ->where('transaction_type', StockTransactionType::StocktakeAdjustment)
            ->where('reference_id', $applied->id)
            ->first();

        $this->assertNotNull($tx);
        $this->assertSame(-3, (int) $tx->quantity);
        $this->assertEqualsWithDelta(-3 * (float) $oil->cost_price, $applied->varianceValue(), 0.01);
    }

    public function test_cannot_apply_with_uncounted_lines(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $service = app(InventoryService::class);
        $stocktake = $service->createStocktake($admin->id);

        $this->expectException(DomainException::class);
        $service->applyStocktake($stocktake, $admin->id);
    }

    public function test_cannot_apply_twice(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $service = app(InventoryService::class);
        $stocktake = $service->createStocktake($admin->id);

        foreach ($stocktake->items as $item) {
            $item->update(['counted_quantity' => $item->system_quantity]);
        }

        $service->applyStocktake($stocktake->fresh(['items']), $admin->id);

        $this->expectException(DomainException::class);
        $service->applyStocktake($stocktake->fresh(), $admin->id);
    }

    public function test_stocktake_pages_are_admin_create_only(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $tech = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();

        $this->assertTrue($admin->can('viewAny', Stocktake::class));
        $this->assertTrue($admin->can('create', Stocktake::class));
        $this->assertTrue($advisor->can('viewAny', Stocktake::class));
        $this->assertFalse($advisor->can('create', Stocktake::class));
        $this->assertFalse($tech->can('viewAny', Stocktake::class));

        $this->actingAs($admin);
        $this->get('/admin/stocktakes')->assertOk();
        $this->get('/admin/stocktakes/create')->assertOk();
    }

    public function test_advisor_can_list_stocktakes_but_not_create(): void
    {
        $this->seed();

        $advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($advisor);
        $this->get('/admin/stocktakes')->assertOk();
        $this->get('/admin/stocktakes/create')->assertForbidden();
    }

    public function test_technician_cannot_open_stocktakes(): void
    {
        $this->seed();

        $tech = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $this->actingAs($tech);
        $this->get('/admin/stocktakes')->assertForbidden();
    }
}
