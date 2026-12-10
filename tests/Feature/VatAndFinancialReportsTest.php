<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SupplierBillStatus;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\VatReport;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\FinancialReportService;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class VatAndFinancialReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_vat_report_sorts_invoices_and_bills_and_respects_timezone_range(): void
    {
        $this->seed();

        $tz = (string) config('garage.timezone');
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        // Clear existing invoices/bills so sorting & boundary tests are deterministic.
        Invoice::query()->delete();
        SupplierBill::query()->delete();

        $order = WorkOrder::query()->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $supplier->update(['tax_code' => '0312345678']);

        // 01/05 00:30 Asia/Ho_Chi_Minh == 30/04 17:30 UTC (inside May in VN timezone).
        $earlyMay = Carbon::create(2026, 5, 1, 0, 30, 0, $tz);
        $midMay = Carbon::create(2026, 5, 15, 10, 0, 0, $tz);
        $aprilEnd = Carbon::create(2026, 4, 30, 23, 50, 0, $tz);

        $invLater = Invoice::query()->create([
            'invoice_number' => 'INV-MAY-2',
            'work_order_id' => $order->id,
            'total_amount' => 1080000,
            'paid_amount' => 1080000,
            'payment_method' => PaymentMethod::Cash,
            'payment_status' => PaymentStatus::Paid,
            'vat_rate' => 8,
            'amount_before_vat' => 1000000,
            'vat_amount' => 80000,
        ]);
        $invLater->forceFill(['created_at' => $midMay->copy()->utc()])->save();

        $invEarly = Invoice::query()->create([
            'invoice_number' => 'INV-MAY-1',
            'work_order_id' => $order->id,
            'total_amount' => 540000,
            'paid_amount' => 540000,
            'payment_method' => PaymentMethod::Cash,
            'payment_status' => PaymentStatus::Paid,
            'vat_rate' => 8,
            'amount_before_vat' => 500000,
            'vat_amount' => 40000,
        ]);
        $invEarly->forceFill(['created_at' => $earlyMay->copy()->utc()])->save();

        $invOutOfRange = Invoice::query()->create([
            'invoice_number' => 'INV-APR-END',
            'work_order_id' => $order->id,
            'total_amount' => 200000,
            'paid_amount' => 200000,
            'payment_method' => PaymentMethod::Cash,
            'payment_status' => PaymentStatus::Paid,
            'vat_rate' => 8,
            'amount_before_vat' => 185185,
            'vat_amount' => 14815,
        ]);
        $invOutOfRange->forceFill(['created_at' => $aprilEnd->copy()->utc()])->save();

        SupplierBill::query()->create([
            'supplier_id' => $supplier->id,
            'bill_number' => 'BILL-MAY-2',
            'bill_date' => '2026-05-20',
            'vat_rate' => 8,
            'amount_before_vat' => 400000,
            'vat_amount' => 32000,
            'total_amount' => 432000,
            'paid_amount' => 0,
            'status' => SupplierBillStatus::Unpaid,
        ]);

        SupplierBill::query()->create([
            'supplier_id' => $supplier->id,
            'bill_number' => 'BILL-MAY-1',
            'bill_date' => '2026-05-03',
            'vat_rate' => 8,
            'amount_before_vat' => 200000,
            'vat_amount' => 16000,
            'total_amount' => 216000,
            'paid_amount' => 0,
            'status' => SupplierBillStatus::Unpaid,
        ]);

        $component = Livewire::test(VatReport::class)
            ->set('data.from', '2026-05-01')
            ->set('data.to', '2026-05-31')
            ->call('applyPeriod');

        $report = $component->instance()->report();

        $this->assertSame(['INV-MAY-1', 'INV-MAY-2'], $report['sections']['Đầu ra']['rows']->pluck('code')->all());
        $this->assertSame(['BILL-MAY-1', 'BILL-MAY-2'], $report['sections']['Đầu vào']['rows']->pluck('code')->all());
        $this->assertEqualsWithDelta(72000.0, $report['net'], 0.01);
        $this->assertSame('0312345678', $report['sections']['Đầu vào']['rows']->first()['tax']);

        $invEarly->forceFill(['einvoice_issued_at' => Carbon::parse('2026-05-31 17:00:00', 'UTC')])->save();
        $this->assertSame(['INV-MAY-2'], $component->instance()->outputInvoices()->pluck('invoice_number')->all());
        $component->set('data.to', '2026-06-30')->set('data.from', '2026-06-01');
        $this->assertSame(['INV-MAY-1'], $component->instance()->outputInvoices()->pluck('invoice_number')->all());
    }

    public function test_due_date_override_and_overdue_days_use_the_local_calendar(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'admin@gara.vn')->firstOrFail());
        $invoice = Invoice::create([
            'invoice_number' => 'INV-AR-DUE',
            'work_order_id' => WorkOrder::firstOrFail()->id,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'payment_method' => PaymentMethod::BankTransfer,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        Livewire::test(FinancialReports::class)
            ->callAction('editDueDate', data: ['due_date' => '2026-12-01'], arguments: ['id' => $invoice->id])
            ->assertHasNoActionErrors()->assertSee('01/12/2026');
        $report = app(FinancialReportService::class)->agingReceivables(Carbon::parse('2026-12-02 17:01:00', 'UTC'));
        $row = collect($report['rows'])->firstWhere('invoice.id', $invoice->id);
        $this->assertSame(2, $row['overdue_days']);
    }

    public function test_vat_zero_reason_modal_updates_invoice_and_exports_excel(): void
    {
        $this->seed();

        $tz = (string) config('garage.timezone');
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $order = WorkOrder::query()->firstOrFail();
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV-VAT0-TEST',
            'work_order_id' => $order->id,
            'total_amount' => 1000000,
            'paid_amount' => 1000000,
            'payment_method' => PaymentMethod::BankTransfer,
            'payment_status' => PaymentStatus::Paid,
            'vat_rate' => 0,
            'amount_before_vat' => 1000000,
            'vat_amount' => 0,
        ]);

        $from = now($tz)->startOfMonth()->toDateString();
        $to = now($tz)->endOfMonth()->toDateString();

        Livewire::test(VatReport::class)
            ->assertSee('Cần xác minh căn cứ áp dụng 0%')
            ->callAction('editReason', data: [
                'vat_zero_reason' => 'Dịch vụ thuộc đối tượng 0% theo chứng từ số 01',
            ], arguments: [
                'id' => $invoice->id,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Dịch vụ thuộc đối tượng 0% theo chứng từ số 01')
            ->call('exportExcel')
            ->assertFileDownloaded('vat-'.$from.'-'.$to.'.xlsx');

        $this->assertSame(
            'Dịch vụ thuộc đối tượng 0% theo chứng từ số 01',
            $invoice->fresh()->vat_zero_reason,
        );
    }

    public function test_non_admin_cannot_access_vat_or_financial_reports(): void
    {
        $this->seed();

        $tech = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $this->actingAs($tech);

        $this->get('/admin/vat-report')->assertForbidden();
        $this->get('/admin/financial-reports')->assertForbidden();
    }

    public function test_financial_reports_renamed_and_computes_net_profit_with_operating_expenses(): void
    {
        $this->seed();

        $this->assertSame('Tuổi nợ và lãi gộp', FinancialReports::getNavigationLabel());

        $month = PayrollService::currentMonth();
        $tz = (string) config('garage.timezone');
        $inMonthDate = now($tz)->startOfMonth()->addDays(2)->toDateString();
        $otherMonthDate = now($tz)->startOfMonth()->subMonth()->toDateString();

        $baseline = app(FinancialReportService::class)->monthlyPnL($month);
        $this->assertArrayHasKey('delivered_revenue', $baseline);
        $this->assertArrayHasKey('delivered_gross_profit', $baseline);
        $this->assertArrayHasKey('payroll_cost', $baseline);
        $this->assertArrayHasKey('operating_expenses', $baseline);
        $this->assertArrayHasKey('total_operating_cost', $baseline);
        $this->assertArrayHasKey('net_profit', $baseline);

        OperatingExpense::query()->create([
            'expense_date' => $inMonthDate,
            'category' => 'Mặt bằng',
            'description' => 'Thuê xưởng tháng',
            'amount' => 15000000,
        ]);

        OperatingExpense::query()->create([
            'expense_date' => $inMonthDate,
            'category' => 'Điện nước',
            'description' => 'Hóa đơn điện',
            'amount' => 2500000,
        ]);

        // Tháng khác không được cộng vào tháng hiện tại.
        OperatingExpense::query()->create([
            'expense_date' => $otherMonthDate,
            'category' => 'Marketing',
            'description' => 'Quảng cáo tháng trước',
            'amount' => 9999999,
        ]);

        $updated = app(FinancialReportService::class)->monthlyPnL($month);

        $this->assertEqualsWithDelta(17500000.0, $updated['operating_expenses'], 0.01);
        $this->assertEqualsWithDelta(
            $updated['payroll_cost'] + 17500000.0,
            $updated['total_operating_cost'],
            0.01,
        );
        $this->assertEqualsWithDelta(
            $updated['delivered_gross_profit'] - $updated['payroll_cost'] - 17500000.0,
            $updated['net_profit'],
            0.01,
        );
    }

    public function test_financial_reports_crud_operating_expenses_and_exports_excel_and_pdf(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $month = PayrollService::currentMonth();
        $tz = (string) config('garage.timezone');
        $expenseDate = now($tz)->startOfMonth()->addDay()->toDateString();

        $component = Livewire::test(FinancialReports::class)
            ->assertSee('Tuổi nợ và lãi gộp')
            ->assertSee('Lãi gộp')
            ->assertSee('kết quả tháng (xe đã bàn giao)')
            ->callAction('addExpense', data: [
                'expense_date' => $expenseDate,
                'category' => 'Dụng cụ',
                'description' => 'Mua bộ tuýp mới',
                'amount' => 1200000,
                'note' => 'Thanh toán chuyển khoản',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Mua bộ tuýp mới');

        $expense = OperatingExpense::query()->where('description', 'Mua bộ tuýp mới')->firstOrFail();
        $this->assertSame($admin->id, $expense->created_by);

        $component->call('exportExcel')
            ->assertFileDownloaded('tuoi-no-lai-gop-'.$month.'.xlsx');

        $component->call('exportPdf')
            ->assertFileDownloaded('bao-cao-tai-chinh-'.$month.'-'.now($tz)->format('d-m-Y').'.pdf');

        $component->callAction('deleteExpense', arguments: ['id' => $expense->id])
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('operating_expenses', ['id' => $expense->id]);
    }
}
