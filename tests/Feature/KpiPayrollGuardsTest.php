<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\AdvisorKpi;
use App\Filament\Pages\TechnicianPayroll;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TechnicianPayAdjustment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AdvisorKpiService;
use App\Services\CreditNoteService;
use App\Services\PayrollService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * KPI cố vấn và lương khoán theo tháng (PCL KPI-C02, C03, C06; LK-C03, C05, C06, C08, C10).
 */
class KpiPayrollGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private User $advisor;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00', self::TZ)->utc());
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->technician = User::factory()->create(['name' => 'PCL Thợ', 'role' => UserRole::Technician, 'commission_rate' => 30]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function deliver(string $local, int $price, int $number = 1): WorkOrder
    {
        $at = Carbon::parse($local, self::TZ)->utc();
        Carbon::setTestNow($at->copy()->subHours(2));
        $vehicle = Customer::query()->create(['name' => 'PCL', 'phone' => '091288040'.$number, 'customer_type' => 'individual'])
            ->vehicles()->create(['license_plate' => '88K-004.0'.$number, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 10000]);
        $order = WorkOrder::query()->create(['code' => 'RO-KPI-'.$number, 'vehicle_id' => $vehicle->id, 'service_advisor_id' => $this->advisor->id, 'reception_odo' => 10000, 'status' => WorkOrderStatus::Reception, 'vat_rate' => 0]);
        $service = Service::query()->firstOrFail();
        $service->update(['technician_payout' => null]);
        WorkOrderItem::query()->create(['work_order_id' => $order->id, 'item_type' => WorkOrderItemType::Service, 'item_id' => $service->id, 'quantity' => 1, 'unit_price' => $price, 'technician_id' => $this->technician->id]);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, $price);
        Carbon::setTestNow($at);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00', self::TZ)->utc());

        return $order;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function kpi(string $month): ?array
    {
        return collect(app(AdvisorKpiService::class)->monthly($month))->firstWhere('advisor.id', $this->advisor->id);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pay(string $month): ?array
    {
        return collect(app(PayrollService::class)->technicianSummary($month))->firstWhere('technician.id', $this->technician->id);
    }

    public function test_month_is_the_local_month_of_delivery(): void
    {
        $this->deliver('2026-10-31 23:30', 500000);
        $this->deliver('2026-11-01 00:30', 300000, 2);

        $this->assertSame(500000.0 + $this->demoRevenue('2026-10'), $this->kpi('2026-10')['revenue']);
        $this->assertSame(300000.0 + $this->demoRevenue('2026-11'), $this->kpi('2026-11')['revenue']);
        $this->assertSame([150000.0, 90000.0], [$this->pay('2026-10')['payout'], $this->pay('2026-11')['payout']]);
    }

    private function demoRevenue(string $month): float
    {
        ['start' => $start, 'end' => $end] = PayrollService::monthRange($month);

        return (float) WorkOrder::query()->where('service_advisor_id', $this->advisor->id)->where('code', 'not like', 'RO-KPI-%')
            ->where('status', WorkOrderStatus::Delivered)->whereBetween('delivered_at', [$start, $end])->sum('final_amount');
    }

    public function test_refunded_money_is_not_advisor_revenue(): void
    {
        $order = $this->deliver('2026-11-10 16:00', 500000);
        app(CreditNoteService::class)->issue($order->invoices()->sole(), 200000, 'PCL', $this->admin->id, refundMethod: PaymentMethod::BankTransfer);

        // Tháng giao xe giữ nguyên, trừ vào tháng hoàn tiền (tháng 12).
        $this->assertSame(500000.0 + $this->demoRevenue('2026-11'), $this->kpi('2026-11')['revenue']);
        $this->assertSame($this->demoRevenue('2026-12') - 200000.0, $this->kpi('2026-12')['revenue']);
        config(['garage.policies.refund_month' => 'delivery']);
        $this->assertSame(300000.0 + $this->demoRevenue('2026-11'), $this->kpi('2026-11')['revenue']);
        // Tiền khoán đã chốt lúc giao xe, không đổi theo.
        $this->assertSame(150000.0, $this->pay('2026-11')['payout']);
    }

    public function test_people_who_changed_role_keep_their_old_months(): void
    {
        $this->deliver('2026-11-10 16:00', 500000);
        app(PayrollService::class)->upsertAdjustment($this->technician->id, '2026-09', 8000000, 0, 0, $this->admin->id);
        $this->technician->update(['role' => UserRole::ServiceAdvisor]);
        $this->advisor->update(['role' => UserRole::Technician]);

        $this->assertSame(500000.0 + $this->demoRevenue('2026-11'), $this->kpi('2026-11')['revenue']);
        $this->assertSame(150000.0, $this->pay('2026-11')['payout']);
        $this->assertSame(8000000.0, $this->pay('2026-09')['total_pay']);
        // Tháng không có việc, không có lương thì không còn dòng ở việc cũ.
        $this->assertNull($this->kpi('2026-08'));
        $this->assertNull($this->pay('2026-08'));
    }

    public function test_salary_form_shows_the_month_and_refuses_absurd_amounts(): void
    {
        $page = Livewire::test(TechnicianPayroll::class)->set('month', '2026-11')->mountAction('editAdjustment', ['technician_id' => $this->technician->id])
            ->assertMountedActionModalSee('Điều chỉnh lương tháng 11/2026 — PCL Thợ');
        $page->setActionData(['base_salary' => '99999999999999999', 'allowances' => '0', 'deductions' => '0'])->callMountedAction()->assertHasActionErrors(['base_salary']);
        $this->assertSame(0, TechnicianPayAdjustment::query()->where('month', '2026-11')->count());

        $page->setActionData(['base_salary' => '8000000', 'allowances' => '500000', 'deductions' => '200000'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(8300000.0, $this->pay('2026-11')['total_pay']);
        $this->assertStringContainsString('Làm lại (BH)', $this->csv());
    }

    private function csv(): string
    {
        $page = new TechnicianPayroll;
        $page->month = '2026-11';
        ob_start();
        $page->exportCsv()->sendContent();

        return (string) ob_get_clean();
    }

    public function test_kpi_page_ignores_a_month_outside_the_list(): void
    {
        Livewire::test(AdvisorKpi::class)->set('month', 'abc')->assertSet('month', '2026-12')->assertOk();
    }
}
