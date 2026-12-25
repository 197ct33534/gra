<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_cannot_run_without_explicit_demo_mode_or_with_live_integrations(): void
    {
        config(['garage.preview' => true, 'garage.demo_activity' => false]);
        $this->artisan('garage:demo-activity')->assertFailed();
        config(['garage.preview' => false, 'garage.demo_activity' => true]);
        $this->artisan('garage:demo-activity')->assertFailed();
        config(['garage.preview' => true, 'garage.webhooks.delivered_url' => 'https://example.test']);
        $this->artisan('garage:demo-activity')->assertFailed();
        $this->assertDatabaseCount('demo_activity_state', 0);
    }

    public function test_sparse_server_preserves_existing_admin_and_builds_missing_catalog(): void
    {
        config(['garage.preview' => false, 'garage.demo_activity' => true, 'garage.webhooks.delivered_url' => null,
            'garage.messaging.driver' => 'log', 'garage.einvoice.driver' => 'log']);
        $admin = User::factory()->create(['role' => 'admin']);
        $before = $admin->getRawOriginal('password');
        $this->artisan('garage:demo-activity')->assertFailed();
        $this->artisan('garage:demo-activity --initialize')->assertSuccessful();
        $this->artisan('garage:demo-activity')->assertSuccessful();
        $this->assertSame($before, $admin->refresh()->getRawOriginal('password'));
        $this->assertEquals(1, User::where('role', 'admin')->count());
        $this->assertDatabaseCount('customers', 300);
        $this->assertDatabaseCount('vehicles', 350);
        $this->assertDatabaseCount('parts', 150);
        $this->assertDatabaseCount('services', 9);
        $this->assertGreaterThanOrEqual(500, WorkOrder::count());
        $this->assertTrue(WorkOrder::where('needs_restock', true)->exists());
        $this->actingAs($admin)->get('/admin/workshop-board')->assertOk();
    }

    public function test_adds_history_once_and_only_processes_untouched_demo_bookings_when_due(): void
    {
        Http::preventStrayRequests();
        config(['garage.preview' => false, 'garage.demo_activity' => true, 'garage.webhooks.delivered_url' => null,
            'garage.messaging.driver' => 'log', 'garage.einvoice.driver' => 'log']);
        $this->travelTo(Carbon::parse('2026-12-31 10:00', 'Asia/Ho_Chi_Minh')->utc());
        $this->seed(DatabaseSeeder::class);
        $before = WorkOrder::orderBy('id')->pluck('status', 'id');
        $broadcast = config('broadcasting.default');
        $this->artisan('garage:demo-activity --initialize')->assertSuccessful();
        $this->assertSame($broadcast, config('broadcasting.default'));
        $this->assertEquals($before, WorkOrder::whereIn('id', $before->keys())->orderBy('id')->pluck('status', 'id'));
        foreach (['customers' => 300, 'vehicles' => 350, 'work_orders' => 500, 'invoices' => 400, 'parts' => 150,
            'appointments' => 60, 'operating_expenses' => 90, 'purchase_orders' => 40] as $table => $min) {
            $this->assertGreaterThanOrEqual($min, DB::table($table)->count(), $table);
        }
        $this->assertSame(20, WorkOrder::where('status', '!=', WorkOrderStatus::Delivered)->count());
        $this->assertFalse(Invoice::where('created_at', '>', now())->exists());
        $invoices = Invoice::count();
        $bookings = Appointment::count();
        $this->artisan('garage:demo-activity')->assertSuccessful();
        $this->assertDatabaseCount('invoices', $invoices);
        $this->assertDatabaseCount('appointments', $bookings);

        $scheduled = Appointment::where('status', AppointmentStatus::Scheduled)
            ->whereHas('customer', fn ($query) => $query->where('phone', 'like', '000700%'))
            ->orderBy('scheduled_start')->get();
        $scheduled[0]->update(['status' => AppointmentStatus::Canceled]);
        $scheduled[1]->update(['customer_request' => 'Khách sửa lịch tại quầy']);
        $this->travel(1)->days();
        $this->artisan('garage:demo-activity')->assertSuccessful();
        $this->assertDatabaseCount('invoices', $invoices + 2);
        $this->assertDatabaseCount('appointments', $bookings + 4);
        $this->assertNull($scheduled[0]->refresh()->work_order_id);
        $this->assertNull($scheduled[1]->refresh()->work_order_id);
        $this->assertSame(WorkOrderStatus::Delivered, $scheduled[2]->refresh()->workOrder->status);
        $this->travel(7)->days();
        $this->artisan('garage:demo-activity')->assertSuccessful();
        $this->assertDatabaseCount('invoices', $invoices + 30);
        $this->assertDatabaseCount('appointments', $bookings + 32);
        $stock = DB::table('stock_transactions')->selectRaw('part_id, SUM(quantity) AS qty')->groupBy('part_id')->pluck('qty', 'part_id');
        foreach (Part::where('sku', 'like', 'DEMO-%')->get() as $part) {
            $this->assertSame($part->stock_quantity, (int) $stock[$part->id]);
            $this->assertGreaterThanOrEqual(0, $part->availableQuantity());
        }
        $this->actingAs(User::where('email', 'admin@gara.vn')->firstOrFail());
        foreach (['/admin', '/admin/workshop-board', '/admin/work-orders', '/admin/invoices', '/admin/technician-payroll'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
