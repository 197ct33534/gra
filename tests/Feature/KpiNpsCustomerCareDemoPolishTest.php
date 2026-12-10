<?php

namespace Tests\Feature;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\AdvisorKpi;
use App\Filament\Pages\CustomerCare;
use App\Filament\Pages\NpsReport;
use App\Filament\Pages\StockTransfers;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Filament\Resources\CustomerMessages\CustomerMessageResource;
use App\Filament\Resources\FleetContracts\FleetContractResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\Stocktakes\StocktakeResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\MessagingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class KpiNpsCustomerCareDemoPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00', 'Asia/Ho_Chi_Minh'));
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_advisor_kpi_shows_quoted_and_delivered_labels_and_exports_excel(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(AdvisorKpi::class)
            ->assertSee('Đã báo giá')
            ->assertSee('Đã bàn giao')
            ->call('exportExcel')
            ->assertFileDownloaded('kpi-co-van-2026-10.xlsx');
    }

    public function test_nps_report_shows_six_month_trend_cross_month_details_and_exports_excel(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        // Xe bàn giao tháng trước (09/2026) nhưng khách phản hồi trong tháng hiện tại (10/2026).
        $order = WorkOrder::query()->where('status', WorkOrderStatus::Delivered)->firstOrFail();
        $order->update([
            'delivered_at' => Carbon::parse('2026-09-28 16:00:00', 'Asia/Ho_Chi_Minh')->utc(),
            'feedback_score' => 5,
            'feedback_comment' => 'Phản hồi tháng 10 cho xe giao tháng 9',
            'feedback_at' => Carbon::parse('2026-10-03 09:30:00', 'Asia/Ho_Chi_Minh')->utc(),
        ]);

        $component = Livewire::test(NpsReport::class)
            ->assertSee('Xu hướng NPS 6 tháng gần nhất')
            ->assertSee('Phản hồi tháng 10 cho xe giao tháng 9')
            ->assertSee('Giao tháng trước');

        $trend = $component->instance()->getTrend();
        $this->assertCount(6, $trend);
        $this->assertSame('2026-10', $trend[5]['month']);

        $component->call('exportExcel')
            ->assertFileDownloaded('bao-cao-nps-2026-10.xlsx');
    }

    public function test_customer_care_merges_messages_shows_full_pending_count_and_deduplicates_status_updates(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $this->assertFalse(CustomerMessageResource::shouldRegisterNavigation());

        $customer = Customer::query()->firstOrFail();
        $order = WorkOrder::query()->where('code', 'RO-20261019-002')->firstOrFail();

        // Tạo 35 tin nhắn (15 pending, 20 sent) để kiểm tra bộ đếm và danh sách không bị cắt ở 30 tin.
        for ($i = 1; $i <= 20; $i++) {
            CustomerMessage::query()->create([
                'customer_id' => $customer->id,
                'vehicle_id' => $order->vehicle_id,
                'type' => CustomerMessageType::StatusUpdate,
                'channel' => 'zalo',
                'phone' => '0901234567',
                'body' => "Tin đã gửi #{$i}",
                'status' => CustomerMessageStatus::Sent,
                'scheduled_at' => now()->subMinutes(40 + $i),
            ]);
        }

        for ($i = 1; $i <= 15; $i++) {
            CustomerMessage::query()->create([
                'customer_id' => $customer->id,
                'vehicle_id' => $order->vehicle_id,
                'type' => CustomerMessageType::MaintenanceReminder,
                'channel' => 'zalo',
                'phone' => '0901234567',
                'body' => "Tin chờ gửi #{$i}",
                'status' => CustomerMessageStatus::Pending,
                'scheduled_at' => now()->subMinutes($i),
            ]);
        }

        $component = Livewire::test(CustomerCare::class)
            ->assertSee('Chờ gửi (15)')
            ->assertSee('Đã gửi (20)')
            ->call('setStatusFilter', 'pending')
            ->assertSee('Tin chờ gửi #1')
            ->assertSee('Tin chờ gửi #15');

        $this->assertSame(15, $component->instance()->getMessages()->total());

        // Kiểm tra chống trùng tin nhắn khi gọi queueStatusUpdate lặp lại nhanh.
        $customer->update(['messaging_opt_in' => true]);
        $order->update(['status' => WorkOrderStatus::InProgress]);
        $before = CustomerMessage::query()
            ->where('work_order_id', $order->id)
            ->where('type', CustomerMessageType::StatusUpdate)
            ->count();

        app(MessagingService::class)->queueStatusUpdate($order->fresh());
        $after = CustomerMessage::query()
            ->where('work_order_id', $order->id)
            ->where('type', CustomerMessageType::StatusUpdate)
            ->count();

        $this->assertSame($before, $after);
    }

    public function test_demo_preview_hides_unused_modules_and_keeps_purchase_orders(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        config(['garage.preview' => true]);
        Branch::query()->create(['code' => 'CN2', 'name' => 'Chi nhánh 2', 'is_active' => true]);

        $this->assertFalse(FleetContractResource::shouldRegisterNavigation());
        $this->assertFalse(StocktakeResource::shouldRegisterNavigation());
        $this->assertFalse(CreditNoteResource::shouldRegisterNavigation());
        $this->assertFalse(StockTransfers::shouldRegisterNavigation());
        $this->assertTrue(PurchaseOrderResource::shouldRegisterNavigation());
    }
}
