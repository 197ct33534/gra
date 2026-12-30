<?php

namespace Tests\Feature;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\CreditNoteStatus;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SupplierPaymentMethod;
use App\Enums\UserRole;
use App\Enums\WarrantyCardStatus;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\QuickReception;
use App\Filament\Pages\WorkshopBoard;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\FleetContracts\Pages\CreateFleetContract;
use App\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use App\Filament\Resources\GoodsReceipts\Pages\ViewGoodsReceipt;
use App\Filament\Resources\Parts\Pages\EditPart;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Widgets\GarageStatsOverviewWidget;
use App\Filament\Widgets\ProfitLeakageWidget;
use App\Models\Customer;
use App\Models\FleetContract;
use App\Models\GoodsReceipt;
use App\Models\InvoicePayment;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PurchaseOrder;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AdvisorKpiService;
use App\Services\AppointmentService;
use App\Services\CashService;
use App\Services\CreditNoteService;
use App\Services\FinancialReportService;
use App\Services\PayrollService;
use App\Services\PurchasingService;
use App\Services\ReorderService;
use App\Services\WarrantyService;
use App\Services\WorkOrderService;
use App\Services\WorkshopBoardService;
use App\Support\CollectedRevenue;
use App\Support\VietnameseMoney;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Các lựa chọn trong docs/quyet-dinh-nghiep-vu.md. Số câu ghi ở tên test.
 */
class BusinessDecisionsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private User $advisor;

    private User $technician;

    private Service $service;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00', self::TZ)->utc());
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->technician = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $this->service = Service::query()->firstOrCreate(['code' => 'BD-40K'], ['name' => 'Bảo dưỡng 40.000 km', 'labor_cost' => 1000000, 'standard_time_minutes' => 180]);
        $this->service->update(['labor_cost' => 1000000, 'technician_payout' => null]);
        $this->part = Part::query()->create(['sku' => 'QD-01', 'name' => 'Phụ tùng quyết định', 'unit' => 'cái', 'cost_price' => 100000, 'selling_price' => 200000, 'stock_quantity' => 10, 'reserved_quantity' => 0, 'min_stock_alert' => 0, 'category_id' => PartCategory::query()->value('id')]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vehicle(string $plate, array $customer = []): Vehicle
    {
        $owner = Customer::query()->create($customer + ['name' => 'Khách '.$plate, 'phone' => '09'.substr(str_pad((string) crc32($plate), 8, '0'), 0, 8), 'customer_type' => 'individual']);

        return $owner->vehicles()->create(['license_plate' => $plate, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 10000]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function order(Vehicle $vehicle, array $data = [], int $labor = 1000000, int $parts = 0): WorkOrder
    {
        $order = WorkOrder::query()->create($data + ['code' => app(WorkOrderService::class)->nextCode(), 'vehicle_id' => $vehicle->id, 'service_advisor_id' => $this->advisor->id, 'reception_odo' => $vehicle->current_odo, 'status' => WorkOrderStatus::Quoted, 'vat_rate' => 8]);

        if ($labor > 0) {
            WorkOrderItem::query()->create(['work_order_id' => $order->id, 'item_type' => WorkOrderItemType::Service, 'item_id' => $this->service->id, 'quantity' => 1, 'unit_price' => $labor, 'technician_id' => $this->technician->id]);
        }

        if ($parts > 0) {
            WorkOrderItem::query()->create(['work_order_id' => $order->id, 'item_type' => WorkOrderItemType::Part, 'item_id' => $this->part->id, 'quantity' => $parts, 'unit_price' => 200000]);
        }

        app(WorkOrderService::class)->recalculateTotals($order);

        return $order->refresh();
    }

    private function deliver(WorkOrder $order): WorkOrder
    {
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);

        return $order->refresh();
    }

    public function test_1_advisor_discounts_are_capped_for_the_whole_order(): void
    {
        $order = $this->order($this->vehicle('51Q-001.01'));
        $key = 'record-'.$order->items->sole()->id;
        $this->actingAs($this->advisor);

        $page = fn () => Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->set("data.items.{$key}.unit_price", 900000)
            ->set("data.items.{$key}.discount_amount", 90000)
            ->set('data.discount_amount', 81000);

        $page()->call('save')->assertHasFormErrors(['items']);
        $this->assertEqualsWithDelta(1080000, (float) $order->refresh()->final_amount, 0.01);

        // Đúng 10% của cả lệnh thì được.
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->set("data.items.{$key}.unit_price", 950000)->set('data.discount_amount', 50000)->call('save')->assertHasNoFormErrors();
        $this->assertEqualsWithDelta(972000, (float) $order->refresh()->final_amount, 0.01);

        // Chủ gara đã giảm sâu hơn: cố vấn vẫn lưu ghi chú được, nhưng không giảm thêm.
        $this->actingAs($this->admin);
        $page()->set("data.items.{$key}.discount_amount", 200000)->set('data.discount_amount', 150000)->call('save')->assertHasNoFormErrors();
        $this->actingAs($this->advisor);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->set('data.discount_amount', 150001)->call('save')->assertHasFormErrors();
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->set('data.customer_request', 'Kêu gầm')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Kêu gầm', $order->refresh()->customer_request);

        config(['garage.policies.advisor_discount_scope' => 'line']);
        $other = $this->order($this->vehicle('51Q-001.02'));
        $line = 'record-'.$other->items->sole()->id;
        Livewire::test(EditWorkOrder::class, ['record' => $other->id])->set("data.items.{$line}.unit_price", 900000)->set("data.items.{$line}.discount_amount", 90000)->call('save')->assertHasNoFormErrors();
    }

    public function test_2_car_can_leave_without_an_invoice_but_is_flagged_and_invoiced_later(): void
    {
        $order = $this->order($this->vehicle('51Q-002.01'));
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);

        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->callAction('completeDelivery')->assertNotified('Xe đã giao nhưng chưa có hóa đơn');
        $this->assertSame(WorkOrderStatus::Delivered, $order->refresh()->status);

        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 0);
        $this->assertEqualsWithDelta(1080000, $invoice->outstandingAmount(), 0.01);
        $this->assertSame(WorkOrderStatus::Delivered, $order->refresh()->status);
        $this->assertSame(0.0, $order->uninvoicedAmount());

        config(['garage.policies.delivery_without_invoice' => 'block']);
        $other = $this->order($this->vehicle('51Q-002.02'));
        app(WorkOrderService::class)->approveWorkOrder($other, $this->admin->id);
        $this->expectExceptionMessage('Lệnh chưa có hóa đơn');
        app(WorkOrderService::class)->completeDelivery($other, $this->admin->id);
    }

    public function test_3_and_4_only_the_owner_changes_selling_price_and_credit_limit(): void
    {
        $company = Customer::query()->create(['name' => 'Cty QĐ', 'phone' => '0912000004', 'customer_type' => 'company', 'credit_limit' => 5000000]);
        $this->actingAs($this->advisor);

        Livewire::test(EditPart::class, ['record' => $this->part->id])->assertFormFieldDisabled('selling_price')->set('data.selling_price', 1000)->call('save');
        Livewire::test(EditCustomer::class, ['record' => $company->id])->assertFormFieldDisabled('credit_limit')->set('data.credit_limit', 20000000)->call('save');
        $this->assertSame([200000, 5000000], [(int) $this->part->refresh()->selling_price, (int) $company->refresh()->credit_limit]);

        config(['garage.policies.advisor_edits_selling_price' => true, 'garage.policies.advisor_edits_credit_limit' => true]);
        Livewire::test(EditPart::class, ['record' => $this->part->id])->fillForm(['selling_price' => 190000])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditCustomer::class, ['record' => $company->id])->fillForm(['credit_limit' => 6000000])->call('save')->assertHasNoFormErrors();
        $this->assertSame([190000, 6000000], [(int) $this->part->refresh()->selling_price, (int) $company->refresh()->credit_limit]);
    }

    public function test_5_opening_cash_different_from_the_last_count_needs_a_reason(): void
    {
        $cash = app(CashService::class);
        $open = $cash->currentOpenSession() ?? $cash->openSession($this->admin->id, 1226000);
        $cash->closeSession($open, $this->admin->id, 1226000);

        Livewire::test(ListCashSessions::class)->callAction('openSession', ['opening_balance' => 500000])->assertHasActionErrors(['note']);
        $this->assertNull($cash->currentOpenSession());

        Livewire::test(ListCashSessions::class)->callAction('openSession', ['opening_balance' => 500000, 'note' => 'Chủ rút'])->assertHasNoActionErrors();
        $this->assertSame('Chủ rút (Thiếu 726.000 đ so với ca trước)', $cash->currentOpenSession()->note);

        $cash->closeSession($cash->currentOpenSession(), $this->admin->id, 500000);
        Livewire::test(ListCashSessions::class)->callAction('openSession', ['opening_balance' => 500000])->assertHasNoActionErrors();
    }

    public function test_6_voiding_a_refund_restores_invoice_stock_and_cash(): void
    {
        $cash = app(CashService::class);
        $session = $cash->currentOpenSession() ?? $cash->openSession($this->admin->id, 0);
        $order = $this->order($this->vehicle('51Q-006.01'), parts: 2);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::Cash, 1512000);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);
        $before = $session->fresh()->computedExpectedBalance();
        $note = app(CreditNoteService::class)->issue($invoice, 1000000, 'Gõ nhầm', $this->admin->id, restock: true);
        $this->assertSame(10, $this->part->refresh()->stock_quantity);

        $this->actingAs($this->advisor);
        $this->assertFalse($this->advisor->can('void', $note));
        $this->actingAs($this->admin);
        Livewire::test(ListCreditNotes::class)->callTableAction('void', $note, ['reason' => 'Thừa một số 0'])->assertHasNoTableActionErrors();

        $this->assertSame([CreditNoteStatus::Void, 'Thừa một số 0'], [$note->refresh()->status, $note->void_reason]);
        $this->assertSame([1512000.0, 0.0], [(float) $invoice->refresh()->paid_amount, (float) $invoice->credited_amount]);
        $this->assertSame(8, $this->part->refresh()->stock_quantity);
        $this->assertSame($before, $session->fresh()->computedExpectedBalance());

        try {
            app(CreditNoteService::class)->void($note, 'Lần nữa', $this->admin->id);
            $this->fail('Phiếu đã hủy không hủy lần hai.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('đã được hủy rồi', $exception->getMessage());
        }

        // Hàng hoàn kho đã dùng cho xe khác thì không hủy được.
        $second = app(CreditNoteService::class)->issue($invoice, 100000, 'PCL', $this->admin->id, restock: true, refundMethod: PaymentMethod::BankTransfer);
        $this->part->update(['stock_quantity' => 1]);
        $this->expectExceptionMessage('Hàng đã dùng cho xe khác');
        app(CreditNoteService::class)->void($second, 'PCL', $this->admin->id);
    }

    public function test_7_refund_list_filters_by_day_and_exports(): void
    {
        $invoice = app(WorkOrderService::class)->issueInvoice(tap($this->order($this->vehicle('51Q-007.01')), fn (WorkOrder $order) => app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id)), PaymentMethod::BankTransfer, 1080000);
        $old = app(CreditNoteService::class)->issue($invoice, 100000, 'Cũ', $this->admin->id);
        $old->update(['issued_at' => Carbon::parse('2026-11-30 23:30', self::TZ)->utc()]);
        $new = app(CreditNoteService::class)->issue($invoice, 200000, 'Mới', $this->admin->id);

        Livewire::test(ListCreditNotes::class)
            ->filterTable('issued_at', ['from' => '2026-12-01', 'until' => '2026-12-31'])
            ->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old])
            ->callAction('export')->assertFileDownloaded();
    }

    public function test_8_contract_discount_is_deducted_from_labor_only(): void
    {
        $vehicle = $this->vehicle('51Q-008.01', ['customer_type' => 'company', 'phone' => '0912000008']);
        FleetContract::query()->create(['customer_id' => $vehicle->customer_id, 'code' => 'QD-8', 'name' => 'QĐ', 'starts_at' => '2026-12-01', 'discount_percent' => 15, 'payment_terms_days' => 30, 'is_active' => true]);
        $order = $this->order($vehicle, parts: 2);
        $this->assertSame([150000.0, 1350000.0], [(float) $order->discount_amount, (float) $order->final_amount]);

        // Mức hợp đồng 15% cao hơn mức của cố vấn (10%) nhưng không bị chặn; giảm thêm thì cộng vào và giữ nguyên khi lưu lại.
        $this->actingAs($this->advisor);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->assertSee('máy tự trừ 150.000 đ')->set('data.discount_amount', 200000)->call('save')->assertHasNoFormErrors();
        $this->assertSame(200000.0, (float) $order->refresh()->discount_amount);
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame(200000.0, (float) $order->refresh()->discount_amount);

        // Đã duyệt thì giữ mức lúc duyệt, dù hợp đồng tắt sau đó.
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        FleetContract::query()->update(['is_active' => false]);
        app(WorkOrderService::class)->recalculateTotals($order->refresh());
        $this->assertSame(200000.0, (float) $order->refresh()->discount_amount);

        // Lệnh lập trước khi có tính năng này: cố vấn đã tự nhập, máy không trừ thêm.
        FleetContract::query()->update(['is_active' => true]);
        WorkOrder::query()->whereKey($order->id)->update(['status' => WorkOrderStatus::Delivered]);
        $legacy = $this->order($vehicle);
        WorkOrder::query()->whereKey($legacy->id)->update(['contract_discount_amount' => null, 'discount_amount' => 100000]);
        app(WorkOrderService::class)->recalculateTotals($legacy->refresh());
        $this->assertSame(100000.0, (float) $legacy->refresh()->discount_amount);

        config(['garage.policies.contract_discount' => 'all']);
        $this->assertSame(210000.0, (float) $this->order($vehicle, parts: 2)->discount_amount);
        config(['garage.policies.contract_discount' => 'manual']);
        $this->assertSame(0.0, (float) $this->order($vehicle)->discount_amount);
    }

    public function test_9_active_contracts_of_one_company_cannot_overlap(): void
    {
        $company = Customer::query()->create(['name' => 'Cty QĐ 9', 'phone' => '0912000009', 'customer_type' => 'company']);
        $data = ['customer_id' => $company->id, 'name' => 'QĐ', 'discount_percent' => 0, 'payment_terms_days' => 30, 'is_active' => true];
        FleetContract::query()->create($data + ['code' => 'QD-CU', 'starts_at' => '2026-01-01', 'ends_at' => '2027-06-30']);

        Livewire::test(CreateFleetContract::class)->fillForm($data + ['code' => 'QD-MOI', 'starts_at' => '2027-06-30'])->call('create')->assertHasFormErrors(['starts_at']);
        Livewire::test(CreateFleetContract::class)->fillForm($data + ['code' => 'QD-MOI', 'starts_at' => '2027-07-01'])->call('create')->assertHasNoFormErrors();

        config(['garage.policies.allow_overlapping_contracts' => true]);
        Livewire::test(CreateFleetContract::class)->fillForm($data + ['code' => 'QD-CHONG', 'starts_at' => '2027-01-01'])->call('create')->assertHasNoFormErrors();
    }

    public function test_13_and_14_petty_cash_and_refunds_reach_the_monthly_result(): void
    {
        $finance = app(FinancialReportService::class);
        $order = $this->order($this->vehicle('51Q-014.01'), parts: 2);
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 1512000);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);
        WorkOrder::query()->whereKey($order->id)->update(['delivered_at' => Carbon::parse('2026-11-20 10:00', self::TZ)->utc()]);
        [$november, $december] = [$finance->monthlyPnL('2026-11'), $finance->monthlyPnL('2026-12')];

        app(CreditNoteService::class)->issue($invoice, 540000, 'PCL', $this->admin->id, restock: true);
        $this->assertSame($november['delivered_gross_profit'], $finance->monthlyPnL('2026-11')['delivered_gross_profit']);
        // Trừ 500.000 đ chưa gồm VAT, cộng lại 200.000 đ giá vốn của hàng đã về kho.
        $this->assertEqualsWithDelta($december['delivered_gross_profit'] - 300000, $finance->monthlyPnL('2026-12')['delivered_gross_profit'], 0.01);

        // Bảng điều khiển ghi cùng một số.
        Livewire::test(ProfitLeakageWidget::class)->assertSee(VietnameseMoney::format($finance->monthlyPnL('2026-12')['delivered_gross_profit']));

        config(['garage.policies.refund_month' => 'delivery']);
        $this->assertEqualsWithDelta($november['delivered_gross_profit'] - 300000, $finance->monthlyPnL('2026-11')['delivered_gross_profit'], 0.01);

        $cash = app(CashService::class);
        $session = $cash->currentOpenSession() ?? $cash->openSession($this->admin->id, 1000000);
        $cash->recordMovement($session, CashMovementDirection::In, 500000, CashMovementCategory::Adjustment, $this->admin->id);
        $costs = $finance->monthlyPnL('2026-12')['operating_expenses'];
        $cash->recordMovement($session, CashMovementDirection::Out, 77000, CashMovementCategory::PettyExpense, $this->admin->id);
        $this->assertEqualsWithDelta($costs + 77000, $finance->monthlyPnL('2026-12')['operating_expenses'], 0.01);
        config(['garage.policies.petty_cash_in_expenses' => false]);
        $this->assertSame(0.0, $finance->monthlyPnL('2026-12')['petty_cash']);
    }

    public function test_15_revenue_follows_the_day_money_arrives(): void
    {
        $day = fn (string $date): float => CollectedRevenue::byDay(Carbon::parse($date, self::TZ), Carbon::parse($date, self::TZ))[$date] ?? 0.0;
        $order = $this->order($this->vehicle('51Q-015.01'));
        app(WorkOrderService::class)->approveWorkOrder($order, $this->admin->id);
        $today = $day('2026-12-30');
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00', self::TZ)->utc());
        $before = $day('2026-12-22');
        $invoice = app(WorkOrderService::class)->issueInvoice($order, PaymentMethod::BankTransfer, 380000);
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00', self::TZ)->utc());
        app(WorkOrderService::class)->recordPayment($invoice, 700000);

        $this->assertSame([$before + 380000, $today + 700000], [$day('2026-12-22'), $day('2026-12-30')]);
        $this->assertSame([380000.0, 700000.0], InvoicePayment::query()->where('invoice_id', $invoice->id)->pluck('amount')->map(fn ($amount): float => (float) $amount)->all());

        app(CreditNoteService::class)->issue($invoice->refresh(), 100000, 'PCL', $this->admin->id);
        $this->assertSame($today + 600000, $day('2026-12-30'));
        Livewire::test(GarageStatsOverviewWidget::class)->assertSee(number_format($today + 600000, 0, ',', '.').' đ');

        config(['garage.policies.revenue_date' => 'invoice']);
        $this->assertGreaterThanOrEqual(980000.0, $day('2026-12-22'));
    }

    public function test_16_and_17_odd_odometer_and_past_promise_are_questioned(): void
    {
        $vehicle = $this->vehicle('51Q-016.01');
        $form = fn (array $data) => Livewire::test(QuickReception::class)->fillForm($data + ['license_plate' => $vehicle->license_plate]);

        $form(['reception_odo' => 150000])->call('receive')->assertHasFormErrors(['odo_confirmed']);
        $form(['reception_odo' => 10500, 'promised_at' => '2026-12-29 10:00'])->call('receive')->assertHasFormErrors(['promised_at']);
        $this->assertFalse($vehicle->workOrders()->exists());
        $form(['reception_odo' => 150000, 'odo_confirmed' => true, 'promised_at' => '2026-12-30 17:00'])->call('receive')->assertHasNoFormErrors();
        $order = $vehicle->workOrders()->sole();
        $this->assertSame([150000, '2026-12-30 10:00:00'], [$order->reception_odo, $order->promised_at->toDateTimeString()]);

        // Giờ hẹn đã lưu mà nay trễ thì vẫn sửa lệnh được, không bị hỏi lại số km cũ.
        Carbon::setTestNow(Carbon::parse('2026-12-31 10:00', self::TZ)->utc());
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->set('data.customer_request', 'Trễ')->call('save')->assertHasNoFormErrors();

        // Xe mới: chỉ hỏi khi số lớn vô lý.
        Livewire::test(QuickReception::class)->fillForm(['license_plate' => '51Q-016.99', 'phone' => '0912000016', 'reception_odo' => 1500000])->call('receive')->assertHasFormErrors(['odo_confirmed']);
        Livewire::test(QuickReception::class)->fillForm(['license_plate' => '51Q-016.99', 'phone' => '0912000016', 'reception_odo' => 150000])->call('receive')->assertHasNoFormErrors();

        config(['garage.policies.odo_jump_km' => 0, 'garage.policies.block_past_promise' => false]);
        $other = $this->vehicle('51Q-016.02');
        Livewire::test(QuickReception::class)->fillForm(['license_plate' => $other->license_plate, 'reception_odo' => 1500000, 'promised_at' => '2026-12-01 10:00'])->call('receive')->assertHasNoFormErrors();
    }

    public function test_18_delivered_order_only_keeps_notes_open(): void
    {
        $vehicle = $this->vehicle('51Q-018.01');
        $order = $this->deliver($this->order($vehicle));
        $vehicle->update(['current_odo' => 20000]);
        $other = $this->vehicle('51Q-018.02');
        $this->actingAs($this->advisor);

        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->assertFormFieldDisabled('vehicle_id')->assertFormFieldDisabled('reception_odo')->assertFormFieldEnabled('technical_diagnosis')
            ->set('data.vehicle_id', $other->id)->set('data.technical_diagnosis', 'Ghi thêm')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([$vehicle->id, 'Ghi thêm', 10000], [$order->refresh()->vehicle_id, $order->technical_diagnosis, $order->reception_odo]);
        $this->assertSame(1, $order->items()->count());

        // Xe đã chạy thêm: ODO cũ trên lệnh nhỏ hơn ODO hiện tại, vẫn phải lưu được ghi chú.
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->set('data.technical_diagnosis', 'Ghi lần hai')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Ghi lần hai', 10000], [$order->refresh()->technical_diagnosis, $order->reception_odo]);

        config(['garage.policies.delivered_order_edit' => 'none']);
        $this->assertFalse($this->advisor->can('update', $order));
        $this->assertTrue($this->advisor->can('update', $this->order($other)));
    }

    public function test_19_and_20_board_asks_before_approving_and_warns_when_parts_are_missing(): void
    {
        $this->part->update(['stock_quantity' => 0]);
        $order = $this->order($this->vehicle('51Q-019.01'), parts: 1);
        $board = Livewire::test(WorkshopBoard::class);

        $board->call('moveOrder', $order->id, WorkshopBoardService::QC)->assertActionMounted('confirmMove');
        $this->assertSame(WorkOrderStatus::Quoted, $order->refresh()->status);
        $board->callMountedAction();
        $this->assertSame(WorkOrderStatus::Qc, $order->refresh()->status);

        $board->call('moveOrder', $order->id, WorkshopBoardService::WAITING_PARTS);
        $board->call('moveOrder', $order->id, WorkshopBoardService::IN_PROGRESS)->assertNotified($order->code.': đã chuyển nhưng kho vẫn thiếu hàng');
        $this->assertSame(WorkshopBoardService::IN_PROGRESS, WorkshopBoardService::columnFor($order->refresh()));

        config(['garage.policies.board_confirm_quote' => false]);
        $board->call('moveOrder', $order->id, WorkshopBoardService::QUOTED);
        $this->assertSame(WorkOrderStatus::Quoted, $order->refresh()->status);
    }

    public function test_21_and_30_warranty_card_is_reusable_and_redo_counts_for_the_first_technician(): void
    {
        $helper = User::query()->where('email', 'tech2@gara.vn')->firstOrFail();
        $order = $this->deliver($this->order($this->vehicle('51Q-021.01')));
        $card = WarrantyCard::query()->where('work_order_id', $order->id)->firstOrFail();
        $redoOf = fn (User $user): int => collect(app(PayrollService::class)->technicianSummary('2026-12'))->firstWhere('technician.id', $user->id)['redo'];
        $before = [$redoOf($this->technician), $redoOf($helper)];

        $redo = app(WarrantyService::class)->openClaim($card, $this->advisor->id, 'Kêu', 10500);
        $redo->items()->update(['technician_id' => $helper->id]);
        $this->assertSame(WarrantyCardStatus::Claimed, $card->refresh()->status);
        $this->deliver($redo);
        $this->assertSame(WarrantyCardStatus::Active, $card->refresh()->status);
        $this->assertSame([$before[0] + 1, $before[1]], [$redoOf($this->technician), $redoOf($helper)]);

        config(['garage.policies.redo_counts_for' => 'redo', 'garage.policies.warranty_reusable' => false]);
        $this->assertSame([$before[0], $before[1] + 1], [$redoOf($this->technician), $redoOf($helper)]);
        $this->deliver(app(WarrantyService::class)->openClaim($card, $this->advisor->id, 'Lại kêu', 11000));
        $this->assertSame(WarrantyCardStatus::Claimed, $card->refresh()->status);
    }

    public function test_22_and_23_maintenance_counts_from_the_last_service_and_includes_40k(): void
    {
        $vehicle = $this->vehicle('51Q-022.01');
        $service = $this->order($vehicle, ['status' => WorkOrderStatus::Delivered]);
        $visit = $this->order($vehicle, ['status' => WorkOrderStatus::Delivered], labor: 0);
        WorkOrder::query()->whereKey($service->id)->update(['created_at' => now()->subDays(100)]);
        WorkOrder::query()->whereKey($visit->id)->update(['created_at' => now()->subDays(30)]);

        $due = fn (): array => [Vehicle::query()->findOrFail($vehicle->id)->isMaintenanceDue(), Vehicle::query()->maintenanceDue()->whereKey($vehicle->id)->exists()];
        $this->assertTrue($service->refresh()->countsAsOilService());
        $this->assertSame([true, true], $due());
        config(['garage.policies.maintenance_counts_from' => 'visit']);
        $this->assertSame([false, false], $due());
    }

    public function test_24_messages_about_the_customers_own_business_ignore_consent_by_default(): void
    {
        $vehicle = $this->vehicle('51Q-024.01');
        $create = fn (string $at) => app(AppointmentService::class)->create(['vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id, 'scheduled_start' => Carbon::parse($at, self::TZ)->utc()], $this->admin->id);
        $this->assertNotNull(app(AppointmentService::class)->queueReminder($create('2027-01-05 09:00'))->id);

        config(['garage.policies.service_messages_need_consent' => true]);
        $this->expectExceptionMessage('chưa đồng ý nhận tin');
        app(AppointmentService::class)->queueReminder($create('2027-01-06 09:00'));
    }

    public function test_25_26_and_27_who_may_see_phones_feedback_and_supplier_debt(): void
    {
        $vehicle = $this->vehicle('51Q-025.01', ['phone' => '0987654321']);
        $this->order($vehicle);

        $this->actingAs($this->technician);
        foreach (['/admin/vehicles/'.$vehicle->id, '/admin/workshop-board'] as $url) {
            $this->get($url)->assertOk()->assertSee($vehicle->license_plate)->assertDontSee('0987654321');
        }
        $this->get('/admin/customer-feedback')->assertForbidden();
        config(['garage.policies.technician_sees_phone' => true, 'garage.policies.technician_sees_feedback' => true]);
        $this->get('/admin/workshop-board')->assertSee('0987654321');
        $this->get('/admin/customer-feedback')->assertOk();

        $this->flushSession()->actingAs($this->advisor);
        $this->get('/admin/workshop-board')->assertSee('0987654321');
        $this->get(SupplierBillResource::getUrl())->assertForbidden();
        config(['garage.policies.advisor_sees_supplier_debt' => true]);
        $this->get(SupplierBillResource::getUrl())->assertOk();
    }

    public function test_28_free_warranty_orders_do_not_raise_the_approval_rate(): void
    {
        $order = $this->deliver($this->order($this->vehicle('51Q-028.01')));
        $rate = fn (): array => array_intersect_key(collect(app(AdvisorKpiService::class)->monthly('2026-12'))->firstWhere('advisor.id', $this->advisor->id), ['quoted' => 0, 'approved' => 0]);
        $before = $rate();
        $this->deliver(app(WarrantyService::class)->openClaim(WarrantyCard::query()->where('work_order_id', $order->id)->firstOrFail(), $this->advisor->id, 'Kêu', 10500));
        $this->assertSame($before, $rate());
        config(['garage.policies.warranty_in_approval_rate' => true]);
        $this->assertSame($before['quoted'] + 1, $rate()['quoted']);
    }

    public function test_31_people_who_left_cannot_sign_in_or_be_picked_but_stay_on_old_orders(): void
    {
        $order = $this->order($this->vehicle('51Q-031.01'));
        $key = 'record-'.$order->items->sole()->id;
        Livewire::test(EditUser::class, ['record' => $this->technician->id])->fillForm(['is_active' => false])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditUser::class, ['record' => $this->admin->id])->assertFormFieldDisabled('is_active');

        // Lệnh cũ có tên người đó vẫn lưu được; lệnh khác không chọn được nữa.
        Livewire::test(EditWorkOrder::class, ['record' => $order->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->technician->id, $order->items()->sole()->technician_id);
        $other = $this->order($this->vehicle('51Q-031.02'));
        $other->items()->update(['technician_id' => null]);
        $line = 'record-'.$other->items()->sole()->id;
        Livewire::test(EditWorkOrder::class, ['record' => $other->id])->set("data.items.{$line}.technician_id", $this->technician->id)->call('save')->assertHasFormErrors();

        $this->assertFalse($this->technician->refresh()->canAccessPanel(Filament::getPanel('admin')));
        $this->actingAs($this->technician)->get('/admin/my-jobs')->assertRedirect(route('filament.admin.auth.login'));
        $this->assertGuest();
        $this->assertNotEmpty($key);
        $this->assertSame(UserRole::Technician, $this->technician->role);
    }

    private function purchase(int $quantity, int $received): PurchaseOrder
    {
        $supplier = Supplier::query()->create(['code' => 'QD-NCC'.random_int(1, 99999), 'name' => 'NCC QĐ', 'payment_terms_days' => 0, 'is_active' => true]);
        $order = PurchaseOrder::query()->create(['code' => app(PurchasingService::class)->nextPurchaseOrderCode(), 'supplier_id' => $supplier->id, 'status' => PurchaseOrderStatus::Draft, 'created_by' => $this->admin->id]);
        $line = $order->items()->create(['part_id' => $this->part->id, 'quantity_ordered' => $quantity, 'quantity_received' => 0, 'unit_cost' => 100000]);
        app(PurchasingService::class)->markOrdered($order);
        app(PurchasingService::class)->receiveFromPurchaseOrder($order->refresh(), $this->admin->id, [$line->id => ['quantity' => $received]], 'QD-'.$order->id);

        return $order->refresh();
    }

    public function test_32_a_partly_delivered_order_can_be_closed(): void
    {
        $order = $this->purchase(4, 3);
        $this->part->update(['stock_quantity' => 0, 'min_stock_alert' => 5]);
        $incoming = fn (): int => (int) (collect(app(ReorderService::class)->suggestions())->firstWhere('part.id', $this->part->id)['incoming'] ?? 0);
        $this->assertSame(1, $incoming());

        Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->callAction('closeOrder', ['reason' => 'Hết hàng'])->assertHasNoActionErrors();
        $this->assertSame([PurchaseOrderStatus::Closed, 'Hết hàng', 0], [$order->refresh()->status, $order->close_reason, $incoming()]);
        $this->expectExceptionMessage('không nhận hàng được');
        app(PurchasingService::class)->receiveFromPurchaseOrder($order, $this->admin->id);
    }

    public function test_33_repeated_supplier_invoice_is_questioned(): void
    {
        $order = $this->purchase(4, 3);
        $number = GoodsReceipt::query()->where('purchase_order_id', $order->id)->value('invoice_no_supplier');
        $form = ['supplier_id' => $order->supplier_id, 'invoice_no_supplier' => ' '.mb_strtolower($number).' ', 'vat_rate' => 8, 'lines' => [['part_id' => $this->part->id, 'quantity' => 1, 'unit_cost' => 100000]]];

        Livewire::test(CreateGoodsReceipt::class)->fillForm($form)->call('create')->assertHasFormErrors(['duplicate_confirmed']);
        Livewire::test(CreateGoodsReceipt::class)->fillForm($form + ['duplicate_confirmed' => true])->call('create')->assertHasNoFormErrors();
        // Đợt giao tiếp của cùng đơn mua thì không hỏi.
        $this->assertNull(app(PurchasingService::class)->duplicateInvoice(0, $number));
        GoodsReceipt::query()->whereNull('purchase_order_id')->where('supplier_id', $order->supplier_id)->update(['cancelled_at' => now()]);
        $this->assertNull(app(PurchasingService::class)->duplicateInvoice($order->supplier_id, $number, $order->id));

        config(['garage.policies.duplicate_supplier_invoice' => 'block']);
        $this->expectExceptionMessage('đã nhập ở phiếu');
        app(PurchasingService::class)->receiveGoods($order->supplier, [['part_id' => $this->part->id, 'quantity' => 1, 'unit_cost' => 1]], $this->admin->id, invoiceNo: $number);
    }

    public function test_34_a_mistyped_receipt_can_be_cancelled_until_it_is_paid(): void
    {
        $supplier = Supplier::query()->create(['code' => 'QD-34', 'name' => 'NCC 34', 'payment_terms_days' => 7, 'is_active' => true]);
        $receive = fn (): GoodsReceipt => app(PurchasingService::class)->receiveGoods($supplier, [['part_id' => $this->part->id, 'quantity' => 100, 'unit_cost' => 150000]], $this->admin->id);
        $receipt = $receive();
        $this->assertSame(110, $this->part->refresh()->stock_quantity);

        $this->assertFalse($this->advisor->can('cancel', $receipt));
        Livewire::test(ViewGoodsReceipt::class, ['record' => $receipt->id])->callAction('cancelReceipt', ['reason' => 'Gõ nhầm'])->assertHasNoActionErrors();
        $this->part->refresh();
        $this->assertSame([10, 100000.0], [$this->part->stock_quantity, round((float) $this->part->cost_price)]);
        $this->assertFalse(SupplierBill::query()->where('goods_receipt_id', $receipt->id)->exists());
        $this->assertSame('Gõ nhầm', $receipt->refresh()->cancel_reason);

        // Đơn mua mở lại để nhập đúng số.
        $order = $this->purchase(4, 4);
        app(PurchasingService::class)->cancelGoodsReceipt($order->goodsReceipts()->sole(), 'PCL', $this->admin->id);
        $this->assertSame([PurchaseOrderStatus::Ordered, 0.0], [$order->refresh()->status, (float) $order->items()->sole()->quantity_received]);

        $paid = $receive();
        app(PurchasingService::class)->recordSupplierPayment($paid->bill, 100000, SupplierPaymentMethod::BankTransfer, $this->admin->id);
        $this->expectExceptionMessage('đã trả tiền cho nhà cung cấp');
        app(PurchasingService::class)->cancelGoodsReceipt($paid, 'PCL', $this->admin->id);
    }

    public function test_35_pay_now_bills_become_overdue_the_next_day(): void
    {
        $bill = GoodsReceipt::query()->where('purchase_order_id', $this->purchase(1, 1)->id)->sole()->bill;
        $state = fn (): array => [$bill->refresh()->isOverdue(), SupplierBill::query()->overdue()->whereKey($bill->id)->exists()];
        $bill->update(['bill_date' => '2026-12-30']);
        $this->assertSame([false, false], $state());
        $bill->update(['bill_date' => '2026-12-29']);
        $this->assertSame([true, true], $state());
        config(['garage.policies.pay_now_becomes_overdue' => false]);
        $this->assertSame([false, false], $state());
    }
}
