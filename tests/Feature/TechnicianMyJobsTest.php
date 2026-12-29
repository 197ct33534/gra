<?php

namespace Tests\Feature;

use App\Enums\WorkOrderStatus;
use App\Filament\Pages\TechnicianMyJobs;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Màn "Việc của tôi" của thợ (PCL VCT-C02, C03, C04, C05, C07, C08).
 */
class TechnicianMyJobsTest extends TestCase
{
    use RefreshDatabase;

    private User $advisor;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->technician = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $reception
     */
    private function order(string $plate, array $line = [], array $reception = [], bool $approve = true): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => $plate, 'phone' => '0912960101', 'reception_odo' => 10000, ...$reception], $this->advisor->id);
        $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 100000, 'technician_id' => $this->technician->id, ...$line]);
        app(WorkOrderService::class)->recalculateTotals($order);

        if ($approve) {
            app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
        }

        return $order->refresh();
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->technician)->test(TechnicianMyJobs::class);
    }

    private function card(Testable $page, WorkOrder $order): string
    {
        return Str::before(Str::after(html_entity_decode($page->html()), 'data-job="'.$order->code.'"'), 'data-job=');
    }

    public function test_part_line_tells_how_many_to_take(): void
    {
        $part = Part::query()->create(['sku' => 'PCL-NHOT', 'name' => 'PCL Nhớt', 'unit' => 'Lít', 'category_id' => Part::query()->value('category_id'), 'stock_quantity' => 10, 'cost_price' => 1000, 'selling_price' => 2000]);
        $order = $this->order('96P-001.01', ['item_type' => 'part', 'item_id' => $part->id, 'quantity' => 4]);

        $this->assertStringContainsString('PCL Nhớt × 4 Lít', $this->card($this->page(), $order));
    }

    public function test_car_whose_only_job_was_declined_is_not_listed(): void
    {
        $order = $this->order('96P-001.02', ['technician_id' => null]);
        $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 100000, 'technician_id' => $this->technician->id, 'is_approved' => false]);

        $this->page()->assertDontSee('96P-001.02');
    }

    public function test_work_the_customer_has_not_agreed_to_is_marked(): void
    {
        $order = $this->order('96P-001.03');
        $this->assertStringNotContainsString('chờ khách duyệt', $this->card($this->page(), $order));

        $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 100000, 'technician_id' => $this->technician->id, 'revision_no' => 2]);
        $this->assertSame(1, substr_count($this->card($this->page(), $order), 'Phát sinh, chờ khách duyệt'));

        app(WorkOrderService::class)->approveAddendum($order, $this->advisor->id);
        $this->assertStringNotContainsString('chờ khách duyệt', $this->card($this->page(), $order));

        $quoted = $this->order('96P-001.04', approve: false);
        $card = $this->card($this->page(), $quoted);
        $this->assertStringContainsString('Khách chưa duyệt báo giá', $card);
        $this->assertStringNotContainsString('moveJob', $card);
    }

    public function test_late_cars_come_before_cars_without_a_promised_time(): void
    {
        $none = $this->order('96P-001.05');
        $soon = $this->order('96P-001.06', reception: ['promised_at' => now()->addHours(3)]);
        $late = $this->order('96P-001.07', reception: ['promised_at' => now()->subHours(2)]);

        // Vừa duyệt hay đang sửa đều là việc phải làm, xếp chung theo giờ hẹn.
        $none->update(['status' => WorkOrderStatus::InProgress]);
        $this->page()->assertSeeInOrder([$late->code, $soon->code, $none->code]);
    }

    public function test_waiting_for_parts_shows_on_the_card(): void
    {
        $order = $this->order('96P-001.08');
        $page = $this->page()->call('moveJob', $order->id, 'waiting_parts');

        $this->assertTrue($order->refresh()->needs_restock);
        $this->assertStringContainsString('mj-waiting', $this->card($page, $order));
    }

    public function test_technician_starts_and_finishes_a_freshly_approved_order(): void
    {
        $order = $this->order('96P-001.09');
        $page = $this->page();
        $this->assertStringContainsString('Bắt đầu sửa', $this->card($page, $order));

        $page->call('moveJob', $order->id, 'in_progress');
        $this->assertSame(WorkOrderStatus::InProgress, $order->refresh()->status);
        $this->assertStringNotContainsString('Bắt đầu sửa', $this->card($page, $order));
        $page->call('moveJob', $order->id, 'qc');
        $this->assertSame(WorkOrderStatus::Qc, $order->refresh()->status);

        // Lệnh chưa duyệt thì gọi thẳng cũng không được.
        $quoted = $this->order('96P-001.10', approve: false);
        $this->page()->call('moveJob', $quoted->id, 'in_progress')->assertForbidden();
        $this->assertSame(WorkOrderStatus::Reception, $quoted->refresh()->status);
    }
}
