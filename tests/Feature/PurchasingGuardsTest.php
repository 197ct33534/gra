<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockTransactionType;
use App\Enums\SupplierBillStatus;
use App\Enums\SupplierPaymentMethod;
use App\Filament\Pages\VatReport;
use App\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use App\Filament\Resources\GoodsReceipts\Pages\ListGoodsReceipts;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\SupplierBills\Pages\ListSupplierBills;
use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\CashMovement;
use App\Models\GoodsReceipt;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\AccountingExportService;
use App\Services\CashService;
use App\Services\PurchasingService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mua hàng: nhà cung cấp, đơn mua, phiếu nhập, công nợ NCC (PCL NCC, DMH, PNK, CNN).
 */
class PurchasingGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private Supplier $supplier;

    private Part $part;

    private PurchasingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 16:00:00', self::TZ));
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
        $this->supplier = Supplier::query()->create(['code' => 'PCL-NCC01', 'name' => 'PCL Minh Tâm', 'tax_code' => '0319990001', 'payment_terms_days' => 15]);
        $this->part = $this->part('PCL-PT01', 10, 100000);
        $this->service = app(PurchasingService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- Nhà cung cấp ----

    public function test_supplier_code_is_unique_whatever_the_case_or_spaces(): void
    {
        foreach (['pcl-ncc01', ' PCL-NCC01 '] as $code) {
            Livewire::test(CreateSupplier::class)
                ->fillForm(['code' => $code, 'name' => 'PCL trùng mã'])
                ->call('create')
                ->assertHasFormErrors(['code']);
        }

        $this->assertSame(1, Supplier::query()->where('code', 'PCL-NCC01')->count());
    }

    public function test_supplier_payment_terms_accept_blank_as_zero_and_reject_wrong_numbers(): void
    {
        Livewire::test(CreateSupplier::class)
            ->fillForm(['code' => 'pcl-ncc06', 'name' => 'PCL hạn trống', 'payment_terms_days' => null])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0, Supplier::query()->where('code', 'PCL-NCC06')->sole()->payment_terms_days);

        foreach (['-5', '1.5', '99999'] as $days) {
            Livewire::test(CreateSupplier::class)
                ->fillForm(['code' => 'PCL-NCC07', 'name' => 'PCL hạn sai', 'payment_terms_days' => $days])
                ->call('create')
                ->assertHasFormErrors(['payment_terms_days']);
        }
    }

    public function test_supplier_is_found_by_tax_code(): void
    {
        Livewire::test(ListSuppliers::class)
            ->searchTable('0319990001')
            ->assertCanSeeTableRecords([$this->supplier])
            ->assertCountTableRecords(1);
    }

    // ---- Số lượng, giá, VAT ----

    public function test_quantity_must_be_a_whole_number_because_stock_is_counted_in_pieces(): void
    {
        try {
            $this->receive(1.5, 100000);
            $this->fail('Nhập 1,5 cái phải bị chặn.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('số nguyên', $exception->getMessage());
        }

        $this->assertSame(10, $this->part->fresh()->stock_quantity);
        $this->assertSame(0, $this->supplier->bills()->count());

        Livewire::test(CreatePurchaseOrder::class)
            ->fillForm(['supplier_id' => $this->supplier->id, 'items' => [['part_id' => $this->part->id, 'quantity_ordered' => '1.5', 'unit_cost' => 100000]]])
            ->call('create')
            ->assertHasFormErrors();
        $this->assertSame(0, $this->supplier->purchaseOrders()->count());
    }

    public function test_vat_and_debt_are_whole_dong_and_can_be_paid_in_full(): void
    {
        $bill = $this->receive(1, 12345)->bill;

        $this->assertSame('988.00', $bill->vat_amount);
        $this->assertSame('13333.00', $bill->total_amount);
    }

    public function test_old_debt_with_a_fraction_of_a_dong_can_be_paid_in_full(): void
    {
        foreach ([13332.6, 13332.4] as $total) {
            $bill = $this->receive(1, 12345)->bill;
            $bill->update(['total_amount' => $total]);

            $this->service->recordSupplierPayment($bill, (int) round($bill->outstandingAmount()), SupplierPaymentMethod::BankTransfer, $this->admin->id);

            $this->assertSame(SupplierBillStatus::Paid, $bill->fresh()->status);
            $this->assertSame(0.0, $bill->fresh()->outstandingAmount());
        }
    }

    public function test_free_goods_do_not_leave_an_unpaid_bill(): void
    {
        $this->assertSame(SupplierBillStatus::Paid, $this->receive(2, 0)->bill->status);
        $this->assertSame(12, $this->part->fresh()->stock_quantity);
    }

    public function test_cost_after_negative_stock_is_the_new_purchase_price(): void
    {
        $this->part->update(['stock_quantity' => -2]);
        $this->receive(10, 200000);

        $this->assertSame(8, $this->part->fresh()->stock_quantity);
        $this->assertSame('200000.00', $this->part->fresh()->cost_price);
    }

    public function test_stock_card_note_names_the_receipt(): void
    {
        $receipt = $this->receive(1, 100000);

        $this->assertStringContainsString($receipt->code, StockTransaction::query()
            ->where('transaction_type', StockTransactionType::Import)->where('reference_id', $receipt->id)->sole()->note);
    }

    public function test_receipt_form_rejects_wrong_numbers_and_future_dates(): void
    {
        foreach ([
            ['lines' => [['part_id' => $this->part->id, 'quantity' => '1.5', 'unit_cost' => 100000]]],
            ['vat_rate' => '8.5'],
            ['received_at' => '2026-12-30 09:00:00'],
            ['invoice_date' => '2026-12-30'],
        ] as $wrong) {
            Livewire::test(CreateGoodsReceipt::class)
                ->fillForm($wrong + $this->receiptForm())
                ->call('create')
                ->assertHasFormErrors();
        }

        $this->assertSame(0, $this->supplier->goodsReceipts()->count());

        Livewire::test(CreateGoodsReceipt::class)->fillForm($this->receiptForm())->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, $this->supplier->goodsReceipts()->count());
    }

    // ---- Ngày theo giờ Việt Nam ----

    public function test_early_morning_receipt_uses_the_vietnam_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 05:00:00', self::TZ));

        $bill = $this->service->receiveGoods($this->supplier, [$this->line(1, 100000)], $this->admin->id)->bill;
        $this->assertSame('2026-12-31', $bill->bill_date->toDateString());
        $this->assertSame('2027-01-15', $bill->due_date->toDateString());

        Livewire::test(CreateGoodsReceipt::class)->assertFormSet(fn (array $state): bool => str_starts_with((string) $state['invoice_date'], '2026-12-31'));
        Livewire::test(CreateGoodsReceipt::class)
            ->fillForm(['invoice_date' => '2026-12-31', 'received_at' => '2026-12-31 04:59:00'] + $this->receiptForm())
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_bill_is_overdue_only_after_its_due_day_in_vietnam(): void
    {
        [$yesterday, $today, $tomorrow] = array_map(function (string $due): SupplierBill {
            $bill = $this->receive(1, 100000)->bill;
            $bill->update(['due_date' => $due]);

            return $bill;
        }, ['2026-12-29', '2026-12-30', '2026-12-31']);

        // 05:00 sáng 30/12 giờ Việt Nam vẫn là 29/12 theo giờ UTC.
        foreach (['2026-12-30 05:00:00', '2026-12-30 16:00:00'] as $now) {
            Carbon::setTestNow(Carbon::parse($now, self::TZ));
            $this->assertTrue($yesterday->isOverdue(), $now);
            $this->assertFalse($today->isOverdue(), $now);
            $this->assertStringNotContainsString('gv-danger', SupplierBillResource::phoneSummary($today)->toHtml());

            Livewire::test(ListSupplierBills::class)
                ->filterTable('overdue')
                ->assertCanSeeTableRecords([$yesterday])
                ->assertCanNotSeeTableRecords([$today, $tomorrow]);
        }

        $yesterday->update(['status' => SupplierBillStatus::Paid, 'paid_amount' => $yesterday->total_amount]);
        $this->assertFalse($yesterday->isOverdue());
    }

    public function test_bill_on_the_last_day_of_month_is_in_vat_report_and_purchase_ledger(): void
    {
        $this->service->receiveGoods($this->supplier, [$this->line(1, 100000)], $this->admin->id, null, 'MT-3011', Carbon::parse('2026-11-30'));

        Livewire::test(VatReport::class)
            ->set('data.from', '2026-11-01')
            ->set('data.to', '2026-11-30')
            ->assertSee('MT-3011');

        ob_start();
        app(AccountingExportService::class)->monthlyPurchaseCsv('2026-11')->sendContent();
        $this->assertStringContainsString('MT-3011', (string) ob_get_clean());
    }

    // ---- Tìm kiếm ----

    public function test_orders_and_receipts_are_found_by_invoice_number_order_code_and_part(): void
    {
        $order = $this->order();
        $receipt = $this->service->receiveFromPurchaseOrder($order, $this->admin->id, [], 'MT-101');

        foreach ([$order->code, 'PCL-PT01', 'PCL Phụ tùng', 'PCL-NCC01'] as $search) {
            Livewire::test(ListPurchaseOrders::class)->searchTable($search)->assertCanSeeTableRecords([$order])->assertCountTableRecords(1);
        }

        foreach ([$receipt->code, 'MT-101', $order->code, 'PCL-PT01', 'PCL Phụ tùng'] as $search) {
            Livewire::test(ListGoodsReceipts::class)->searchTable($search)->assertCanSeeTableRecords([$receipt])->assertCountTableRecords(1);
        }
    }

    public function test_supplier_picker_finds_by_code(): void
    {
        foreach ([CreatePurchaseOrder::class, CreateGoodsReceipt::class] as $page) {
            $picker = Livewire::test($page)->instance()->form->getComponent('supplier_id');
            $this->assertSame(['PCL-NCC01 — PCL Minh Tâm'], array_values($picker->getSearchResults('PCL-NCC01')));
        }
    }

    public function test_draft_order_of_a_stopped_supplier_can_still_be_saved(): void
    {
        $order = $this->order(ordered: false);
        $this->supplier->update(['is_active' => false]);

        Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])
            ->fillForm(['notes' => 'PCL vẫn sửa được'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('PCL vẫn sửa được', $order->fresh()->notes);
    }

    // ---- Hai người cùng làm ----

    public function test_open_receive_box_explains_when_goods_were_already_received(): void
    {
        $order = $this->order();
        $page = Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->mountAction('receiveGoods');
        $this->service->receiveFromPurchaseOrder($order, $this->admin->id);

        $page->callMountedAction()->assertNotified('Đơn mua ở trạng thái "Đã nhập đủ" không nhận hàng được.');
        $this->assertSame(1, $order->goodsReceipts()->count());
    }

    public function test_receiving_more_than_ordered_keeps_the_box_open(): void
    {
        $order = $this->order();

        Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
            ->mountAction('receiveGoods')
            ->fillForm(['lines' => [['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 11, 'unit_cost' => 100000]]])
            ->callMountedAction()
            ->assertNotified('Nhập quá số đã đặt: PCL-PT01 chỉ còn 10.')
            ->assertActionMounted('receiveGoods');

        $this->assertSame(0, $order->goodsReceipts()->count());
    }

    public function test_open_order_and_cancel_boxes_explain_when_status_changed(): void
    {
        $order = $this->order(ordered: false);
        $page = Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->mountAction('markOrdered');
        $this->service->cancelPurchaseOrder($order);
        $page->callMountedAction()->assertNotified('Chỉ đơn nháp mới được chuyển sang Đã đặt.');

        $order = $this->order();
        $page = Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->mountAction('cancelOrder');
        $this->service->receiveFromPurchaseOrder($order, $this->admin->id);
        $page->callMountedAction()->assertNotified();
        $this->assertSame(PurchaseOrderStatus::Received, $order->fresh()->status);
    }

    public function test_saving_an_order_that_was_just_placed_explains_why(): void
    {
        $order = $this->order(ordered: false);
        $page = Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])->fillForm(['notes' => 'PCL sửa muộn']);
        $this->service->markOrdered($order);

        $page->call('save')->assertNotified('Chỉ sửa được đơn nháp.');
        $this->assertNotSame('PCL sửa muộn', $order->fresh()->notes);
        $this->get('/admin/purchase-orders/'.$order->id.'/edit')->assertForbidden();
    }

    public function test_open_payment_box_explains_when_bill_was_already_paid(): void
    {
        foreach (['pay', 'payPhone'] as $action) {
            $bill = $this->receive(1, 500000)->bill;
            $page = Livewire::test(ListSupplierBills::class)->mountTableAction($action, $bill);
            $this->service->recordSupplierPayment($bill, 540000, SupplierPaymentMethod::BankTransfer, $this->admin->id);

            $page->callMountedTableAction()->assertNotified('Khoản nợ này đã trả đủ.');
            $this->assertSame(1, $bill->payments()->count());
        }
    }

    public function test_payment_time_cannot_be_in_the_future(): void
    {
        $bill = $this->receive(1, 500000)->bill;

        Livewire::test(ListSupplierBills::class)
            ->callTableAction('pay', $bill, data: ['amount' => 540000, 'method' => SupplierPaymentMethod::BankTransfer->value, 'paid_at' => '2026-12-30 09:00:00'])
            ->assertHasTableActionErrors(['paid_at']);
        $this->assertSame(0, SupplierPayment::query()->where('supplier_bill_id', $bill->id)->count());

        Livewire::test(ListSupplierBills::class)
            ->callTableAction('pay', $bill, data: ['amount' => 540000, 'method' => SupplierPaymentMethod::BankTransfer->value, 'paid_at' => '2026-12-29 16:00:00'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(SupplierBillStatus::Paid, $bill->fresh()->status);
    }

    public function test_cash_book_names_the_receipt_when_there_is_no_invoice_number(): void
    {
        config(['garage.cash.require_open_session_for_cash' => true]);
        app(CashService::class)->openSession($this->admin->id, 1000000);
        $receipt = $this->receive(1, 100000);
        $payment = $this->service->recordSupplierPayment($receipt->bill, 108000, SupplierPaymentMethod::Cash, $this->admin->id);

        $this->assertSame('Trả NCC PCL Minh Tâm — '.$receipt->code, CashMovement::query()->whereMorphedTo('reference', $payment)->sole()->note);
    }

    private function part(string $sku, int $stock, int $cost): Part
    {
        return Part::query()->create(['sku' => $sku, 'name' => 'PCL Phụ tùng', 'unit' => 'Cái', 'cost_price' => $cost, 'selling_price' => $cost * 2, 'stock_quantity' => $stock]);
    }

    /** @return array{part_id: int, quantity: int|float, unit_cost: int} */
    private function line(int|float $quantity, int $cost): array
    {
        return ['part_id' => $this->part->id, 'quantity' => $quantity, 'unit_cost' => $cost];
    }

    private function receive(int|float $quantity, int $cost): GoodsReceipt
    {
        return $this->service->receiveGoods($this->supplier, [$this->line($quantity, $cost)], $this->admin->id);
    }

    private function order(bool $ordered = true): PurchaseOrder
    {
        $order = PurchaseOrder::query()->create([
            'code' => $this->service->nextPurchaseOrderCode(),
            'supplier_id' => $this->supplier->id,
            'status' => PurchaseOrderStatus::Draft,
            'created_by' => $this->admin->id,
        ]);
        $order->items()->create(['part_id' => $this->part->id, 'quantity_ordered' => 10, 'unit_cost' => 100000]);

        return $ordered ? $this->service->markOrdered($order) : $order->fresh(['items', 'supplier']);
    }

    /** @return array<string, mixed> */
    private function receiptForm(): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'received_at' => '2026-12-29 15:59:00',
            'invoice_date' => '2026-12-29',
            'vat_rate' => 8,
            'lines' => [['part_id' => $this->part->id, 'quantity' => 1, 'unit_cost' => 100000]],
        ];
    }
}
