<?php

namespace Tests\Feature;

use App\Enums\BankTransactionStatus;
use App\Enums\PaymentMethod;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\TechnicianPayroll;
use App\Filament\Pages\TechnicianTimeClock;
use App\Filament\Pages\WorkshopBoard;
use App\Filament\Resources\BankTransactions\Pages\ListBankTransactions;
use App\Models\BankTransaction;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\PayrollService;
use App\Services\TimeClockService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollAndTimeClockSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00', 'Asia/Ho_Chi_Minh'));
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_counter_bank_transfer_payment_creates_matched_bank_transaction_once(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $order = WorkOrder::query()->where('code', 'RO-20261019-002')->firstOrFail();
        $service = app(WorkOrderService::class);
        $service->approveWorkOrder($order, $admin->id);

        $invoice = $service->issueInvoice($order, PaymentMethod::BankTransfer, 500000, 'Khách chuyển tại quầy');

        $first = BankTransaction::query()->where('invoice_id', $invoice->id)->sole();
        $this->assertSame(BankTransactionStatus::Matched, $first->status);
        $this->assertSame('500000.00', $first->amount);
        $this->assertSame('500000.00', $first->matched_amount);

        // Thu phần còn lại tại quầy tạo thêm 1 giao dịch đối soát khớp phần còn lại.
        $remaining = $invoice->fresh()->outstandingAmount();
        $service->recordPayment($invoice->fresh(), $remaining, 'Thanh toán nốt phần còn lại');

        $this->assertSame(2, BankTransaction::query()->where('invoice_id', $invoice->id)->count());
        $this->assertEqualsWithDelta(
            (float) $invoice->total_amount,
            (float) BankTransaction::query()->where('invoice_id', $invoice->id)->sum('matched_amount'),
            0.01,
        );

        Livewire::test(ListBankTransactions::class)
            ->callAction('export')
            ->assertFileDownloaded();
    }

    public function test_webhook_after_counter_payment_needs_review_and_cannot_credit_twice(): void
    {
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $order = WorkOrder::where('code', 'RO-20261019-002')->firstOrFail();
        $service = app(WorkOrderService::class);
        $service->approveWorkOrder($order, $admin->id);
        $invoice = $service->issueInvoice($order, PaymentMethod::BankTransfer, 100000);
        $payload = ['id' => 'review-1', 'transferAmount' => 100000, 'content' => $invoice->invoice_number];
        $bank = app(\App\Services\BankReconciliationService::class);
        $transfer = $bank->ingestSepay($payload);
        $this->assertSame(BankTransactionStatus::Unmatched, $transfer->status);
        $this->assertSame($transfer->id, $bank->ingestSepay($payload)->id);
        $this->assertSame('100000.00', $invoice->refresh()->paid_amount);

        $bank->matchToInvoice($transfer, $invoice, $admin->id);
        $this->assertSame('200000.00', $invoice->refresh()->paid_amount);
        $this->expectException(\DomainException::class);
        $service->recordPayment($invoice, 100000);
    }

    public function test_payroll_includes_base_salary_allowances_deductions_and_actual_hours(): void
    {
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $tech1 = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        // Ghi nhận chấm công trên lệnh trước khi bàn giao.
        $ro1 = WorkOrder::query()->where('code', 'RO-20261019-001')->firstOrFail();
        $ro1->update(['status' => WorkOrderStatus::InProgress]);
        $serviceItem = $ro1->items()->where('item_type', 'service')->firstOrFail();
        $clock = app(TimeClockService::class);
        $clock->start($tech1, $ro1, $serviceItem->id);
        $open = $clock->openLogFor($tech1);
        $open->started_at = now()->subMinutes(45);
        $open->save();
        $clock->stop($tech1);

        app(WorkOrderService::class)->completeDelivery($ro1, $admin->id);

        Livewire::test(TechnicianPayroll::class)
            ->callAction('editAdjustment', data: [
                'base_salary' => 8000000,
                'allowances' => 500000,
                'deductions' => 200000,
            ], arguments: [
                'technician_id' => $tech1->id,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('8.000.000 đ')
            ->call('exportExcel')
            ->assertFileDownloaded('bang-luong-tho-2026-10.xlsx');

        $summary = collect(app(PayrollService::class)->technicianSummary('2026-10'))
            ->firstWhere('technician.id', $tech1->id);

        $this->assertGreaterThanOrEqual(45, $summary['actual_minutes']);
        $this->assertSame(8000000.0, $summary['base_salary']);
        $this->assertSame(500000.0, $summary['allowances']);
        $this->assertSame(200000.0, $summary['deductions']);
        $this->assertEqualsWithDelta(
            8000000 + 500000 + $summary['payout'] - 200000,
            $summary['total_pay'],
            0.01,
        );
        $this->assertGreaterThan(0, app(PayrollService::class)->totalPayrollCost('2026-10'));
    }

    public function test_short_shifts_keep_minutes_on_clock_and_payroll(): void
    {
        $this->assertSame('0 giờ 00 phút', TimeClockService::formatMinutes(0));
        $this->assertSame('25 giờ 07 phút', TimeClockService::formatMinutes(1507));
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $tech = User::where('email', 'tech1@gara.vn')->firstOrFail();
        $order = WorkOrder::where('code', 'RO-20261019-001')->firstOrFail();
        $order->update(['status' => WorkOrderStatus::InProgress]);
        $item = $order->items()->where('item_type', 'service')->firstOrFail();
        $item->update(['technician_id' => $tech->id]);
        $clock = app(TimeClockService::class);
        $clock->start($tech, $order, $item->id);
        $this->travel(2)->minutes();
        $clock->stop($tech);

        Livewire::actingAs($tech)->test(TechnicianTimeClock::class)->assertSee('0 giờ 02 phút');
        Livewire::actingAs($admin)->test(TechnicianTimeClock::class)->assertSee('0 giờ 02 phút');
        app(WorkOrderService::class)->completeDelivery($order, $admin->id);
        Livewire::actingAs($admin)->test(TechnicianPayroll::class)->assertSee('0 giờ 02 phút');
    }

    public function test_technician_time_clock_and_workshop_board_assign_lift(): void
    {
        $tech1 = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $ro2 = WorkOrder::query()->where('code', 'RO-20261019-002')->firstOrFail();
        $ro2->update(['status' => WorkOrderStatus::InProgress]);
        $ro2->items()->update(['technician_id' => $tech1->id]);

        Livewire::actingAs($tech1)
            ->test(TechnicianTimeClock::class)
            ->call('startClock', $ro2->id)
            ->call('stopClock')
            ->assertSee($ro2->code);

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        Livewire::actingAs($admin)
            ->test(WorkshopBoard::class)
            ->call('assignLift', $ro2->id, 'Cầu 3')
            ->assertSee('Cầu 3');

        $this->assertSame('Cầu 3', $ro2->fresh()->lift_bay);
    }
}
