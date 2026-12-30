<?php

namespace Tests\Feature;

use App\Enums\InvoicePayer;
use App\Enums\PaymentMethod;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Filament\Resources\FleetContracts\Pages\CreateFleetContract;
use App\Filament\Resources\FleetContracts\Pages\ListFleetContracts;
use App\Models\Customer;
use App\Models\FleetContract;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\FinancialReportService;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hợp đồng đội xe: nhập liệu, hiệu lực, hạn mức, kỳ hạn (PCL HDX-C01 đến C04, C08, C10).
 */
class FleetContractGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private Customer $company;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00', self::TZ)->utc());
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->company = Customer::query()->create(['name' => 'PCL Vận tải 01', 'phone' => '0912880301', 'customer_type' => 'company']);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function contract(array $data = []): FleetContract
    {
        return FleetContract::query()->create($data + ['customer_id' => $this->company->id, 'code' => 'PCL-01', 'name' => 'PCL hợp đồng bảo dưỡng', 'starts_at' => '2026-12-01', 'ends_at' => '2027-12-31', 'discount_percent' => 10, 'credit_limit' => 1000000, 'payment_terms_days' => 30, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function approvedOrder(string $plate, int $price, array $data = []): WorkOrder
    {
        $vehicle = $this->company->vehicles()->create(['license_plate' => $plate, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 10000]);
        $order = WorkOrder::query()->create($data + ['code' => 'RO-'.$plate, 'vehicle_id' => $vehicle->id, 'service_advisor_id' => $this->admin->id, 'reception_odo' => 10000, 'status' => WorkOrderStatus::Reception, 'vat_rate' => 0]);
        WorkOrderItem::query()->create(['work_order_id' => $order->id, 'item_type' => WorkOrderItemType::Service, 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => $price]);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);

        return $order;
    }

    public function test_form_refuses_reversed_dates_and_blank_numbers(): void
    {
        $data = ['customer_id' => $this->company->id, 'code' => 'PCL-02', 'name' => 'PCL', 'starts_at' => '2026-12-29', 'ends_at' => '2027-12-29', 'discount_percent' => 5, 'payment_terms_days' => 30];

        foreach ([['ends_at' => '2026-12-28'], ['discount_percent' => null], ['discount_percent' => 101], ['payment_terms_days' => null], ['payment_terms_days' => 1.5]] as $wrong) {
            Livewire::test(CreateFleetContract::class)->fillForm($wrong + $data)->call('create')->assertHasFormErrors([array_key_first($wrong)]);
        }

        Livewire::test(CreateFleetContract::class)->fillForm(['ends_at' => '2026-12-29'] + $data)->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, FleetContract::query()->count());
    }

    public function test_status_follows_the_local_day(): void
    {
        $contract = $this->contract(['starts_at' => '2026-12-30', 'ends_at' => '2026-12-31']);

        // UTC đi sau 7 tiếng: 00:30 ngày 30 giờ Việt Nam vẫn là ngày 29 theo UTC.
        foreach (['2026-12-29 23:30' => 'Chưa tới ngày', '2026-12-30 00:30' => 'Đang hiệu lực', '2026-12-31 23:30' => 'Đang hiệu lực', '2027-01-01 00:30' => 'Hết hạn'] as $local => $label) {
            Carbon::setTestNow(Carbon::parse($local, self::TZ)->utc());
            $this->assertSame($label, $contract->statusLabel(), $local);
            $this->assertSame($label === 'Đang hiệu lực', $this->company->activeFleetContract() !== null, $local);
        }

        $contract->update(['is_active' => false]);
        $this->assertSame('Đã tắt', $contract->statusLabel());
    }

    public function test_list_can_be_searched_by_contract_name_and_company_phone(): void
    {
        $contract = $this->contract();
        $other = $this->contract(['code' => 'PCL-09', 'name' => 'Khác', 'customer_id' => Customer::query()->create(['name' => 'Công ty khác', 'phone' => '0912880309', 'customer_type' => 'company'])->id]);

        foreach (['bảo dưỡng', '0912 880 301', 'pcl-01', 'Vận tải 01'] as $search) {
            Livewire::test(ListFleetContracts::class)->searchTable($search)->assertCanSeeTableRecords([$contract])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_debt_of_the_insurer_does_not_use_up_the_customers_limit(): void
    {
        $this->contract(['discount_percent' => 0]);
        $service = app(WorkOrderService::class);
        $claim = $this->approvedOrder('88E-003.01', 5000000, ['order_type' => WorkOrderType::Insurance, 'insurance_company' => 'PCL Bảo hiểm', 'insurance_deductible' => 500000]);
        $service->issueInvoice($claim, PaymentMethod::BankTransfer, 0);
        $service->issueInvoice($claim, PaymentMethod::Insurance, 0, null, InvoicePayer::Insurance);
        $this->assertSame(500000.0, $this->company->outstandingReceivable());

        // Còn được nợ thêm đúng 500.000 đ.
        $service->issueInvoice($this->approvedOrder('88E-003.02', 500000), PaymentMethod::BankTransfer, 0);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('đang nợ 1.000.000 đ + phát sinh 1 đ > hạn mức 1.000.000 đ');
        $service->issueInvoice($this->approvedOrder('88E-003.03', 1), PaymentMethod::BankTransfer, 0);
    }

    public function test_due_date_uses_the_payment_terms_of_the_contract(): void
    {
        $this->contract();
        $order = $this->approvedOrder('88E-003.01', 800000);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00', self::TZ)->utc());
        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 0);
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00', self::TZ)->utc());
        $row = fn (): array => collect(app(FinancialReportService::class)->agingReceivables()['rows'])->first(fn (array $row): bool => $row['invoice']->is($invoice));

        $this->assertSame(['2027-01-18', 0], [$row()['due_date'], $row()['overdue_days']]);

        // Hợp đồng đã tắt: về kỳ hạn trên hồ sơ khách.
        FleetContract::query()->update(['is_active' => false]);
        $this->company->update(['payment_terms_days' => 7]);
        $this->assertSame(['2026-12-26', 3], [$row()['due_date'], $row()['overdue_days']]);
    }
}
