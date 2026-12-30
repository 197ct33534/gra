<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WorkOrderStatus;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AdvisorKpiService;
use App\Services\PayrollService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Đăng nhập và tài khoản nhân viên (PCL DN-C04, C09, C10; NV-C03, C07, C08, C09, C11).
 */
class StaffAccountGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'mat-khau-test-1';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
    }

    private function staff(string $email, UserRole $role = UserRole::ServiceAdvisor): User
    {
        return User::query()->create(['name' => 'PCL '.$email, 'email' => $email, 'role' => $role, 'password' => self::PASSWORD]);
    }

    private function login(string $email, string $password = self::PASSWORD): void
    {
        Livewire::test(Login::class)->fillForm(['email' => $email, 'password' => $password])->call('authenticate');
    }

    public function test_login_ignores_letter_case_of_email(): void
    {
        $staff = $this->staff('pcl-cv@gara.vn');
        $this->login('PCL-CV@Gara.vn');
        $this->assertTrue(Auth::user()?->is($staff));

        Auth::logout();
        // Tài khoản cũ còn lưu chữ hoa.
        DB::table('users')->where('id', $staff->id)->update(['email' => 'PCL-Cv@gara.vn']);
        $this->login('pcl-cv@gara.vn');
        $this->assertTrue(Auth::user()?->is($staff));
    }

    public function test_exact_email_wins_when_two_old_accounts_differ_only_by_case(): void
    {
        $first = $this->staff('pcl-cv@gara.vn');
        $second = $this->staff('pcl-khac@gara.vn');
        DB::table('users')->where('id', $second->id)->update(['email' => 'PCL-CV@gara.vn', 'password' => bcrypt('mat-khau-khac-2')]);

        $this->login('PCL-CV@gara.vn', 'mat-khau-khac-2');
        $this->assertTrue(Auth::user()?->is($second));
        Auth::logout();
        $this->login('pcl-cv@gara.vn');
        $this->assertTrue(Auth::user()?->is($first));
    }

    public function test_wrong_password_is_still_rejected(): void
    {
        $this->staff('pcl-cv@gara.vn');
        Livewire::test(Login::class)
            ->fillForm(['email' => 'PCL-CV@gara.vn', 'password' => 'sai-mat-khau'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest();
    }

    public function test_email_is_saved_in_lower_case_and_duplicates_are_blocked_in_any_case(): void
    {
        $this->staff('pcl-nv1@gara.vn');
        $form = fn (string $email): array => ['name' => 'PCL', 'email' => $email, 'role' => UserRole::ServiceAdvisor->value, 'password' => self::PASSWORD];

        Livewire::actingAs($this->admin)->test(CreateUser::class)->fillForm($form('PCL-NV1@gara.vn'))->call('create')->assertHasFormErrors(['email']);
        Livewire::actingAs($this->admin)->test(CreateUser::class)->fillForm($form('PCL-Moi@Gara.vn'))->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('users', ['email' => 'pcl-moi@gara.vn']);

        // Tài khoản cũ còn chữ hoa cũng tính là trùng, nhưng tự sửa chính nó thì được.
        $old = $this->staff('pcl-cu@gara.vn');
        DB::table('users')->where('id', $old->id)->update(['email' => 'PCL-Cu@gara.vn']);
        Livewire::actingAs($this->admin)->test(CreateUser::class)->fillForm($form('pcl-cu@gara.vn'))->call('create')->assertHasFormErrors(['email']);
        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $old->id])->fillForm(['name' => 'PCL đổi tên'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('pcl-cu@gara.vn', $old->refresh()->email);
    }

    public function test_blank_password_keeps_the_old_one(): void
    {
        $staff = $this->staff('pcl-nv1@gara.vn');
        $hash = $staff->password;

        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $staff->id])->fillForm(['name' => 'PCL đổi tên'])->call('save')->assertHasNoFormErrors();
        $this->assertSame($hash, $staff->refresh()->password);

        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $staff->id])->fillForm(['password' => 'mat-khau-moi-9'])->call('save')->assertHasNoFormErrors();
        $this->assertNotSame($hash, $staff->refresh()->password);
    }

    public function test_print_pages_reject_a_session_opened_with_the_old_password(): void
    {
        $staff = $this->staff('pcl-nv1@gara.vn');
        $url = '/work-orders/'.WorkOrder::query()->firstOrFail()->id.'/job-card';
        $this->actingAs($staff)->get('/admin/customers')->assertOk();

        DB::table('users')->where('id', $staff->id)->update(['password' => bcrypt('mat-khau-moi-9')]);
        $this->actingAs($staff->fresh())->get($url)->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_owner_changing_own_password_stays_signed_in(): void
    {
        $this->actingAs($this->admin)->get('/admin/users')->assertOk();
        Livewire::test(EditUser::class, ['record' => $this->admin->id])->fillForm(['password' => 'mat-khau-moi-9'])->call('save')->assertHasNoFormErrors();

        // Request sau đọc lại nhân viên từ database, như trên trình duyệt thật.
        $this->actingAs($this->admin->fresh())->get('/admin/users')->assertOk();
    }

    public function test_nobody_changes_their_own_role(): void
    {
        Livewire::actingAs($this->admin)
            ->test(EditUser::class, ['record' => $this->admin->id])
            ->assertFormFieldDisabled('role')
            ->assertSee('Không tự đổi vai trò của chính mình')
            ->set('data.role', UserRole::Technician->value)
            ->call('save');
        $this->assertTrue($this->admin->refresh()->isAdmin());

        $other = $this->staff('pcl-chu@gara.vn', UserRole::Admin);
        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $other->id])->fillForm(['role' => UserRole::ServiceAdvisor->value])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($other->refresh()->isServiceAdvisor());
    }

    public function test_staff_with_history_cannot_be_deleted_and_the_page_says_why(): void
    {
        $tech = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $order = WorkOrder::query()->where('code', 'RO-20261019-002')->firstOrFail();
        $order->items()->firstOrFail()->update(['technician_id' => $tech->id]);
        $this->assertFalse($this->admin->can('delete', $tech));
        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $tech->id])->assertActionHidden('delete')->assertSee('nên không xóa được');

        // Chỉ có tên trong nhật ký thao tác thì cũng phải giữ.
        $logged = $this->staff('pcl-nk@gara.vn');
        ActivityLog::query()->create(['user_id' => $logged->id, 'event' => 'price_changed', 'description' => 'PCL']);
        $this->assertFalse($this->admin->can('delete', $logged));

        $new = $this->staff('pcl-moi@gara.vn');
        Livewire::actingAs($this->admin)->test(EditUser::class, ['record' => $new->id])->assertDontSee('nên không xóa được')->callAction('delete');
        $this->assertModelMissing($new);
    }

    public function test_changing_role_keeps_payroll_kpi_and_open_orders_working(): void
    {
        $tech = User::query()->where('email', 'tech1@gara.vn')->firstOrFail();
        $advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $order = WorkOrder::query()->where('code', 'RO-20261019-001')->firstOrFail();
        $line = $order->items()->where('item_type', 'service')->firstOrFail();
        $line->update(['technician_id' => $tech->id]);
        $order->update(['service_advisor_id' => $advisor->id]);
        app(WorkOrderService::class)->completeDelivery($order, $this->admin->id);
        $month = PayrollService::currentMonth();
        $payout = app(PayrollService::class)->monthlyPayoutFor($tech, $month);
        $this->assertGreaterThan(0, $payout);

        $open = WorkOrder::query()->where('status', '!=', WorkOrderStatus::Delivered)->firstOrFail();
        $open->items()->firstOrFail()->update(['technician_id' => $tech->id]);

        $tech->update(['role' => UserRole::ServiceAdvisor]);
        $advisor->update(['role' => UserRole::Technician]);

        $row = collect(app(PayrollService::class)->technicianSummary($month))->firstWhere('technician.id', $tech->id);
        $this->assertSame($payout, $row['payout'] ?? null);
        // Chưa giao xe nào nhưng đã nhập lương cứng thì cũng còn trong bảng lương.
        $second = User::query()->where('email', 'tech2@gara.vn')->firstOrFail();
        app(PayrollService::class)->upsertAdjustment($second->id, $month, 5_000_000, 0, 0, $this->admin->id);
        $second->update(['role' => UserRole::ServiceAdvisor]);
        $this->assertSame(5_000_000.0, collect(app(PayrollService::class)->technicianSummary($month))->firstWhere('technician.id', $second->id)['base_salary'] ?? null);

        $this->assertNotNull(collect(app(AdvisorKpiService::class)->monthly($month))->firstWhere('advisor.id', $advisor->id));

        Livewire::actingAs($this->admin)->test(EditWorkOrder::class, ['record' => $open->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($tech->id, $open->items()->firstOrFail()->technician_id);
    }
}
