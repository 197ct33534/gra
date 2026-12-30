<?php

namespace Tests\Feature;

use App\Enums\EInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\VatReport;
use App\Filament\Widgets\InsuranceReceivableWidget;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AccountingExportService;
use App\Services\CreditNoteService;
use App\Services\FinancialReportService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Báo cáo VAT, Tuổi nợ và lãi gộp: biên tháng, doanh thu chưa VAT, tuổi nợ (PCL VAT-C03, C04, C08, C09; TNL-C01 đến C05, C07, C08, C10, C13).
 */
class AccountingReportsGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private FinancialReportService $finance;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 16:00:00', self::TZ));
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->finance = app(FinancialReportService::class);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bill(string $number, string $date): SupplierBill
    {
        return SupplierBill::query()->create([
            'supplier_id' => Supplier::query()->value('id'), 'bill_number' => $number, 'bill_date' => $date, 'due_date' => null,
            'vat_rate' => 8, 'amount_before_vat' => 100000, 'vat_amount' => 8000, 'total_amount' => 108000, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function invoice(string $number, string $localTime, array $data = []): Invoice
    {
        $invoice = Invoice::query()->create($data + [
            'invoice_number' => $number, 'work_order_id' => WorkOrder::query()->value('id'), 'total_amount' => 1080000, 'paid_amount' => 0,
            'payment_method' => PaymentMethod::BankTransfer, 'payment_status' => 'unpaid', 'vat_rate' => 8, 'amount_before_vat' => 1000000, 'vat_amount' => 80000,
        ]);
        $invoice->forceFill(['created_at' => Carbon::parse($localTime, self::TZ)->utc()])->save();

        return $invoice;
    }

    public function test_bills_and_expenses_of_the_last_day_belong_to_the_month(): void
    {
        foreach (['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'] as $date) {
            $this->bill('B-'.$date, $date);
            OperatingExpense::query()->create(['expense_date' => $date, 'category' => 'Khác', 'description' => 'Chi '.$date, 'amount' => 50000]);
        }

        $page = Livewire::test(VatReport::class)->set('data.from', '2026-11-01')->set('data.to', '2026-11-30');
        $this->assertSame(['B-2026-11-01', 'B-2026-11-30'], $page->instance()->inputBills()->pluck('bill_number')->all());

        $this->assertEqualsWithDelta(100000.0, $this->finance->monthlyPnL('2026-11')['operating_expenses'], 0.01);
        $this->assertSame(['Chi 2026-11-01', 'Chi 2026-11-30'], $this->finance->monthlyOperatingExpenses('2026-11')->pluck('description')->all());

        ob_start();
        app(AccountingExportService::class)->monthlyPurchaseCsv('2026-11')->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringContainsString('B-2026-11-30', $csv);
        $this->assertStringNotContainsString('B-2026-10-31', $csv);
    }

    public function test_revenue_excludes_vat_so_revenue_minus_cost_is_gross_profit(): void
    {
        $order = WorkOrder::query()->where('code', 'RO-20261019-001')->firstOrFail();
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);

        $pnl = $this->finance->monthlyPnL('2026-12');
        $this->assertGreaterThan(0, $pnl['delivered_revenue']);
        $this->assertEqualsWithDelta($pnl['delivered_gross_profit'], $pnl['delivered_revenue'] - $pnl['delivered_cogs'], 0.01);

        // Xe giao trước khi app biết tính lãi gộp: tính từ giá vốn trên lệnh, không coi như lãi 0.
        WorkOrder::query()->where('status', WorkOrderStatus::Delivered)->update(['gross_profit' => null]);
        $old = $this->finance->monthlyPnL('2026-12');
        $this->assertEqualsWithDelta($pnl['delivered_gross_profit'], $old['delivered_gross_profit'], 0.01);
    }

    public function test_debt_age_counts_calendar_days_and_supplier_age_starts_at_the_bill_date(): void
    {
        Invoice::query()->delete();
        SupplierBill::query()->delete();
        // 23:00 ngày 28/11 tới 16:00 ngày 29/12: chưa đủ 31 x 24 giờ nhưng đã sang ngày thứ 31.
        $this->invoice('INV-31', '2026-11-28 23:00:00', ['payer_type' => 'insurance', 'payer_name' => 'Bảo hiểm A']);
        $row = $this->finance->agingReceivables()['rows'][0];
        $this->assertSame(31, $row['days']);
        $this->assertSame('31_60', $row['bucket']);
        Livewire::test(InsuranceReceivableWidget::class)->assertSee('31 ngày');

        $this->bill('B-OLD', '2026-10-20');
        $row = $this->finance->agingPayables()['rows'][0];
        $this->assertSame(70, $row['days']);
        $this->assertSame('61_90', $row['bucket']);
    }

    public function test_due_date_edit_confirms_and_reports_an_invoice_paid_meanwhile(): void
    {
        $invoice = $this->invoice('INV-DUE', '2026-12-20 09:00:00');
        $page = Livewire::test(FinancialReports::class)
            ->callAction('editDueDate', data: ['due_date' => '2027-01-10'], arguments: ['id' => $invoice->id])
            ->assertNotified('Đã lưu hạn thanh toán');
        $this->assertSame('2027-01-10', $invoice->refresh()->due_date?->toDateString());

        $page->mountAction('editDueDate', ['id' => $invoice->id]);
        app(WorkOrderService::class)->recordPayment($invoice, 1080000);
        $page->setActionData(['due_date' => '2027-02-01'])->callMountedAction()->assertNotified('Hóa đơn đã thu đủ, không còn hạn để sửa');
        $this->assertSame('2027-01-10', $invoice->refresh()->due_date?->toDateString());
        $page->mountAction('editDueDate', ['id' => $invoice->id])->assertOk();
    }

    public function test_expense_of_another_month_opens_that_month_and_a_second_delete_is_reported(): void
    {
        $page = Livewire::test(FinancialReports::class)
            ->callAction('addExpense', data: ['expense_date' => '2026-11-05', 'category' => 'Khác', 'description' => 'PCL chi bù', 'amount' => 90000])
            ->assertHasNoActionErrors()
            ->assertSet('month', '2026-11')
            ->assertSee('PCL chi bù');

        $expense = OperatingExpense::query()->where('description', 'PCL chi bù')->sole();
        $page->callAction('deleteExpense', arguments: ['id' => $expense->id])->assertNotified('Đã xóa chi phí vận hành');
        $page->callAction('deleteExpense', arguments: ['id' => $expense->id])->assertNotified('Khoản chi này đã được xóa');
    }

    public function test_reports_show_refunds_canceled_einvoices_and_a_clear_period_error(): void
    {
        $refunded = $this->invoice('INV-REFUND', '2026-12-10 09:00:00', ['paid_amount' => 1080000, 'payment_status' => 'paid']);
        app(CreditNoteService::class)->issue($refunded, 540000, 'Hoàn một nửa', $this->admin->id);
        $this->invoice('INV-CANCELED', '2026-12-11 09:00:00', ['einvoice_status' => EInvoiceStatus::Canceled, 'einvoice_issued_at' => now(), 'einvoice_canceled_at' => now()]);

        $page = Livewire::test(VatReport::class)
            ->assertSeeText('Đã hoàn lại khách trong kỳ 540.000 đ')
            ->assertSee('HĐĐT đã hủy');
        $this->assertSame('HĐĐT đã hủy', $page->instance()->report()['sections']['Đầu ra']['rows']->firstWhere('code', 'INV-CANCELED')['date_source']);
        $page->set('data.from', '2026-12-31')->set('data.to', '2026-12-01')->call('applyPeriod')
            ->assertHasErrors(['data.to'])->assertSee('Đến ngày phải bằng hoặc sau Từ ngày.');

        // Lãi gộp không gồm VAT nên khoản hoàn cũng trừ theo số chưa gồm VAT.
        $this->assertEqualsWithDelta(500000.0, $this->finance->monthlyPnL('2026-12')['refunded'], 0.01);
        $this->assertEqualsWithDelta(0.0, $this->finance->monthlyPnL('2026-11')['refunded'], 0.01);
        Livewire::test(FinancialReports::class)->assertSee('Đã hoàn lại khách');
    }
}
