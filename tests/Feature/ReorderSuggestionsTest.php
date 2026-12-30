<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Pages\ReorderSuggestions;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasingService;
use App\Services\ReorderService;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Đề xuất nhập hàng: trừ hàng đang về, không đặt trùng, không lộ giá vốn (PCL DXN-C03, C04, C05, C06, C07, C09).
 */
class ReorderSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->supplier = Supplier::query()->firstOrFail();
        $this->actingAs($this->admin);
    }

    /** @param array<string, mixed> $data */
    private function part(string $sku, array $data = []): Part
    {
        return Part::query()->create($data + [
            'branch_id' => 1, 'sku' => $sku, 'name' => 'PCL '.$sku, 'unit' => 'cái', 'cost_price' => 50000, 'selling_price' => 80000,
            'stock_quantity' => 2, 'reserved_quantity' => 0, 'min_stock_alert' => 5,
        ]);
    }

    private function order(Part $part, int $quantity): PurchaseOrder
    {
        $order = PurchaseOrder::query()->create([
            'code' => app(PurchasingService::class)->nextPurchaseOrderCode(), 'supplier_id' => $this->supplier->id,
            'status' => PurchaseOrderStatus::Draft, 'created_by' => $this->admin->id,
        ]);
        $order->items()->create(['part_id' => $part->id, 'quantity_ordered' => $quantity, 'unit_cost' => 50000]);

        return $order;
    }

    /** @return array{suggest_qty: int, incoming: int} */
    private function row(Part $part): array
    {
        return app(ReorderService::class)->suggestions()->first(fn (array $row): bool => $row['part']->id === $part->id);
    }

    public function test_goods_on_the_way_are_deducted(): void
    {
        $part = $this->part('PCL-A', ['stock_quantity' => 1, 'min_stock_alert' => 10]);
        $this->assertSame(19, $this->row($part)['suggest_qty']);

        $purchasing = app(PurchasingService::class);
        $order = $purchasing->markOrdered($this->order($part, 10));
        $this->assertSame([9, 10], [$this->row($part)['suggest_qty'], $this->row($part)['incoming']]);

        $purchasing->receiveFromPurchaseOrder($order, $this->admin->id, [$order->items->first()->id => ['quantity' => 4]]);
        $this->assertSame([9, 6], [$this->row($part)['suggest_qty'], $this->row($part)['incoming']]);

        $draft = $this->order($part, 30);
        $this->assertSame([0, 36], [$this->row($part)['suggest_qty'], $this->row($part)['incoming']]);
        $purchasing->cancelPurchaseOrder($draft);
        $this->assertSame(9, $this->row($part)['suggest_qty']);
    }

    public function test_second_person_does_not_create_a_duplicate_order(): void
    {
        $part = $this->part('PCL-A');
        $first = Livewire::test(ReorderSuggestions::class)->set('supplier_id', $this->supplier->id)->set('selected', [(string) $part->id]);
        $second = Livewire::test(ReorderSuggestions::class)->set('supplier_id', $this->supplier->id)->set('selected', [(string) $part->id]);
        $count = PurchaseOrder::query()->count();

        $first->call('createDraftPo');
        $order = PurchaseOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(8.0, (float) $order->items()->sum('quantity_ordered'));

        $second->call('createDraftPo')->assertNoRedirect()->assertNotified('Phụ tùng đã chọn đã có trong đơn '.$order->code.', không cần đặt thêm.');
        $this->assertSame($count + 1, PurchaseOrder::query()->count());
    }

    public function test_clearing_the_supplier_does_not_break_the_page(): void
    {
        $part = $this->part('PCL-A');
        Livewire::test(ReorderSuggestions::class)->set('supplier_id', (string) $this->supplier->id)->set('supplier_id', '')->set('selected', [(string) $part->id])
            ->call('createDraftPo')->assertNotified('Chọn nhà cung cấp đang hợp tác.');
        Livewire::test(ReorderSuggestions::class)->set('supplier_id', (string) $this->supplier->id)
            ->call('createDraftPo')->assertNotified('Chọn ít nhất một phụ tùng để tạo đơn mua.');
    }

    public function test_part_without_cost_can_be_ordered(): void
    {
        $part = $this->part('PCL-A', ['cost_price' => 0]);
        $order = app(ReorderService::class)->createDraftPurchaseOrder($this->supplier, [['part_id' => $part->id, 'quantity' => 3]], $this->admin->id);

        $this->assertSame([1, 0.0], [$order->items()->count(), (float) $order->subtotal]);
    }

    public function test_advisor_does_not_see_cost(): void
    {
        $part = $this->part('PCL-A', ['cost_price' => 51234]);
        Livewire::test(ReorderSuggestions::class)->assertSee('51.234 đ');
        $this->actingAs(User::query()->where('email', 'sa@gara.vn')->firstOrFail());
        Livewire::test(ReorderSuggestions::class)->assertSee('PCL-A')->assertDontSee('51.234 đ')->assertDontSee('Giá vốn')
            ->set('supplier_id', $this->supplier->id)->set('selected', [(string) $part->id])->call('createDraftPo');
        app(NotificationMailbox::class)->flush();
        $body = collect(app(NotificationMailbox::class)->pull())->pluck('body')->implode(' ');
        $this->assertStringContainsString('Mở đơn mua', $body);
        $this->assertDoesNotMatchRegularExpression('/\d đ/u', $body);
    }
}
