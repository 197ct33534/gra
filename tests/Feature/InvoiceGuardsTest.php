<?php

namespace Tests\Feature;

use App\Enums\CashMovementDirection;
use App\Enums\EInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\BankTransaction;
use App\Models\CashMovement;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Service;
use App\Models\User;
use App\Services\CashService;
use App\Services\CreditNoteService;
use App\Services\FinancialReportService;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hóa đơn & công nợ: thu tiền, hoàn tiền, tìm kiếm (PCL HD-C02, C06, C10, C12, C13, C14).
 */
class InvoiceGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $advisor;

    private User $admin;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['garage.cash.require_open_session_for_cash' => true]);
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->part = Part::query()->create(['sku' => 'PCL-NHOT', 'name' => 'PCL Nhớt', 'unit' => 'Lít', 'category_id' => Part::query()->value('category_id'), 'stock_quantity' => 10, 'cost_price' => 100000, 'selling_price' => 200000]);
        $this->actingAs($this->admin);
        app(CashService::class)->openSession($this->admin->id, 1000000);
    }

    private function invoice(string $plate, PaymentMethod $method, float $paid, bool $withPart = false, bool $deliver = false): Invoice
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => $plate, 'phone' => '0912940101', 'customer_name' => 'PCL Khách hoá đơn', 'reception_odo' => 10000], $this->advisor->id);
        $order->items()->create($withPart
            ? ['item_type' => 'part', 'item_id' => $this->part->id, 'quantity' => 4, 'unit_price' => 200000]
            : ['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 450000]);
        $service = app(WorkOrderService::class);
        $service->recalculateTotals($order);
        $service->approveWorkOrder($order, $this->advisor->id);
        $invoice = $service->issueInvoice($order, $method, $paid);

        if ($deliver) {
            $service->completeDelivery($order->refresh(), $this->advisor->id);
        }

        return $invoice->refresh();
    }

    private function refund(Invoice $invoice, float $amount, bool $restock = false, ?PaymentMethod $method = null): CreditNote
    {
        return app(CreditNoteService::class)->issue($invoice, $amount, 'Khách phàn nàn', $this->admin->id, $restock, refundMethod: $method);
    }

    public function test_invoice_is_found_by_plate_phone_and_customer_name(): void
    {
        $invoice = $this->invoice('94P-001.01', PaymentMethod::BankTransfer, 0);
        $other = Invoice::query()->whereKeyNot($invoice->id)->firstOrFail();

        foreach (['94p00101', '0912 940 101', 'PCL Khách hoá', $invoice->invoice_number, $invoice->workOrder->code] as $search) {
            Livewire::actingAs($this->advisor)->test(ListInvoices::class)
                ->searchTable($search)
                ->assertCanSeeTableRecords([$invoice])
                ->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_each_payment_can_use_its_own_method(): void
    {
        $invoice = $this->invoice('94P-001.02', PaymentMethod::BankTransfer, 200000);
        $transfers = BankTransaction::query()->where('invoice_id', $invoice->id)->count();

        Livewire::actingAs($this->advisor)->test(ListInvoices::class)
            ->callTableAction('recordPayment', $invoice, ['amount' => 286000, 'payment_method' => PaymentMethod::Cash->value])
            ->assertHasNoTableActionErrors();

        $invoice->refresh();
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(PaymentMethod::BankTransfer, $invoice->payment_method);
        $this->assertStringContainsString('thu 286.000 đ (Tiền mặt)', (string) $invoice->notes);
        $this->assertSame($transfers, BankTransaction::query()->where('invoice_id', $invoice->id)->count());
        $this->assertEquals(286000, CashMovement::query()->where('reference_id', $invoice->id)->where('reference_type', $invoice->getMorphClass())->sum('amount'));

        // Chưa thu lần nào thì phương thức của hóa đơn theo lần thu đầu tiên.
        $unpaid = $this->invoice('94P-001.03', PaymentMethod::BankTransfer, 0);
        app(WorkOrderService::class)->recordPayment($unpaid, 486000, method: PaymentMethod::Cash);
        $this->assertSame(PaymentMethod::Cash, $unpaid->refresh()->payment_method);
    }

    public function test_refund_does_not_turn_into_a_debt_and_leaves_the_drawer(): void
    {
        $invoice = $this->invoice('94P-001.04', PaymentMethod::Cash, 486000);
        $this->refund($invoice, 100000);
        $invoice->refresh();

        $this->assertSame('486000.00', $invoice->total_amount);
        $this->assertSame('100000.00', $invoice->credited_amount);
        $this->assertSame([386000.0, 0.0], [$invoice->amountDue(), $invoice->outstandingAmount()]);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $out = CashMovement::query()->where('reference_id', $invoice->id)->where('direction', CashMovementDirection::Out)->sole();
        $this->assertSame('100000.00', $out->amount);
        $this->assertFalse(collect(app(FinancialReportService::class)->agingReceivables()['rows'])->contains(fn (array $row): bool => $row['invoice']->is($invoice)));

        // Trả lại bằng chuyển khoản thì két không đổi.
        $this->refund($invoice, 50000, method: PaymentMethod::BankTransfer);
        $this->assertSame(1, CashMovement::query()->where('reference_id', $invoice->id)->where('direction', CashMovementDirection::Out)->count());
        $this->assertSame(0.0, $invoice->refresh()->outstandingAmount());
    }

    public function test_refund_on_a_part_paid_invoice_keeps_the_remaining_debt(): void
    {
        $invoice = $this->invoice('94P-001.05', PaymentMethod::BankTransfer, 200000);
        $this->refund($invoice, 100000);

        $this->assertSame(286000.0, $invoice->refresh()->outstandingAmount());
        $this->assertSame(PaymentStatus::PartiallyPaid, $invoice->payment_status);
    }

    public function test_cash_refund_needs_an_open_session(): void
    {
        $invoice = $this->invoice('94P-001.06', PaymentMethod::Cash, 486000);
        app(CashService::class)->closeSession(app(CashService::class)->currentOpenSession(), $this->admin->id, 1486000);

        $this->expectException(DomainException::class);
        $this->refund($invoice, 100000);
    }

    public function test_parts_go_back_to_stock_once_and_only_after_they_left(): void
    {
        $notDelivered = $this->invoice('94P-001.07', PaymentMethod::BankTransfer, 864000, withPart: true);
        try {
            $this->refund($notDelivered, 100000, restock: true);
            $this->fail('Hàng chưa xuất thì không có gì để hoàn kho.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('chưa xuất khỏi kho', $exception->getMessage());
        }
        $this->assertSame(10, $this->part->refresh()->stock_quantity);
        $this->assertSame('864000.00', $notDelivered->refresh()->paid_amount);

        $delivered = $this->invoice('94P-001.08', PaymentMethod::BankTransfer, 864000, withPart: true, deliver: true);
        $this->assertSame(6, $this->part->refresh()->stock_quantity);
        $first = $this->refund($delivered, 100000, restock: true);
        $this->assertSame(10, $this->part->refresh()->stock_quantity);

        try {
            $this->refund($delivered, 100000, restock: true);
            $this->fail('Không được hoàn kho hai lần.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString($first->code, $exception->getMessage());
        }
        $this->assertSame(10, $this->part->refresh()->stock_quantity);

        // Hoàn thêm tiền mà không hoàn kho thì vẫn được.
        $this->refund($delivered, 100000);
        $this->assertSame('200000.00', $delivered->refresh()->credited_amount);
    }

    public function test_advisor_confirms_before_issuing_the_tax_invoice(): void
    {
        $invoice = $this->invoice('94P-001.09', PaymentMethod::BankTransfer, 486000);

        $page = Livewire::actingAs($this->advisor)->test(ListInvoices::class)->mountTableAction('issueEInvoice', $invoice);
        $this->assertNotSame(EInvoiceStatus::Issued, $invoice->refresh()->einvoice_status);

        $page->callMountedTableAction();
        $this->assertSame(EInvoiceStatus::Issued, $invoice->refresh()->einvoice_status);
    }

    public function test_old_refunds_are_repaired_by_the_migration(): void
    {
        $invoice = $this->invoice('94P-001.10', PaymentMethod::BankTransfer, 486000);
        $this->refund($invoice, 100000);
        // Trạng thái sai của bản cũ: chỉ giảm số đã thu.
        $invoice->refresh()->forceFill(['credited_amount' => 0, 'payment_status' => PaymentStatus::PartiallyPaid])->save();

        (require database_path('migrations/2026_12_29_150000_add_credited_amount_to_invoices.php'))->backfill();

        $invoice->refresh();
        $this->assertSame('100000.00', $invoice->credited_amount);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
    }
}
