<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\FinancialReports;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\OperatingExpense;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ActivityLogger;
use App\Services\CreditNoteService;
use App\Services\QuoteApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Nhật ký thao tác: lọc theo ngày Việt Nam, tìm theo biển số, ghi đúng người (PCL NK-C04, C05, C06, C08 đến C11).
 */
class ActivityLogGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_date_filter_uses_the_local_day(): void
    {
        $order = WorkOrder::query()->firstOrFail();
        $log = ActivityLogger::log(ActivityEvent::DiscountChanged, $order, 'Lúc 00:30 sáng');
        $log->forceFill(['created_at' => Carbon::parse('2026-12-10 00:30:00', 'Asia/Ho_Chi_Minh')->utc()])->save();

        Livewire::test(ListActivityLogs::class)
            ->filterTable('created_at', ['from' => '2026-12-10', 'until' => '2026-12-10'])
            ->assertCanSeeTableRecords([$log])
            ->filterTable('created_at', ['from' => '2026-12-09', 'until' => '2026-12-09'])
            ->assertCanNotSeeTableRecords([$log]);
    }

    public function test_search_finds_the_plate_and_the_person_and_a_deleted_order_has_no_link(): void
    {
        $order = WorkOrder::query()->with('vehicle')->where('code', 'RO-20261019-002')->firstOrFail();
        $invoice = Invoice::query()->with('workOrder.vehicle')->firstOrFail();
        ActivityLog::query()->delete();
        $onOrder = ActivityLogger::log(ActivityEvent::PriceChanged, $order, 'Sửa đơn giá A');
        $onInvoice = ActivityLogger::log(ActivityEvent::PaymentRecorded, $invoice, 'Thu thêm B');

        Livewire::test(ListActivityLogs::class)
            ->searchTable(str_replace(['-', '.'], '', $order->vehicle->license_plate))->assertCanSeeTableRecords([$onOrder])->assertCanNotSeeTableRecords([$onInvoice])
            ->searchTable($invoice->workOrder->vehicle->license_plate)->assertCanSeeTableRecords([$onInvoice])
            ->searchTable('RO-20261019-002')->assertCanSeeTableRecords([$onOrder])
            ->searchTable($this->admin->name)->assertCanSeeTableRecords([$onOrder, $onInvoice])
            ->searchTable(null)->assertSeeHtml('/admin/work-orders/'.$order->id);

        $order->delete();
        Livewire::test(ListActivityLogs::class)->assertCanSeeTableRecords([$onOrder])->assertDontSeeHtml('/admin/work-orders/'.$order->id);
    }

    public function test_people_named_in_the_log_cannot_be_deleted(): void
    {
        $person = User::query()->create(['name' => 'Quản lý cũ', 'email' => 'cu@gara.vn', 'password' => str()->random(20), 'role' => UserRole::Admin]);
        $this->assertTrue($this->admin->can('delete', $person));

        $this->actingAs($person);
        ActivityLogger::log(ActivityEvent::CatalogPriceChanged, null, 'Sửa giá');
        $this->assertFalse($this->admin->can('delete', $person));
    }

    public function test_refunds_customer_approvals_and_expense_deletions_are_recorded_as_such(): void
    {
        $invoice = Invoice::query()->where('payment_status', 'paid')->firstOrFail();
        $invoice->update(['payment_method' => PaymentMethod::BankTransfer]);
        app(CreditNoteService::class)->issue($invoice, 10000, 'Khách phàn nàn', $this->admin->id, refundMethod: PaymentMethod::BankTransfer);
        $refund = ActivityLog::query()->latest('id')->firstOrFail();
        $this->assertSame(ActivityEvent::PaymentReduced, $refund->event);

        $expense = OperatingExpense::query()->create(['expense_date' => now(), 'category' => 'Khác', 'description' => 'Thuê xưởng', 'amount' => 2000000]);
        Livewire::test(FinancialReports::class)->callAction('deleteExpense', arguments: ['id' => $expense->id]);
        $deleted = ActivityLog::query()->where('event', ActivityEvent::ExpenseDeleted)->sole();
        $this->assertSame($this->admin->id, $deleted->user_id);
        $this->assertStringContainsString('Thuê xưởng', $deleted->description);
        $this->assertStringContainsString('2.000.000 đ', $deleted->description);

        $order = WorkOrder::query()->where('status', WorkOrderStatus::Quoted)->firstOrFail();
        $token = app(QuoteApprovalService::class)->ensureToken($order);
        auth()->logout();
        $this->post('/quote/'.$token.'/approve');
        $approval = ActivityLog::query()->where('event', ActivityEvent::StatusChanged)->where('subject_id', $order->id)->latest('id')->firstOrFail();
        $this->assertNull($approval->user_id);
        $this->assertSame('Khách (qua link)', $approval->actorName());
        $this->assertSame('Hệ thống', (new ActivityLog)->actorName());
    }
}
