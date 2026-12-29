<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\LoyaltyTransactionsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\VehiclesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\WalletTransactionsRelationManager;
use App\Models\Customer;
use App\Models\User;
use App\Services\CatalogImportService;
use App\Services\LoyaltyService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hồ sơ khách: một số điện thoại một khách, nhập file không mất dữ liệu, tra được ví và điểm (PCL KH-C02, C04 đến C09, C11, C14, C16, C17).
 */
class CustomerProfileGuardsTest extends TestCase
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

    private function customer(string $phone, array $attributes = []): Customer
    {
        return Customer::query()->create($attributes + ['name' => 'PCL Khách '.$phone, 'phone' => $phone, 'customer_type' => CustomerType::Individual])->refresh();
    }

    private function import(string $csv): array
    {
        $path = tempnam(sys_get_temp_dir(), 'pcl');
        file_put_contents($path, "\xEF\xBB\xBF".$csv);

        try {
            return app(CatalogImportService::class)->importCustomers($path);
        } finally {
            unlink($path);
        }
    }

    public function test_one_phone_number_is_one_customer(): void
    {
        $this->customer('0912900101');
        $old = $this->customer('+84912900102');
        $form = ['name' => 'Lập lại', 'customer_type' => 'individual'];

        foreach (['+84912900101', '84 912 900 101', '0912.900.101', '0912900102'] as $phone) {
            Livewire::test(CreateCustomer::class)->fillForm($form + ['phone' => $phone])->call('create')->assertHasFormErrors(['phone']);
        }
        Livewire::test(CreateCustomer::class)->fillForm($form + ['phone' => '0123'])->call('create')->assertHasFormErrors(['phone']);
        $this->assertSame(0, Customer::query()->where('name', 'Lập lại')->count());

        Livewire::test(CreateCustomer::class)->fillForm($form + ['phone' => '+84 912 900 103'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('0912900103', Customer::query()->where('name', 'Lập lại')->sole()->phone);

        // Sửa chính khách cũ thì không bị báo trùng với chính mình.
        Livewire::test(EditCustomer::class, ['record' => $old->id])->fillForm(['name' => 'Khách cũ'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Khách cũ', '0912900102'], [$old->refresh()->name, $old->phone]);
    }

    public function test_import_never_erases_what_the_file_does_not_have(): void
    {
        $company = $this->customer('0912900104', ['name' => 'Công ty 04', 'customer_type' => CustomerType::Company, 'email' => 'a@pcl.test', 'address' => '12 Nguyễn Trãi', 'tax_code' => '0312345678', 'credit_limit' => 5000000]);
        $international = $this->customer('+84912900105');

        $this->import("name,phone\nCông ty 04 mới,0912900104\nKhách 05,0912900105\n");
        $this->import("name,phone,email,address,customer_type,tax_code\nCông ty 04 mới,0912900104,,,,\n");

        $company->refresh();
        $this->assertSame(['Công ty 04 mới', 'a@pcl.test', '12 Nguyễn Trãi', '0312345678', CustomerType::Company, '5000000.00'], [$company->name, $company->email, $company->address, $company->tax_code, $company->customer_type, $company->credit_limit]);
        $this->assertSame('Khách 05', $international->refresh()->name);
        $this->assertSame(1, Customer::query()->where('phone', 'like', '%912900105')->count());
    }

    public function test_import_reads_vietnamese_types_and_numbers_excel_shortened(): void
    {
        $result = $this->import("name,phone,customer_type\nA,0912900111,Doanh nghiệp\nB,912900112,Cá nhân\nC,0912900113,Công ty\nD,0912900114,\nE,12345,Cá nhân\n");

        $this->assertSame([4, 0, 1], [$result['created'], $result['updated'], $result['skipped']]);
        $types = Customer::query()->whereIn('phone', ['0912900111', '0912900112', '0912900113', '0912900114'])->orderBy('phone')->get()->map(fn (Customer $c): string => $c->customer_type->value)->all();
        $this->assertSame(['company', 'individual', 'company', 'individual'], $types);
    }

    public function test_credit_limit_field_follows_the_customer_type(): void
    {
        Livewire::test(CreateCustomer::class)->assertFormFieldHidden('credit_limit')
            ->fillForm(['customer_type' => 'company'])->assertFormFieldVisible('credit_limit');
        $this->assertTrue(Livewire::test(CreateCustomer::class)->instance()->form->getComponent('customer_type')->isLive());

        $company = $this->customer('0912900105', ['customer_type' => CustomerType::Company, 'credit_limit' => 1000000, 'payment_terms_days' => 30]);
        $this->assertSame(1000000.0, $company->effectiveCreditLimit());
        Livewire::test(EditCustomer::class, ['record' => $company->id])->fillForm(['customer_type' => 'individual'])->call('save')->assertHasNoFormErrors();
        $this->assertNull($company->refresh()->credit_limit);
        $this->assertSame(0, $company->payment_terms_days);

        // Dữ liệu cũ: khách cá nhân còn sót hạn mức thì không bị chặn.
        $company->newQuery()->whereKey($company->id)->update(['credit_limit' => 1000000]);
        $this->assertNull($company->refresh()->effectiveCreditLimit());
    }

    public function test_wallet_points_and_their_history_are_visible(): void
    {
        $customer = $this->customer('0912900101');
        app(WalletService::class)->deposit($customer, 500000, 'Khách trả trước', $this->admin->id, method: PaymentMethod::BankTransfer);
        app(LoyaltyService::class)->adjust($customer->fresh(), 120, 'Tặng sinh nhật', $this->admin->id);

        foreach ([ViewCustomer::class, EditCustomer::class] as $page) {
            Livewire::test($page, ['record' => $customer->id])->assertFormFieldVisible('loyalty_points')->assertSchemaStateSet(['loyalty_points' => 120, 'loyalty_tier' => 'Thành viên']);
        }
        $owner = ['ownerRecord' => $customer->fresh(), 'pageClass' => ViewCustomer::class];
        Livewire::test(WalletTransactionsRelationManager::class, $owner)->assertCountTableRecords(1)->assertSee(['+500.000 đ', 'Khách trả trước (Chuyển khoản)', $this->admin->name]);
        Livewire::test(LoyaltyTransactionsRelationManager::class, $owner)->assertCountTableRecords(1)->assertSee(['+120', 'Tặng sinh nhật', $this->admin->name]);
    }

    public function test_customer_is_found_by_plate_and_any_phone_format(): void
    {
        $customer = $this->customer('0912900101');
        $customer->vehicles()->create(['license_plate' => '90P-001.01', 'brand' => 'Kia', 'model' => 'Morning', 'current_odo' => 1]);
        $other = $this->customer('0912900102');

        foreach (['90p00101', '+84912900101', '0912 900 101', 'PCL Khách 0912900101'] as $search) {
            Livewire::test(ListCustomers::class)->searchTable($search)->assertCanSeeTableRecords([$customer])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_delete_warns_about_the_cars_that_go_with_the_customer(): void
    {
        $customer = $this->customer('0912900103');
        $customer->vehicles()->create(['license_plate' => '90P-001.03', 'brand' => 'Kia', 'model' => 'Morning', 'current_odo' => 1]);

        Livewire::test(EditCustomer::class, ['record' => $customer->id])->mountAction('delete')->assertMountedActionModalSee('1 xe của khách (90P-001.03) cũng bị xóa theo');
        Livewire::test(VehiclesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
            ->mountTableAction('create')->assertMountedActionModalSee('xe')->assertMountedActionModalDontSee('Vehicle');
    }
}
