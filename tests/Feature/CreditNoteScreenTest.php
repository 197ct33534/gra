<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\FleetContracts\Pages\ListFleetContracts;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\FleetContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\CashService;
use App\Services\CreditNoteService;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phiếu điều chỉnh giảm: chủ gara nhìn phiếu phải biết hoàn bao nhiêu, cho ai, ai lập, vì sao (PCL DCG-C01, C04 đến C07).
 */
class CreditNoteScreenTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Khách trả lại lọc nhớt vì lắp sai loại, đã kiểm tra và thống nhất giảm cho khách';

    private User $admin;

    private User $advisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['garage.cash.require_open_session_for_cash' => true]);
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
        app(CashService::class)->openSession($this->admin->id, 1000000);
    }

    private function invoice(int $number): Invoice
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => '91P-001.0'.$number, 'phone' => '091291010'.$number, 'customer_name' => 'Khách Hoàn'.$number, 'reception_odo' => 10000], $this->advisor->id);
        $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 450000]);
        $service = app(WorkOrderService::class);
        $service->recalculateTotals($order);
        $service->approveWorkOrder($order, $this->advisor->id);

        return $service->issueInvoice($order, PaymentMethod::BankTransfer, 486000)->refresh();
    }

    private function refund(Invoice $invoice, float $amount = 100000, ?PaymentMethod $method = PaymentMethod::Cash): CreditNote
    {
        return app(CreditNoteService::class)->issue($invoice, $amount, self::REASON, $this->admin->id, notes: 'Biên bản số 12', refundMethod: $method);
    }

    public function test_list_shows_the_amount_customer_author_and_method(): void
    {
        $note = $this->refund($this->invoice(1));

        Livewire::actingAs($this->advisor)->test(ListCreditNotes::class)
            ->assertTableColumnFormattedStateSet('amount', '100.000 đ', $note)
            ->assertSee(['Khách Hoàn1', '91P-001.01', $this->admin->name, 'Tiền mặt']);
        $this->assertSame(PaymentMethod::Cash, $note->refresh()->refund_method);

        // Không chọn cách trả thì theo cách khách đã trả hóa đơn.
        $this->assertSame(PaymentMethod::BankTransfer, $this->refund($this->invoice(2), method: null)->refund_method);
    }

    public function test_full_reason_and_extra_note_can_be_read(): void
    {
        $note = $this->refund($this->invoice(1));

        Livewire::actingAs($this->advisor)->test(ListCreditNotes::class)
            ->mountTableAction('view', $note)
            ->assertMountedActionModalSee([self::REASON, 'Biên bản số 12', '100.000 đ', $this->admin->name]);
    }

    public function test_slip_is_found_the_way_the_counter_asks(): void
    {
        $note = $this->refund($this->invoice(1));
        $other = $this->refund($this->invoice(2));

        foreach ([$note->code, $note->invoice->invoice_number, $note->workOrder->code, '91p00101', '0912910101', 'Khách Hoàn1'] as $search) {
            Livewire::test(ListCreditNotes::class)->searchTable($search)->assertCanSeeTableRecords([$note])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_invoice_number_opens_that_invoice(): void
    {
        $note = $this->refund($this->invoice(1));
        $this->invoice(2);
        $url = Livewire::test(ListCreditNotes::class)->instance()->getTable()->getColumn('invoice.invoice_number')->record($note->load('invoice'))->getUrl();
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        Livewire::withQueryParams($query)->test(ListInvoices::class)->assertCanSeeTableRecords([$note->invoice])->assertCountTableRecords(1);
    }

    public function test_migration_recovers_the_method_of_old_slips(): void
    {
        $cash = $this->refund($this->invoice(1));
        $transfer = $this->refund($this->invoice(2), method: PaymentMethod::BankTransfer);
        $unknown = $this->refund($this->invoice(3), method: PaymentMethod::BankTransfer);
        $unknown->invoice->forceFill(['notes' => 'Credit note: -100.000 đ — '.self::REASON])->save();
        CreditNote::query()->update(['refund_method' => null]);

        (require database_path('migrations/2026_12_29_160000_add_refund_method_to_credit_notes.php'))->backfill();

        $this->assertSame([PaymentMethod::Cash, PaymentMethod::BankTransfer, null], [$cash->refresh()->refund_method, $transfer->refresh()->refund_method, $unknown->refresh()->refund_method]);
        Livewire::test(ListCreditNotes::class)->assertSee('Chưa rõ cách trả');
    }

    public function test_fleet_contract_credit_limit_is_not_blank(): void
    {
        $contract = FleetContract::query()->create(['customer_id' => Customer::query()->value('id'), 'code' => 'PCL-DX', 'name' => 'Đội xe', 'starts_at' => now()->toDateString(), 'credit_limit' => 5000000]);

        Livewire::test(ListFleetContracts::class)->assertTableColumnFormattedStateSet('credit_limit', '5.000.000 đ', $contract);
    }
}
