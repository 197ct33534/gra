<?php

namespace Tests\Feature;

use App\Enums\CashMovementCategory;
use App\Enums\CashMovementDirection;
use App\Enums\CashSessionStatus;
use App\Enums\PaymentMethod;
use App\Enums\SupplierPaymentMethod;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\SupplierBills\Pages\ListSupplierBills;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerWalletTransaction;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\CashService;
use App\Services\PurchasingService;
use App\Services\WalletService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sổ quỹ tiền mặt: mọi đồng tiền mặt vào, ra két đều phải có trong ca (PCL SQ-C03, C08, C09, C10, C12, C14, C15, C16).
 */
class CashBookGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CashService $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['garage.cash.require_open_session_for_cash' => true]);
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->cash = app(CashService::class);
        $this->actingAs($this->admin);
    }

    private function bill(): SupplierBill
    {
        return SupplierBill::query()->create([
            'supplier_id' => Supplier::query()->create(['code' => 'PCL-NCC', 'name' => 'PCL Nhà cung cấp'])->id, 'bill_number' => 'PCL-NCC', 'bill_date' => now()->toDateString(),
            'total_amount' => 1000000, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);
    }

    public function test_wallet_top_up_in_cash_goes_into_the_drawer(): void
    {
        $customer = Customer::query()->firstOrFail();
        $before = (float) $customer->wallet_balance;

        // Chưa mở ca: không nhận tiền mặt, ví cũng không đổi.
        try {
            app(WalletService::class)->deposit($customer, 200000, 'Nạp', $this->admin->id, method: PaymentMethod::Cash);
            $this->fail('Phải mở ca trước.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Chưa mở ca quỹ', $exception->getMessage());
        }
        $this->assertSame($before, (float) $customer->refresh()->wallet_balance);
        $this->assertSame(0, CustomerWalletTransaction::query()->where('customer_id', $customer->id)->where('reason', 'like', 'Nạp%')->count());

        $session = $this->cash->openSession($this->admin->id, 1000000);
        $page = Livewire::test(ViewCustomer::class, ['record' => $customer->id]);
        $page->callAction('depositWallet', data: ['amount' => 200000, 'reason' => 'Nạp trước'])->assertHasActionErrors(['payment_method' => 'required']);
        Livewire::test(ViewCustomer::class, ['record' => $customer->id])
            ->callAction('depositWallet', data: ['amount' => 200000, 'payment_method' => 'cash', 'reason' => 'Nạp trước'])->assertHasNoActionErrors();
        $this->assertSame(1200000.0, $session->fresh()->computedExpectedBalance());
        $movement = $session->movements()->sole();
        $this->assertSame(CashMovementCategory::WalletDeposit, $movement->category);
        $this->assertStringContainsString($customer->name, (string) $movement->note);

        Livewire::test(ViewCustomer::class, ['record' => $customer->id])
            ->callAction('depositWallet', data: ['amount' => 300000, 'payment_method' => 'bank_transfer', 'reason' => 'Nạp trước'])->assertHasNoActionErrors();
        $this->assertSame(1200000.0, $session->fresh()->computedExpectedBalance());
        $this->assertSame($before + 500000, (float) $customer->refresh()->wallet_balance);
        $this->assertStringContainsString('Chuyển khoản', (string) CustomerWalletTransaction::query()->latest('id')->value('reason'));
    }

    public function test_paying_a_supplier_in_cash_leaves_the_drawer(): void
    {
        $bill = $this->bill();
        $pay = fn (float $amount, SupplierPaymentMethod $method, $at = null) => app(PurchasingService::class)->recordSupplierPayment($bill, $amount, $method, $this->admin->id, paidAt: $at);

        try {
            $pay(300000, SupplierPaymentMethod::Cash);
            $this->fail('Phải mở ca trước.');
        } catch (DomainException) {
            $this->assertSame(0, SupplierPayment::query()->where('supplier_bill_id', $bill->id)->count());
        }

        $session = $this->cash->openSession($this->admin->id, 500000);
        Livewire::test(ListSupplierBills::class)->callTableAction('pay', $bill, ['amount' => 300000, 'method' => 'cash'])->assertHasNoTableActionErrors();
        $movement = $session->movements()->sole();
        $this->assertSame([CashMovementDirection::Out, CashMovementCategory::SupplierPayment, '300000.00'], [$movement->direction, $movement->category, $movement->amount]);
        $this->assertStringContainsString('PCL-NCC', (string) $movement->note);

        // Két còn 200.000: không trả được 300.000, công nợ giữ nguyên.
        try {
            $pay(300000, SupplierPaymentMethod::Cash);
            $this->fail('Két không đủ tiền.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('200.000 đ', $exception->getMessage());
        }
        $this->assertSame('300000.00', $bill->refresh()->paid_amount);

        $pay(100000, SupplierPaymentMethod::BankTransfer);
        // Khoản đã trả từ trước lúc mở ca thì không nằm trong két hôm nay.
        $pay(100000, SupplierPaymentMethod::Cash, now()->subDays(2));
        $this->assertSame(200000.0, $session->fresh()->computedExpectedBalance());
        $this->assertSame('500000.00', $bill->refresh()->paid_amount);
    }

    public function test_cannot_take_out_more_than_the_drawer_holds(): void
    {
        $session = $this->cash->openSession($this->admin->id, 500000);
        $spend = fn (float $amount) => $this->cash->recordMovement($session, CashMovementDirection::Out, $amount, CashMovementCategory::PettyExpense, $this->admin->id, null, 'Chi');

        try {
            $spend(5000000);
            $this->fail('Chi quá số tiền trong két.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('500.000 đ', $exception->getMessage());
        }
        $this->assertSame(0, CashMovement::query()->count());

        $spend(500000);
        $this->assertSame(0.0, $session->fresh()->computedExpectedBalance());
    }

    public function test_session_detail_shows_people_and_notes(): void
    {
        $advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $closer = User::factory()->create(['name' => 'Người Đóng Ca']);
        $session = $this->cash->openSession($this->admin->id, 1000000, 'Nhận từ Lan');
        $this->cash->recordMovement($session, CashMovementDirection::In, 50000, CashMovementCategory::InvoicePayment, $advisor->id);
        $this->cash->closeSession($session, $closer->id, 1040000, 'Thiếu 10.000 chưa rõ');

        $this->get('/admin/cash-sessions/'.$session->id)->assertOk()
            ->assertSeeText(['Người ghi', $advisor->name, 'Người đóng', 'Người Đóng Ca', 'Nhận từ Lan', 'Đóng ca: Thiếu 10.000 chưa rõ']);
    }

    public function test_a_stale_tab_is_told_that_nothing_was_saved(): void
    {
        // Hai tab cùng mở hộp "Mở ca quỹ".
        $late = Livewire::test(ListCashSessions::class)->mountAction('openSession')->setActionData(['opening_balance' => 500000]);
        $first = $this->cash->openSession($this->admin->id, 1000000);
        $late->callMountedAction()->assertNotified();
        $this->assertSame(1, CashSession::query()->count());

        // Ca bị đóng trong lúc đang gõ khoản chi.
        $expense = Livewire::test(ListCashSessions::class)->mountAction('pettyExpense')->setActionData(['amount' => 30000, 'note' => 'Tab cũ']);
        $closing = Livewire::test(ListCashSessions::class)->mountAction('closeSession')->setActionData(['closing_counted' => 1000000]);
        $this->cash->closeSession($first, $this->admin->id, 1000000);
        $expense->callMountedAction()->assertNotified('Ca quỹ vừa được đóng ở nơi khác. Khoản chi này chưa được ghi.');
        $this->assertSame(0, CashMovement::query()->count());

        // Đóng ca cũ không được đóng nhầm ca mới vừa mở.
        $second = $this->cash->openSession($this->admin->id, 200000);
        $closing->callMountedAction()->assertNotified('Ca quỹ này đã được đóng ở nơi khác.');
        $this->assertSame(CashSessionStatus::Open, $second->refresh()->status);
    }

    public function test_buttons_follow_the_session_state_and_filter_is_vietnamese(): void
    {
        Livewire::test(ListCashSessions::class)->assertActionVisible('openSession')->assertActionHidden('pettyExpense')->assertActionHidden('closeSession')
            ->callAction('openSession', data: ['opening_balance' => 100000])
            ->assertActionHidden('openSession')->assertActionVisible('pettyExpense')
            ->callAction('closeSession', data: ['closing_counted' => 100000])
            ->assertActionVisible('openSession')->assertActionHidden('closeSession')
            ->filterTable('status', 'closed')->assertSee('Trạng thái: Đã đóng');

        Livewire::actingAs(User::query()->where('email', 'sa@gara.vn')->firstOrFail())->test(ListCashSessions::class)->assertActionHidden('openSession');
    }
}
