<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Filament\Pages\TechnicianTimeClock;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\QuickReceptionService;
use App\Services\TimeClockService;
use App\Services\WorkOrderService;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Chấm công: các tình huống dễ sai tìm ra khi chạy PCL (CC-C05 đến C10).
 */
class TimeClockGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $advisor;

    private User $technician;

    private TimeClockService $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo($this->local('2026-12-28 16:30'));
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->technician = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        TechnicianTimeLog::query()->delete();
        $this->clock = app(TimeClockService::class);
    }

    private function local(string $time): Carbon
    {
        return Carbon::parse($time, 'Asia/Ho_Chi_Minh')->utc();
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $reception
     */
    private function order(string $plate, array $line = [], array $reception = []): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => $plate, 'phone' => '0912950101', 'reception_odo' => 10000, ...$reception], $this->advisor->id);
        $this->line($order, $line);
        app(WorkOrderService::class)->recalculateTotals($order);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function line(WorkOrder $order, array $line = []): WorkOrderItem
    {
        return $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 100000, 'technician_id' => $this->technician->id, ...$line]);
    }

    public function test_late_cars_first_and_cars_without_a_promised_time_last(): void
    {
        $none = $this->order('95P-001.01');
        $soon = $this->order('95P-001.02', reception: ['promised_at' => now()->addHours(3)]);
        $late = $this->order('95P-001.03', reception: ['promised_at' => now()->subHours(2)]);

        $codes = $this->clock->availableOrdersFor($this->technician)->pluck('code')->all();
        $this->assertSame([$late->code, $soon->code, $none->code], array_values(array_intersect($codes, [$none->code, $soon->code, $late->code])));
    }

    public function test_only_work_the_customer_agreed_to_can_be_clocked(): void
    {
        $declined = $this->order('95P-001.04', ['technician_id' => User::query()->where('email', 'tech2@gara.vn')->value('id')]);
        $declinedLine = $this->line($declined, ['is_approved' => false]);
        $order = $this->order('95P-001.05');
        $pending = $this->line($order, ['revision_no' => 2]);

        $available = $this->clock->availableOrdersFor($this->technician);
        $this->assertFalse($available->contains($declined));
        $this->assertTrue($available->contains($order));

        foreach ([[$declined, $declinedLine], [$order, $pending]] as [$target, $line]) {
            try {
                $this->clock->start($this->technician, $target, $line->id);
                $this->fail('Khách chưa đồng ý thì không được chấm công.');
            } catch (DomainException $exception) {
                $this->assertStringContainsString('khách chưa đồng ý', $exception->getMessage());
            }
        }

        Livewire::actingAs($this->technician)->test(TechnicianTimeClock::class)
            ->assertSee('Phát sinh, chờ khách duyệt')
            ->assertDontSee("startClock({$order->id}, {$pending->id})", false);
    }

    public function test_minutes_typed_by_the_advisor_are_kept(): void
    {
        $order = $this->order('95P-001.06', ['actual_minutes' => 90]);
        $this->clock->start($this->technician, $order, $order->items()->value('id'));
        $this->travel(5)->minutes();
        $this->clock->stop($this->technician);

        $this->assertSame(95, $order->items()->value('actual_minutes'));
    }

    public function test_delivery_stops_the_clock(): void
    {
        $order = $this->order('95P-001.07');
        $item = $order->items()->firstOrFail();
        $this->clock->start($this->technician, $order, $item->id);
        $this->travel(20)->minutes();

        app(WorkOrderService::class)->completeDelivery($order, $this->advisor->id);

        $log = TechnicianTimeLog::query()->where('work_order_id', $order->id)->firstOrFail();
        $this->assertSame(20, $log->minutes);
        $this->assertNotNull($log->ended_at);
        $this->assertSame(20, $item->refresh()->actual_minutes);
        $this->assertNull($this->clock->openLogFor($this->technician));
    }

    public function test_forgotten_session_waits_for_the_advisor(): void
    {
        $order = $this->order('95P-001.08');
        $item = $order->items()->firstOrFail();
        $log = $this->clock->start($this->technician, $order, $item->id);
        $this->travelTo($this->local('2026-12-29 07:30'));

        // Không cho dừng thẳng: phải khai giờ nghỉ.
        $page = Livewire::actingAs($this->technician)->test(TechnicianTimeClock::class)->assertSee('quên bấm dừng');
        $page->call('stopClock');
        $this->assertTrue($log->refresh()->isOpen());

        $page->callAction('declareStop', ['ended_at' => '2026-12-28 16:00:00'])->assertHasActionErrors(['ended_at']);
        $page = Livewire::actingAs($this->technician)->test(TechnicianTimeClock::class);
        $page->callAction('declareStop', ['ended_at' => '2026-12-28 17:30:00', 'note' => 'Hết giờ quên bấm'])->assertHasNoActionErrors();

        $log->refresh();
        $this->assertTrue($log->isPendingReview());
        $this->assertNull($log->minutes);
        $this->assertNull($item->refresh()->actual_minutes);
        $page->assertSee('Chờ duyệt');

        // Thợ không tự duyệt được.
        $page->assertActionHidden('reviewLog', ['log' => $log->id]);

        $review = Livewire::actingAs($this->advisor)->test(TechnicianTimeClock::class)->assertSee('Cần duyệt giờ');
        $review->callAction('reviewLog', ['ended_at' => '2026-12-28 17:45:00'], ['log' => $log->id])->assertHasNoActionErrors();

        $this->assertSame(75, $log->refresh()->minutes);
        $this->assertSame(75, $item->refresh()->actual_minutes);
        $this->assertSame(1, ActivityLog::query()->where('event', ActivityEvent::TimeLogReviewed)->count());
    }

    public function test_advisor_corrects_a_wrong_session_and_closes_a_running_one(): void
    {
        $order = $this->order('95P-001.09');
        $item = $order->items()->firstOrFail();
        $wrong = TechnicianTimeLog::query()->create(['technician_id' => $this->technician->id, 'work_order_id' => $order->id, 'work_order_item_id' => $item->id, 'started_at' => $this->local('2026-12-27 16:30'), 'ended_at' => $this->local('2026-12-28 12:23'), 'minutes' => 1193]);
        $item->update(['actual_minutes' => 1193 + 30]);
        $running = $this->clock->start($this->technician, $order, $item->id);
        $this->travelTo($this->local('2026-12-29 07:30'));

        $page = Livewire::actingAs($this->advisor)->test(TechnicianTimeClock::class);
        $page->callAction('reviewLog', ['ended_at' => '2026-12-27 17:30:00'], ['log' => $wrong->id]);
        $this->assertSame(60, $wrong->refresh()->minutes);
        $this->assertSame(90, $item->refresh()->actual_minutes);

        $page->callAction('reviewLog', ['ended_at' => '2026-12-28 17:00:00'], ['log' => $running->id]);
        $this->assertSame(30, $running->refresh()->minutes);
        $this->assertSame(120, $item->refresh()->actual_minutes);
    }

    public function test_query_count_does_not_grow_with_the_number_of_sessions(): void
    {
        $order = $this->order('95P-001.11');
        $add = fn (int $count) => collect(range(1, $count))->each(fn (int $i) => TechnicianTimeLog::query()->create(['technician_id' => $this->technician->id, 'work_order_id' => $order->id, 'started_at' => now()->subHours($i + 1), 'ended_at' => now()->subHours($i), 'minutes' => 60]));
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->advisor)->test(TechnicianTimeClock::class);

            return count(DB::getQueryLog());
        };
        $add(2);
        $few = $queries();
        $add(15);

        $this->assertLessThanOrEqual($few + 2, $queries());
    }

    public function test_long_session_on_a_delivered_car_waits_for_review(): void
    {
        $order = $this->order('95P-001.10');
        $log = $this->clock->start($this->technician, $order);
        $this->travelTo($this->local('2026-12-29 09:00'));

        app(WorkOrderService::class)->completeDelivery($order, $this->advisor->id);

        $this->assertTrue($log->refresh()->isPendingReview());
        Livewire::actingAs($this->technician)->test(TechnicianTimeClock::class)->call('stopClock');
        Notification::assertNotified('Không có phiên chấm công đang mở.');
    }
}
