<?php

namespace Tests\Feature;

use App\Enums\EInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WorkOrderItemSource;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\Pages\CreateWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Support\ProtectedDelete;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Service;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderService;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Các chốt chặn trên Lệnh sửa chữa tìm ra khi chạy PCL (LSC-C06, C10, C21, C22, C26, C27, C31, C34, C36).
 */
class WorkOrderGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $advisor;

    private User $admin;

    private Part $part;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->part = Part::query()->create(['sku' => 'PCL-GAT-MUA', 'name' => 'PCL Gạt mưa', 'unit' => 'Bộ', 'category_id' => Part::query()->value('category_id'), 'stock_quantity' => 10, 'reserved_quantity' => 0, 'cost_price' => 180000, 'selling_price' => 320000]);
        $this->service = Service::query()->create(['code' => 'PCL-DV', 'name' => 'PCL Vệ sinh dàn lạnh', 'labor_cost' => 450000]);
    }

    private function order(string $plate = '98P-001.01', bool $withService = true): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => $plate, 'phone' => '0912980101', 'reception_odo' => 20000], $this->advisor->id);

        if ($withService) {
            $this->line($order, WorkOrderItemType::Service);
        }

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function line(WorkOrder $order, WorkOrderItemType $type, array $data = []): WorkOrderItem
    {
        $isPart = $type === WorkOrderItemType::Part;
        $item = $order->items()->create([
            'item_type' => $type,
            'item_id' => $isPart ? $this->part->id : $this->service->id,
            'quantity' => 1,
            'unit_price' => $isPart ? 320000 : 450000,
            ...$data,
        ]);
        app(WorkOrderService::class)->recalculateTotals($order);

        return $item;
    }

    private function edit(User $user, WorkOrder $order): Testable
    {
        return Livewire::actingAs($user)->test(EditWorkOrder::class, ['record' => $order->getRouteKey()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function newPartLine(): array
    {
        return ['revision_no' => 1, 'item_type' => 'part', 'item_source' => 'stock', 'item_id' => $this->part->id, 'quantity' => 1, 'unit_price' => 320000, 'discount_amount' => 0, 'subtotal' => 320000, 'cost_price' => 0, 'is_approved' => true, 'is_outside_insurance' => false];
    }

    public function test_new_order_is_refused_while_the_car_has_an_open_order(): void
    {
        $open = $this->order();
        $page = Livewire::actingAs($this->advisor)->test(CreateWorkOrder::class)
            ->fillForm(['vehicle_id' => $open->vehicle_id, 'reception_odo' => 20000])
            ->call('create')
            ->assertHasFormErrors(['vehicle_id']);
        $this->assertStringContainsString("Xe 98P-001.01 đang có lệnh {$open->code} chưa bàn giao.", $page->html());
        $this->assertSame(1, WorkOrder::query()->where('vehicle_id', $open->vehicle_id)->count());

        // Đổi lệnh khác sang xe đang có lệnh mở cũng bị chặn; sửa chính lệnh đó thì không.
        $other = $this->order('98P-001.02');
        $this->edit($this->advisor, $other)->fillForm(['vehicle_id' => $open->vehicle_id])->call('save')->assertHasFormErrors(['vehicle_id']);
        $this->edit($this->advisor, $open)->fillForm(['customer_request' => 'Kêu gầm'])->call('save')->assertHasNoFormErrors();
    }

    public function test_order_can_be_created_without_any_quote_line(): void
    {
        $vehicle = Vehicle::query()->create(['customer_id' => $this->order()->vehicle->customer_id, 'license_plate' => '98P-009.99', 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 100]);

        Livewire::actingAs($this->advisor)->test(CreateWorkOrder::class)
            ->fillForm(['vehicle_id' => $vehicle->id, 'reception_odo' => 100])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, $vehicle->workOrders()->firstOrFail()->items()->count());
    }

    public function test_empty_quote_cannot_be_approved(): void
    {
        $order = $this->order(withService: false);

        try {
            app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
            $this->fail('Phải chặn duyệt báo giá trống.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('chưa có hạng mục', $exception->getMessage());
        }

        $this->line($order, WorkOrderItemType::Service, ['is_approved' => false]);
        $this->expectException(DomainException::class);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
    }

    public function test_actions_on_the_edit_page_wait_for_unsaved_quote_lines(): void
    {
        $order = $this->order();
        $page = $this->edit($this->advisor, $order);
        $page->set('data.items.moi', $this->newPartLine())->callAction('approveQuote');

        Notification::assertNotified('Báo giá còn thay đổi chưa lưu');
        $this->assertSame(WorkOrderStatus::Reception, $order->refresh()->status);

        $page->call('save')->assertHasNoFormErrors()->callAction('approveQuote');
        $this->assertSame(WorkOrderStatus::CustomerApproved, $order->refresh()->status);
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(1, $this->part->refresh()->reserved_quantity);

        // Không sửa gì thêm thì thao tác tiếp theo trên cùng trang không bị nhắc oan.
        $page->callAction('completeDelivery');
        $this->assertSame(WorkOrderStatus::Delivered, $order->refresh()->status);
    }

    public function test_line_saved_from_a_stale_page_becomes_an_addendum(): void
    {
        $order = $this->order();
        $stale = $this->edit($this->advisor, $order);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);

        $stale->set('data.items.moi', $this->newPartLine())->call('save');

        $line = $order->items()->where('item_type', WorkOrderItemType::Part)->firstOrFail();
        $this->assertSame(2, $line->revision_no);
        $this->assertSame(2, $order->refresh()->pendingAddendumRevision());
    }

    public function test_discount_cannot_exceed_the_amount_even_for_the_owner(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $page = $this->edit($this->admin, $order)->fillForm(['discount_amount' => 450001])->call('save')->assertHasFormErrors(['discount_amount']);
        $this->assertStringContainsString('Giảm giá toàn đơn không được lớn hơn tiền của lệnh (450.000 đ).', $page->html());

        $page = $this->edit($this->admin, $order)->set("data.items.record-{$item->id}.discount_amount", 450001)->call('save');
        $this->assertStringContainsString('Giảm giá dòng không được lớn hơn tiền của dòng (450.000 đ).', $page->html());
        $this->assertSame('486000.00', $order->refresh()->final_amount);

        $this->edit($this->admin, $order)->fillForm(['discount_amount' => 450000])->call('save')->assertHasNoFormErrors();
        $this->assertSame('0.00', $order->refresh()->final_amount);
    }

    public function test_bought_in_parts_and_subcontract_work_need_a_cost(): void
    {
        $order = $this->order();
        $item = $this->line($order, WorkOrderItemType::Part, ['item_source' => WorkOrderItemSource::DirectPurchase, 'cost_price' => 0]);

        $page = $this->edit($this->advisor, $order)->call('save');
        $this->assertStringContainsString('Nhập số tiền gara trả cho nơi bán hoặc xưởng ngoài.', $page->html());

        $this->edit($this->advisor, $order)->set("data.items.record-{$item->id}.cost_price", 200000)->call('save')->assertHasNoFormErrors();
        $this->assertSame('200000.00', $item->refresh()->cost_price);
    }

    public function test_deleting_an_approved_order_releases_its_stock(): void
    {
        $order = $this->order();
        $this->line($order, WorkOrderItemType::Part, ['quantity' => 3]);
        $this->line($order, WorkOrderItemType::Part, ['quantity' => 2, 'item_source' => WorkOrderItemSource::DirectPurchase, 'cost_price' => 200000]);
        $this->actingAs($this->admin);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
        $this->assertSame([10, 3], [$this->part->refresh()->stock_quantity, $this->part->reserved_quantity]);

        $this->assertTrue(ProtectedDelete::delete($order));

        // Hàng kho được nhả; hàng mua ngoài đã về gara thì nhập lại kho.
        $this->assertSame([12, 0], [$this->part->refresh()->stock_quantity, $this->part->reserved_quantity]);
        $this->assertSame(1, StockTransaction::query()->where('reference_id', $order->id)->where('transaction_type', 'return')->count());
    }

    public function test_delivered_order_is_kept_and_its_stock_is_not_touched(): void
    {
        $order = $this->order();
        $this->line($order, WorkOrderItemType::Part, ['quantity' => 3]);
        $this->actingAs($this->admin);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
        app(WorkOrderService::class)->completeDelivery($order, $this->advisor->id);

        // Hàng đã xuất thật và lệnh đã gắn thẻ bảo hành: không xóa được, tồn kho giữ nguyên.
        $this->assertFalse(ProtectedDelete::delete($order->refresh()));
        $this->assertSame([7, 0], [$this->part->refresh()->stock_quantity, $this->part->reserved_quantity]);
    }

    private function paidOrder(): Invoice
    {
        $order = $this->order();
        app(WorkOrderService::class)->approveWorkOrder($order, $this->advisor->id);
        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 486000);
        $this->line($order, WorkOrderItemType::Part, ['revision_no' => 2]);

        return $invoice;
    }

    public function test_addendum_after_payment_is_added_to_the_invoice(): void
    {
        $invoice = $this->paidOrder();
        $order = $invoice->workOrder;
        app(WorkOrderService::class)->approveAddendum($order, $this->advisor->id);

        $invoice->refresh();
        $this->assertSame('831600.00', $invoice->total_amount);
        $this->assertSame('770000.00', $invoice->amount_before_vat);
        $this->assertSame('61600.00', $invoice->vat_amount);
        $this->assertSame(PaymentStatus::PartiallyPaid, $invoice->payment_status);
        $this->assertSame(345600.0, $invoice->outstandingAmount());
        $this->assertStringContainsString('phát sinh đợt 1: tổng 486.000 đ → 831.600 đ', (string) $invoice->notes);

        $this->edit($this->advisor, $order)->assertActionVisible('collectInvoice');
        app(WorkOrderService::class)->recordPayment($invoice, 345600);
        $this->assertSame(PaymentStatus::Paid, $invoice->refresh()->payment_status);
    }

    public function test_addendum_is_refused_once_the_tax_invoice_is_issued(): void
    {
        $invoice = $this->paidOrder();
        $invoice->update(['einvoice_status' => EInvoiceStatus::Issued]);

        try {
            app(WorkOrderService::class)->approveAddendum($invoice->workOrder, $this->advisor->id);
            $this->fail('Không được đổi tổng của hóa đơn đã phát hành hóa đơn điện tử.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('đã phát hành hóa đơn điện tử', $exception->getMessage());
        }

        $this->assertSame('486000.00', $invoice->refresh()->total_amount);
        $this->assertSame(0, $this->part->refresh()->reserved_quantity);
    }

    public function test_technician_cannot_open_documents_that_show_prices(): void
    {
        $invoice = $this->paidOrder();
        $order = $invoice->workOrder;
        $documents = [route('work-orders.quotation', $order), route('work-orders.invoice', $order), route('invoices.pdf', $invoice)];

        $this->actingAs(User::query()->where('email', 'tech1@gara.vn')->firstOrFail());
        foreach ($documents as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('work-orders.job-card', $order))->assertOk();

        $this->flushSession();
        $this->actingAs($this->advisor);
        foreach ($documents as $url) {
            $this->get($url)->assertOk();
        }
    }
}
