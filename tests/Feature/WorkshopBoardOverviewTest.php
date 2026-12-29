<?php

namespace Tests\Feature;

use App\Enums\WorkOrderStatus;
use App\Filament\Pages\WorkshopBoard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\TimeClockService;
use App\Services\WorkshopBoardService;
use App\Support\WorkshopCard;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phần tổng quan của Bảng điều phối: sơ đồ cầu nâng, dải số liệu, nhãn giờ hẹn trên thẻ xe.
 */
class WorkshopBoardOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-25 03:00:00'); // 10:00 giờ Việt Nam
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_due_label_tells_how_much_time_is_left(): void
    {
        $label = fn (?Carbon $due): string => (new WorkshopCard($this->order(['promised_at' => $due])))->dueLabel();

        $this->assertSame('Còn 2 giờ 15 phút', $label(now()->addMinutes(135)));
        $this->assertSame('Còn 40 phút', $label(now()->addMinutes(40)));
        $this->assertSame('Trễ hẹn 1 giờ', $label(now()->subHour()));
        $this->assertSame('Trễ hẹn 2 ngày', $label(now()->subHours(50)));
        $this->assertSame('Hẹn 17:00 ngày mai', $label(Carbon::parse('2026-12-26 17:00', 'Asia/Ho_Chi_Minh')->utc()));
        $this->assertSame('Hẹn 09:00 28/12', $label(Carbon::parse('2026-12-28 09:00', 'Asia/Ho_Chi_Minh')->utc()));
        $this->assertSame('Chưa hẹn giờ', $label(null));
    }

    public function test_lift_map_lists_every_bay_and_flags_a_double_booking(): void
    {
        WorkOrder::query()->update(['lift_bay' => null]);
        $orders = WorkOrder::query()->where('status', '!=', WorkOrderStatus::Delivered)->take(2)->get();
        $orders->each->update(['lift_bay' => 'Cầu 2']);

        $lifts = WorkshopBoardService::liftMap(app(WorkshopBoardService::class)->board());

        $this->assertSame(config('garage.lift_bays'), array_keys($lifts));
        $this->assertCount(2, $lifts['Cầu 2']);
        $this->assertCount(0, $lifts['Cầu 1']);

        Livewire::actingAs($this->admin)->test(WorkshopBoard::class)
            ->assertSee('Trùng cầu')
            ->assertSee('Trống')
            ->assertSee('1/'.count(config('garage.lift_bays')));
    }

    public function test_putting_a_car_on_a_busy_lift_warns_and_names_both_cars(): void
    {
        WorkOrder::query()->update(['lift_bay' => null]);
        [$first, $second] = WorkOrder::query()->with('vehicle')->where('status', '!=', WorkOrderStatus::Delivered)->take(2)->get()->all();
        $first->update(['lift_bay' => 'Cầu 2']);

        $page = Livewire::actingAs($this->admin)->test(WorkshopBoard::class)->call('assignLift', $second->id, 'Cầu 2');

        Notification::assertNotified('Cầu 2 đang có '.$first->vehicle->license_plate);
        $this->assertSame('Cầu 2', $second->refresh()->lift_bay);
        $lift = Str::between(html_entity_decode($page->html()), 'wire:key="lift-Cầu 2"', '</button>');
        $this->assertStringContainsString($first->vehicle->license_plate, $lift);
        $this->assertStringContainsString($second->vehicle->license_plate, $lift);

        // Cầu trống, hoặc xếp lại đúng cầu đang đứng, thì chỉ báo như thường.
        $page->call('assignLift', $second->id, 'Cầu 3');
        Notification::assertNotified($second->code.' → Cầu 3');
    }

    public function test_only_car_cards_can_be_dropped_on_the_board(): void
    {
        $html = Livewire::actingAs($this->admin)->test(WorkshopBoard::class)->html();

        // Chữ, ảnh, tệp kéo từ nơi khác không mang dấu riêng của thẻ xe nên không được coi là số lệnh.
        $this->assertStringNotContainsString("getData('text/plain')", html_entity_decode($html));
        $this->assertStringContainsString('application/x-gara-order', $html);
    }

    public function test_card_names_the_technician_on_the_clock(): void
    {
        $technician = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $order = $this->order(['status' => WorkOrderStatus::InProgress]);
        app(TimeClockService::class)->start($technician, $order);

        $card = new WorkshopCard(app(WorkshopBoardService::class)->board()[WorkshopBoardService::columnFor($order)]->firstWhere('id', $order->id));

        $this->assertSame([$technician->name], $card->workingNames());
    }

    public function test_technician_does_not_see_the_value_of_work(): void
    {
        $technician = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();

        Livewire::actingAs($this->admin)->test(WorkshopBoard::class)->assertSee('Giá trị đang làm');
        Livewire::actingAs($technician)->test(WorkshopBoard::class)->assertDontSee('Giá trị đang làm');
    }

    public function test_query_count_does_not_grow_with_the_number_of_cars(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->admin)->test(WorkshopBoard::class);
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };
        $count();
        $before = $count();

        $source = WorkOrder::query()->has('items')->where('status', '!=', WorkOrderStatus::Delivered)->with('items')->firstOrFail();
        foreach (range(1, 6) as $i) {
            $vehicle = Vehicle::query()->create(['customer_id' => $source->vehicle->customer_id, 'license_plate' => "50A-00{$i}.11", 'brand' => 'Kia', 'model' => 'K3', 'current_odo' => 1000]);
            $copy = $source->replicate(['code', 'quote_token', 'status_token', 'feedback_token']);
            $copy->forceFill(['code' => "QA-{$i}", 'vehicle_id' => $vehicle->id])->saveQuietly();
            $source->items->each(fn ($item) => $item->replicate()->fill(['work_order_id' => $copy->id])->saveQuietly());
        }

        $this->assertSame($before, $count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes): WorkOrder
    {
        $order = WorkOrder::query()->where('status', '!=', WorkOrderStatus::Delivered)->firstOrFail();
        $order->update($attributes);

        return $order->refresh();
    }
}
