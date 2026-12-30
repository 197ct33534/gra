<?php

namespace Tests\Feature;

use App\Enums\WarrantyCardStatus;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Filament\Resources\WarrantyCards\Pages\ListWarrantyCards;
use App\Filament\Resources\WarrantyCards\Pages\ViewWarrantyCard;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Support\ProtectedDelete;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\WarrantyService;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Thẻ bảo hành: hết hạn, tiếp nhận bảo hành, lập nhầm (PCL TBH-C01 đến C09, C11, C12).
 */
class WarrantyCardGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private User $advisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelToLocal('2026-12-29 10:00');
        $this->seed();
        WarrantyCard::query()->delete();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->advisor);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function travelToLocal(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, self::TZ)->utc());
    }

    /**
     * Giao một xe thay má phanh vào lúc $local, trả về thẻ của phụ tùng.
     */
    private function deliveredCard(string $local, int $number = 1, WorkOrderItemType $type = WorkOrderItemType::Part): WarrantyCard
    {
        $this->travelToLocal($local);
        $vehicle = Customer::query()->create(['name' => 'PCL Bảo hành '.$number, 'phone' => '091288020'.$number, 'customer_type' => 'individual'])
            ->vehicles()->create(['license_plate' => '88W-002.0'.$number, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 10000]);
        $order = WorkOrder::query()->create(['code' => 'RO-TBH-'.$number, 'vehicle_id' => $vehicle->id, 'service_advisor_id' => $this->advisor->id, 'reception_odo' => 10000, 'status' => WorkOrderStatus::Reception, 'vat_rate' => 8]);
        $part = Part::query()->where('selling_price', '>', 0)->firstOrFail();
        $part->update(['warranty_months' => 6, 'warranty_km' => 10000]);
        $service = Service::query()->firstOrFail();
        $service->update(['warranty_months' => 3, 'warranty_km' => null]);

        foreach ([[WorkOrderItemType::Part, $part->id, $part->selling_price], [WorkOrderItemType::Service, $service->id, $service->labor_cost]] as [$itemType, $id, $price]) {
            WorkOrderItem::query()->create(['work_order_id' => $order->id, 'item_type' => $itemType, 'item_id' => $id, 'quantity' => 1, 'unit_price' => $price]);
        }

        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);
        $this->travelToLocal('2026-12-29 10:00');

        return WarrantyCard::query()->where('work_order_id', $order->id)->where('item_type', $type)->firstOrFail();
    }

    public function test_card_dates_follow_the_local_delivery_day_and_real_month_length(): void
    {
        $card = $this->deliveredCard('2026-11-30 01:00', 1, WorkOrderItemType::Service);

        $this->assertSame('2026-11-30', $card->starts_at->toDateString());
        $this->assertSame('2027-02-28', $card->ends_at->toDateString());
    }

    public function test_card_is_valid_through_its_last_local_day_and_then_shown_as_expired(): void
    {
        $card = $this->deliveredCard('2026-06-28 16:00');
        $this->assertSame('2026-12-28', $card->ends_at->toDateString());

        // 23:30 ngày cuối còn hạn; 00:30 hôm sau (UTC vẫn là ngày cũ) thì hết.
        $this->travelToLocal('2026-12-28 23:30');
        $this->assertTrue($card->isValidAt());
        $this->travelToLocal('2026-12-29 00:30');
        $this->assertFalse($card->isValidAt());
        $this->assertSame(WarrantyCardStatus::Expired, $card->currentStatus());

        Livewire::test(ListWarrantyCards::class)
            ->assertTableColumnStateSet('status', WarrantyCardStatus::Expired, $card)
            ->assertTableActionHidden('openClaim', $card)
            ->filterTable('status', 'active')->assertCanNotSeeTableRecords([$card])
            ->filterTable('status', 'expired')->assertCanSeeTableRecords([$card]);
    }

    public function test_card_past_its_km_limit_is_expired_but_labour_card_is_not(): void
    {
        $part = $this->deliveredCard('2026-12-01 16:00');
        $labour = WarrantyCard::query()->where('work_order_id', $part->work_order_id)->whereKeyNot($part->id)->sole();
        $part->vehicle->update(['current_odo' => 25000]);

        Livewire::test(ListWarrantyCards::class)
            ->assertTableColumnStateSet('status', WarrantyCardStatus::Expired, $part->fresh())
            ->assertTableColumnStateSet('status', WarrantyCardStatus::Active, $labour->fresh())
            ->filterTable('status', 'active')->assertCanSeeTableRecords([$labour])->assertCanNotSeeTableRecords([$part]);
    }

    public function test_claim_needs_a_believable_odometer_reading(): void
    {
        $card = $this->deliveredCard('2026-12-01 16:00');
        $service = app(WarrantyService::class);

        foreach ([9000 => 'nhỏ hơn ODO lần trước (10.000 km)', 20001 => 'quá 20.000 km'] as $odo => $message) {
            try {
                $service->openClaim($card, $this->advisor->id, 'PCL', $odo);
                $this->fail('Số km '.$odo.' phải bị chặn.');
            } catch (DomainException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }

        Livewire::test(ListWarrantyCards::class)
            ->callTableAction('openClaim', $card, ['symptom' => 'PCL', 'reception_odo' => null])
            ->assertHasTableActionErrors(['reception_odo']);

        $this->assertSame(20000, $service->openClaim($card, $this->advisor->id, 'PCL', 20000)->reception_odo);
    }

    public function test_second_person_is_told_when_the_card_was_just_used(): void
    {
        $card = $this->deliveredCard('2026-12-01 16:00');
        $page = Livewire::test(ListWarrantyCards::class)->mountTableAction('openClaim', $card)->setTableActionData(['symptom' => 'PCL', 'reception_odo' => 12000]);
        app(WarrantyService::class)->openClaim($card, $this->admin->id, 'PCL', 11000);

        $page->callMountedTableAction()->assertNotified('Thẻ bảo hành '.$card->code.' đã được bảo hành ở lệnh '.$card->claims()->sole()->workOrder->code.'.');
        $this->assertSame(1, WorkOrder::query()->where('warranty_card_id', $card->id)->count());
    }

    public function test_deleting_a_mistaken_redo_order_gives_the_card_back(): void
    {
        $card = $this->deliveredCard('2026-12-01 16:00');
        $order = app(WarrantyService::class)->openClaim($card, $this->advisor->id, 'PCL', 12000);

        $this->assertTrue(ProtectedDelete::delete($order));
        $this->assertSame(WarrantyCardStatus::Active, $card->fresh()->status);
        $this->assertSame(0, $card->claims()->count());

        // Lệnh làm lại đã giao xe thì không xóa được; khách dùng tiếp thẻ tới hết hạn cũ.
        $again = app(WarrantyService::class)->openClaim($card->fresh(), $this->advisor->id, 'PCL', 12000);
        app(WorkOrderService::class)->approveWorkOrder($again, $this->admin->id);
        app(WorkOrderService::class)->completeDelivery($again, $this->admin->id);
        $this->assertFalse(ProtectedDelete::delete($again));
        $this->assertSame(WarrantyCardStatus::Active, $card->fresh()->status);
        $this->assertSame(1, $card->claims()->count());
    }

    public function test_advisor_can_assign_a_technician_on_the_free_redo_order(): void
    {
        $card = $this->deliveredCard('2026-12-01 16:00');
        $order = app(WarrantyService::class)->openClaim($card, $this->advisor->id, 'PCL', 12000);
        $this->assertSame(WorkOrderType::WarrantyRedo, $order->order_type);
        $technician = User::query()->technicians()->firstOrFail();
        $key = 'record-'.$order->items->sole()->id;

        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->set("data.items.{$key}.technician_id", $technician->id)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($technician->id, $order->items()->sole()->technician_id);

        // Đổi sang món khác thì giá 0 đ vẫn bị chặn như thường.
        $other = Part::query()->where('selling_price', '>', 0)->whereKeyNot($card->item_id)->firstOrFail();
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->set("data.items.{$key}.item_id", $other->id)->set("data.items.{$key}.unit_price", 0)
            ->call('save')->assertHasFormErrors(["items.{$key}.unit_price"]);
    }

    public function test_view_page_shows_redo_order_and_technician_cannot_open_the_printout(): void
    {
        $card = $this->deliveredCard('2026-12-01 16:00');
        $order = app(WarrantyService::class)->openClaim($card, $this->advisor->id, 'PCL phanh kêu', 12000);

        Livewire::test(ViewWarrantyCard::class, ['record' => $card->id])->assertSee($order->code)->assertSee('PCL phanh kêu')->assertSee('20.000');
        $this->get(route('warranty-cards.pdf', $card))->assertOk();
        $this->flushSession();
        $this->actingAs(User::query()->technicians()->firstOrFail())->get(route('warranty-cards.pdf', $card))->assertForbidden();
    }
}
