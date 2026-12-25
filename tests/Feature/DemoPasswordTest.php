<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Tài khoản demo trên trang công khai không được dùng mật khẩu mặc định dễ đoán.
 */
class DemoPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_demo_account_uses_the_configured_password(): void
    {
        config(['app.url' => 'https://demo.example.vn', 'garage.demo_password' => 'Xuong-Demo-2026']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(7, User::query()->count());
        foreach (User::query()->get() as $user) {
            $this->assertTrue(Hash::check('Xuong-Demo-2026', $user->password), $user->email);
        }
    }

    public function test_local_machine_keeps_the_default_password(): void
    {
        config(['app.url' => 'http://localhost:8000', 'garage.demo_password' => null]);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('password', User::query()->firstOrFail()->password));
    }

    #[DataProvider('unsafePasswords')]
    public function test_public_site_refuses_unsafe_password_before_wiping_data(?string $password): void
    {
        config(['app.url' => 'https://demo.example.vn', 'garage.demo_password' => $password]);
        $customer = Customer::query()->create(['name' => 'Khách thật', 'phone' => '0911111111', 'customer_type' => 'individual']);

        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Phải từ chối nạp dữ liệu demo.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('GARAGE_DEMO_PASSWORD', $exception->getMessage());
        }

        $this->assertModelExists($customer);
    }

    public function test_staging_environment_refuses_default_password_even_with_local_url(): void
    {
        config(['app.url' => 'http://localhost', 'garage.demo_password' => null]);
        $this->app['env'] = 'staging';

        $this->expectException(RuntimeException::class);
        (new DatabaseSeeder)->run();
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function unsafePasswords(): array
    {
        return ['chưa đặt' => [null], 'để trống' => [''], 'quá ngắn' => ['Gara2026']];
    }
}
