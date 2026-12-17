<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WarrantyCardStatus;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\WarrantyCards\Pages\ListWarrantyCards;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\ListWorkOrders;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lỗi phát hiện khi tập demo: khách mất phiếu bảo hành phải tra được theo biển số/SĐT/tên,
 * và lệnh đã có hóa đơn không được lập thêm hóa đơn thứ hai (doanh thu bị tính đôi).
 */
class WarrantySearchAndInvoiceGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_warranty_cards_can_be_found_by_plate_typed_any_way_phone_name_or_code(): void
    {
        $this->seed();

        $vios = WorkOrder::query()->where('code', 'RO-20261019-001')->with('vehicle.customer', 'items')->firstOrFail();
        $ranger = WorkOrder::query()->where('code', 'RO-20261019-002')->with('vehicle.customer', 'items')->firstOrFail();

        $viosCard = $this->card($vios, 'BH-TEST-0001');
        $rangerCard = $this->card($ranger, 'BH-TEST-0002');

        // Xe đặt lịch qua website có thể lưu biển số gõ liền.
        $ranger->vehicle->forceFill(['license_plate' => '29C55588'])->save();

        $page = Livewire::actingAs(User::query()->where('email', 'sa@gara.vn')->firstOrFail())
            ->test(ListWarrantyCards::class);

        foreach (['51k12345', '51K12345', '51K-123.45', '51k 123.45', '12345'] as $plate) {
            $page->searchTable($plate)
                ->assertCanSeeTableRecords([$viosCard])
                ->assertCanNotSeeTableRecords([$rangerCard]);
        }

        $page->searchTable('29c-555.88')
            ->assertCanSeeTableRecords([$rangerCard])
            ->assertCanNotSeeTableRecords([$viosCard]);

        // Số điện thoại chủ xe Vios: 0901234567, gõ có dấu cách hoặc dạng +84.
        foreach (['0901234567', '0901 234 567', '+84 901 234 567', '84901234567'] as $phone) {
            $page->searchTable($phone)
                ->assertCanSeeTableRecords([$viosCard])
                ->assertCanNotSeeTableRecords([$rangerCard]);
        }

        $page->searchTable('Hoàng')
            ->assertCanSeeTableRecords([$viosCard])
            ->assertCanNotSeeTableRecords([$rangerCard]);

        $page->searchTable('bh-test-0002')
            ->assertCanSeeTableRecords([$rangerCard])
            ->assertCanNotSeeTableRecords([$viosCard]);
    }

    public function test_fully_paid_order_hides_create_invoice_and_service_refuses_a_second_invoice(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());

        // Fixture: RO-20261019-001 đã có hóa đơn chuyển khoản đủ 100%.
        $order = WorkOrder::query()->where('code', 'RO-20261019-001')->firstOrFail();
        $invoice = Invoice::query()->where('work_order_id', $order->id)->sole();
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);

        Livewire::test(ListWorkOrders::class)
            ->assertTableActionHidden('createInvoice', $order)
            ->assertTableActionHidden('collectInvoice', $order)
            ->assertTableActionVisible('printInvoice', $order);

        Livewire::test(EditWorkOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('createInvoice');

        try {
            app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::Cash, 0);
            $this->fail('Lệnh đã có hóa đơn không được lập hóa đơn thứ hai.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('đã có hóa đơn '.$invoice->invoice_number, $exception->getMessage());
        }

        $this->assertSame(1, Invoice::query()->where('work_order_id', $order->id)->count());
    }

    public function test_order_with_unpaid_invoice_leads_to_collecting_on_that_invoice(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());

        $order = WorkOrder::query()->where('code', 'RO-20261019-002')->firstOrFail();
        $order->update(['status' => WorkOrderStatus::CustomerApproved]);

        // Chưa có hóa đơn: giữ nguyên hành vi cũ.
        Livewire::test(ListWorkOrders::class)
            ->assertTableActionVisible('createInvoice', $order)
            ->assertTableActionHidden('collectInvoice', $order);

        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 100000);
        $this->assertSame(PaymentStatus::PartiallyPaid, $invoice->payment_status);

        Livewire::test(ListWorkOrders::class)
            ->assertTableActionHidden('createInvoice', $order)
            ->assertTableActionVisible('collectInvoice', $order)
            ->assertTableActionHasUrl('collectInvoice', InvoiceResource::getUrl('index', [
                'search' => $order->code,
                'filters' => ['outstanding' => ['isActive' => true]],
            ]), $order);

        $this->expectException(DomainException::class);
        app(WorkOrderService::class)->issueInvoice($order->refresh(), PaymentMethod::Cash, 0);
    }

    public function test_deleted_invoice_lets_the_order_be_invoiced_again(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());

        $order = WorkOrder::query()->where('code', 'RO-20261019-001')->firstOrFail();
        Invoice::query()->where('work_order_id', $order->id)->sole()->delete();

        Livewire::test(ListWorkOrders::class)
            ->assertTableActionVisible('createInvoice', $order);

        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 0);
        $this->assertSame($order->id, $invoice->work_order_id);
    }

    private function card(WorkOrder $order, string $code): WarrantyCard
    {
        $item = $order->items->firstOrFail();

        return WarrantyCard::query()->create([
            'code' => $code,
            'vehicle_id' => $order->vehicle_id,
            'customer_id' => $order->vehicle->customer_id,
            'work_order_id' => $order->id,
            'work_order_item_id' => $item->id,
            'item_type' => $item->item_type,
            'item_id' => $item->item_id,
            'item_name' => 'Hạng mục bảo hành '.$code,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addMonths(6)->toDateString(),
            'status' => WarrantyCardStatus::Active,
        ]);
    }
}
