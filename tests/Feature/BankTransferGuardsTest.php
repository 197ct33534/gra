<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\BankTransactionStatus;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\EInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\BankTransactions\BankTransactionResource;
use App\Filament\Resources\BankTransactions\Pages\ListBankTransactions;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\ActivityLog;
use App\Models\BankTransaction;
use App\Models\CustomerMessage;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Services\QuickReceptionService;
use App\Services\WalletService;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tiền chuyển khoản: gán, gỡ, bỏ qua, tìm kiếm (PCL CK-C06 đến C11, C13, C14).
 */
class BankTransferGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $advisor;

    private BankReconciliationService $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->bank = app(BankReconciliationService::class);
        $this->actingAs($this->advisor);
    }

    private function invoice(int $number): Invoice
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => '92P-001.0'.$number, 'phone' => '091292010'.$number, 'customer_name' => 'Khách Số'.$number, 'reception_odo' => 10000], $this->advisor->id);
        $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1, 'unit_price' => 450000]);
        $service = app(WorkOrderService::class);
        $service->recalculateTotals($order);
        $service->approveWorkOrder($order, $this->advisor->id);

        return $service->issueInvoice($order, PaymentMethod::BankTransfer, 0)->refresh();
    }

    private function transfer(float $amount, string $content, string $type = 'in'): BankTransaction
    {
        return $this->bank->ingestSepay(['transferType' => $type] + BankReconciliationService::fakeSepayPayload($amount, $content));
    }

    public function test_owner_takes_a_wrong_match_back(): void
    {
        $wrong = $this->invoice(1);
        $right = $this->invoice(2);
        $transfer = $this->transfer(600000, 'TT '.$wrong->workOrder->code);
        $customer = $wrong->workOrder->vehicle->customer;
        $this->assertSame('114000.00', $customer->refresh()->wallet_balance);

        Livewire::actingAs($this->advisor)->test(ListBankTransactions::class)->assertTableActionHidden('unmatch', $transfer);
        Livewire::actingAs($this->admin)->test(ListBankTransactions::class)
            ->callTableAction('unmatch', $transfer, data: ['reason' => ''])->assertHasTableActionErrors(['reason' => 'required']);
        Livewire::actingAs($this->admin)->test(ListBankTransactions::class)
            ->callTableAction('unmatch', $transfer, data: ['reason' => 'Gán nhầm khách'])->assertHasNoTableActionErrors()->assertNotified();

        $wrong->refresh();
        $this->assertSame(['0.00', PaymentStatus::Unpaid], [$wrong->paid_amount, $wrong->payment_status]);
        $this->assertStringContainsString('Gán nhầm khách', (string) $wrong->notes);
        $this->assertSame('0.00', $customer->refresh()->wallet_balance);
        $transfer->refresh();
        $this->assertSame([BankTransactionStatus::Unmatched, null, '0.00'], [$transfer->status, $transfer->invoice_id, $transfer->matched_amount]);
        $this->assertStringContainsString($wrong->invoice_number, (string) $transfer->note);
        $this->assertSame(1, ActivityLog::query()->where('event', ActivityEvent::BankMatchUndone)->count());
        // Tin "đã nhận tiền" chưa gửi thì không gửi nữa.
        $this->assertSame(CustomerMessageStatus::Skipped, CustomerMessage::query()->where('invoice_id', $wrong->id)->where('type', CustomerMessageType::PaymentReceipt)->sole()->status);

        $this->bank->matchToInvoice($transfer, $right, $this->admin->id);
        $this->assertSame(PaymentStatus::Paid, $right->refresh()->payment_status);
    }

    public function test_a_match_that_was_already_used_cannot_be_taken_back(): void
    {
        $invoice = $this->invoice(1);
        $transfer = $this->transfer(600000, 'TT '.$invoice->workOrder->code);
        $blocked = function (string $message) use ($transfer, $invoice): void {
            try {
                $this->bank->unmatch($transfer->refresh(), 'Nhầm', $this->admin->id);
                $this->fail($message);
            } catch (DomainException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
            $this->assertSame(BankTransactionStatus::Matched, $transfer->refresh()->status);
            $this->assertSame('486000.00', $invoice->refresh()->paid_amount);
        };

        $invoice->refresh()->forceFill(['einvoice_status' => EInvoiceStatus::Issued])->save();
        $blocked('hóa đơn điện tử');
        $invoice->forceFill(['einvoice_status' => null])->save();

        // Khách đã tiêu phần chuyển thừa trong ví.
        app(WalletService::class)->applyToInvoice($this->secondInvoiceOf($invoice), 100000, $this->admin->id);
        $blocked('đã dùng');

        // Khoản ghi tại quầy không phải do gán nhầm.
        $counter = $this->invoice(3);
        app(WorkOrderService::class)->recordPayment($counter, 486000);
        $this->expectException(DomainException::class);
        $this->bank->unmatch(BankTransaction::query()->where('invoice_id', $counter->id)->sole(), 'Nhầm', $this->admin->id);
    }

    private function secondInvoiceOf(Invoice $invoice): Invoice
    {
        $second = $this->invoice(4);
        $second->workOrder->vehicle->update(['customer_id' => $invoice->workOrder->vehicle->customer_id]);

        return $second->refresh();
    }

    public function test_ignored_transfer_can_be_restored_but_outgoing_money_cannot(): void
    {
        $transfer = $this->transfer(150000, 'khong ro');
        $outgoing = $this->transfer(70000, 'tra tien phu tung', 'out');
        $page = Livewire::actingAs($this->advisor)->test(ListBankTransactions::class);

        $page->callTableAction('ignore', $transfer, data: ['reason' => 'NCC hoàn'])->assertNotified();
        $this->assertSame(BankTransactionStatus::Ignored, $transfer->refresh()->status);
        $page->assertTableActionHidden('restore', $outgoing)->callTableAction('restore', $transfer)->assertNotified();
        $this->assertSame(BankTransactionStatus::Unmatched, $transfer->refresh()->status);
        $this->assertStringContainsString('NCC hoàn', (string) $transfer->note);

        $page->assertTableColumnFormattedStateSet('amount', '-70.000 đ', $outgoing)->assertTableColumnFormattedStateSet('amount', '150.000 đ', $transfer);
        $this->assertSame(-70000.0, $outgoing->signedAmount());
    }

    public function test_note_names_the_invoice_already_paid_at_the_counter(): void
    {
        $counter = $this->invoice(1);
        app(WorkOrderService::class)->recordPayment($counter, 486000);
        $same = $this->transfer(486000, 'TT '.$counter->workOrder->code);
        $this->assertSame(BankTransactionStatus::Unmatched, $same->status);
        $this->assertStringContainsString('Có khoản thu cùng số tiền tại quầy cho '.$counter->invoice_number, (string) $same->note);

        $extra = $this->transfer(100000, 'TT '.$counter->workOrder->code);
        $this->assertStringContainsString('Hóa đơn '.$counter->invoice_number.' trong nội dung đã thu đủ', (string) $extra->note);
        $this->assertSame('486000.00', $counter->refresh()->paid_amount);
    }

    public function test_invoice_picker_and_table_search_like_the_counter_does(): void
    {
        $invoice = $this->invoice(1);
        $this->invoice(2);
        foreach (['Khách Số1', '0912920101', '92p00101', $invoice->invoice_number, $invoice->workOrder->code] as $search) {
            $this->assertSame([$invoice->id], array_keys(BankTransactionResource::invoiceOptions($search)), $search);
        }
        $this->assertStringContainsString('Khách Số1', BankTransactionResource::invoiceOptions()[$invoice->id]);

        $transfer = $this->transfer(486000, 'TT '.$invoice->workOrder->code);
        $other = $this->transfer(1000, 'khac');
        $this->assertSame([], BankTransactionResource::invoiceOptions('92P00101'));
        foreach (['Khách Số1', '0912920101', '92P00101', $invoice->invoice_number, $transfer->reference_code, $transfer->content] as $search) {
            Livewire::test(ListBankTransactions::class)->searchTable($search)->assertCanSeeTableRecords([$transfer])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_a_stale_tab_is_told_that_the_transfer_was_handled(): void
    {
        $first = $this->invoice(1);
        $second = $this->invoice(2);
        $transfer = $this->transfer(486000, 'khong ro');
        $match = Livewire::test(ListBankTransactions::class)->mountTableAction('matchPhone', $transfer)->setTableActionData(['invoice_id' => $second->id]);
        $ignore = Livewire::test(ListBankTransactions::class)->mountTableAction('ignorePhone', $transfer);
        $this->bank->matchToInvoice($transfer, $first);

        $match->callMountedTableAction()->assertNotified();
        $ignore->callMountedTableAction()->assertNotified();
        $this->assertSame('0.00', $second->refresh()->paid_amount);
        $this->assertSame(BankTransactionStatus::Matched, $transfer->refresh()->status);
    }

    public function test_links_open_the_right_record_only(): void
    {
        $invoice = $this->invoice(1);
        $this->invoice(2);
        $transfer = $this->transfer(486000, 'TT '.$invoice->workOrder->code);
        $page = Livewire::test(ListBankTransactions::class);
        $url = $page->instance()->getTable()->getColumn('invoice.invoice_number')->record($transfer->load('invoice'))->getUrl();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        Livewire::withQueryParams($query)->test(ListInvoices::class)->assertCanSeeTableRecords([$invoice])->assertCountTableRecords(1);

        // Không còn link nào dùng tên tham số cũ (Filament bỏ qua, mở ra cả danh sách).
        foreach (glob(app_path('Filament/Resources/*/*.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression("/'table(Search|Filters)' =>/", (string) file_get_contents($file), $file);
        }
    }
}
