<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Widgets\VehicleServiceSummaryWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\CreditNoteService;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderPrintService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hồ sơ xe: đổi chủ không kéo nợ theo, hạn bảo dưỡng tính đúng (PCL XE-C04 đến C08, C10).
 */
class VehicleProfileGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $advisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function receive(int $number, bool $oilPackage = false): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => '89P-001.0'.$number, 'phone' => '091289010'.$number, 'customer_name' => 'PCL Xe'.$number, 'brand' => 'Toyota', 'model' => 'Vios', 'reception_odo' => 10000], $this->advisor->id);
        $service = $oilPackage
            ? Service::query()->whereIn('code', Vehicle::MAINTENANCE_SERVICE_CODES)->firstOrFail()
            : Service::query()->whereNotIn('code', Vehicle::MAINTENANCE_SERVICE_CODES)->firstOrFail();
        $order->items()->create(['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1, 'unit_price' => 450000]);

        return $order->refresh();
    }

    private function invoice(WorkOrder $order, float $paid = 0): Invoice
    {
        $service = app(WorkOrderService::class);
        $service->recalculateTotals($order);
        $service->approveWorkOrder($order, $this->advisor->id);

        return $service->issueInvoice($order, PaymentMethod::BankTransfer, $paid)->refresh();
    }

    private function buyer(): Customer
    {
        return Customer::query()->create(['name' => 'PCL Chủ mới', 'phone' => '0912890199', 'customer_type' => 'individual']);
    }

    public function test_selling_the_car_leaves_debts_and_papers_with_the_old_owner(): void
    {
        $invoice = $this->invoice($this->receive(1));
        $vehicle = $invoice->workOrder->vehicle;
        $seller = $vehicle->customer;
        $buyer = $this->buyer();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])->fillForm(['customer_id' => $buyer->id])->call('save')->assertHasNoFormErrors();

        $invoice = $invoice->fresh();
        $this->assertSame($buyer->id, $vehicle->refresh()->customer_id);
        $this->assertSame('PCL Xe1', InvoiceResource::payerDisplay($invoice));
        $this->assertSame([486000.0, 0.0], [$seller->fresh()->outstandingReceivable(), $buyer->fresh()->outstandingReceivable()]);
        $this->assertSame('PCL Xe1', app(WorkOrderPrintService::class)->invoiceData($invoice->workOrder, $invoice)['payerLabel']);
        Livewire::test(ListInvoices::class)->searchTable('PCL Xe1')->assertCanSeeTableRecords([$invoice]);
        Livewire::test(ListInvoices::class)->searchTable('89P00101')->assertCanSeeTableRecords([$invoice]);
        Livewire::test(ListInvoices::class)->searchTable('PCL Chủ mới')->assertCanNotSeeTableRecords([$invoice]);

        // Lịch sử của khách cũ còn đó, lịch sử của xe đi theo xe.
        $this->assertSame([1, 0, 1], [$seller->workOrders()->count(), $buyer->workOrders()->count(), $vehicle->workOrders()->count()]);

        // Lần vào xưởng sau đó thuộc chủ mới.
        $invoice->workOrder->forceFill(['status' => 'delivered'])->save();
        $next = app(QuickReceptionService::class)->receive(['license_plate' => '89P-001.01', 'reception_odo' => 11000], $this->advisor->id);
        $this->assertSame($buyer->id, $next->customer_id);
    }

    public function test_correcting_the_owner_moves_an_order_that_has_no_invoice_yet(): void
    {
        $order = $this->receive(1);
        $buyer = $this->buyer();
        $order->vehicle->update(['customer_id' => $buyer->id]);
        $this->assertSame($buyer->id, $order->refresh()->customer_id);

        // Đổi xe trên lệnh thì khách của lệnh theo xe mới.
        $other = $this->receive(2);
        $target = $buyer->vehicles()->create(['license_plate' => '89P-001.09', 'brand' => 'Kia', 'model' => 'Morning', 'current_odo' => 1]);
        $other->update(['vehicle_id' => $target->id]);
        $this->assertSame($buyer->id, $other->refresh()->customer_id);
    }

    public function test_declined_oil_change_is_not_a_service(): void
    {
        $order = $this->receive(1, oilPackage: true);
        $this->assertNotNull($order->vehicle->fresh()->next_service_odo);

        $order->items()->update(['is_approved' => false]);
        $vehicle = $order->vehicle->fresh();
        $this->assertNull($vehicle->next_service_odo);

        $vehicle->update(['current_odo' => 90000]);
        $this->assertFalse($vehicle->fresh()->isMaintenanceDue());
        $this->assertFalse(Vehicle::query()->maintenanceDue()->whereKey($vehicle->id)->exists());
    }

    public function test_due_filter_agrees_with_the_badge_for_every_cycle(): void
    {
        config(['garage.maintenance.interval_months' => 4]);
        foreach ([[1, 6, 100], [2, 1, 40], [3, null, 100], [4, null, 130]] as [$number, $months, $days]) {
            $order = $this->receive($number, oilPackage: true);
            $order->vehicle->update(['service_interval_months' => $months]);
            DB::table('work_orders')->where('id', $order->id)->update(['created_at' => now()->subDays($days)]);
        }

        $due = Vehicle::query()->maintenanceDue()->pluck('id')->all();
        foreach (Vehicle::query()->with('workOrders.items')->get() as $vehicle) {
            $this->assertSame($vehicle->isMaintenanceDue(), in_array($vehicle->id, $due, true), $vehicle->license_plate);
        }
        $this->assertSame(['89P-001.02', '89P-001.04'], Vehicle::query()->maintenanceDue()->where('license_plate', 'like', '89P%')->orderBy('license_plate')->pluck('license_plate')->all());
    }

    public function test_profile_shows_papers_vin_and_cycle(): void
    {
        $vehicle = $this->receive(1)->vehicle;
        $vehicle->update(['vin' => 'PCLVIN123', 'registration_expires_at' => '2027-03-01', 'insurance_expires_at' => '2027-04-02', 'inspection_expires_at' => '2027-05-03', 'service_interval_km' => 10000]);
        $technician = User::query()->where('role', 'technician')->firstOrFail();

        Livewire::actingAs($technician)->test(ViewVehicle::class, ['record' => $vehicle->id])->assertOk()
            ->assertSee(['PCLVIN123', '01/03/2027', '02/04/2027', '03/05/2027', '10.000 km hoặc 3 tháng'])->assertDontSee('Lifetime');
    }

    public function test_summary_uses_money_kept_and_local_date(): void
    {
        $invoice = $this->invoice($this->receive(1, oilPackage: true), 486000);
        app(CreditNoteService::class)->issue($invoice, 100000, 'Giảm', $this->admin->id);
        // 23:30 UTC ngày 24/12 là 06:30 sáng 25/12 ở gara.
        DB::table('work_orders')->where('id', $invoice->work_order_id)->update(['created_at' => '2026-12-24 23:30:00']);
        $vehicle = $invoice->workOrder->vehicle->fresh();

        $this->assertSame(386000.0, $vehicle->lifetimeSpendAmount());
        Livewire::test(VehicleServiceSummaryWidget::class, ['record' => $vehicle])->assertSee(['386.000 đ', '25/12/2026']);
    }

    public function test_plate_without_letters_or_digits_is_rejected(): void
    {
        $form = ['customer_id' => $this->buyer()->id, 'brand' => 'Kia', 'model' => 'Morning', 'current_odo' => 0];
        foreach (['---', '. -'] as $plate) {
            Livewire::test(CreateVehicle::class)->fillForm($form + ['license_plate' => $plate])->call('create')->assertHasFormErrors(['license_plate']);
        }
        $this->assertSame(0, Vehicle::query()->where('brand', 'Kia')->where('model', 'Morning')->count());
    }
}
