<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminTheme;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminThemeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function themes(): array
    {
        return array_map(fn (string $key): array => [$key], array_combine(array_keys(AdminTheme::all()), array_keys(AdminTheme::all())));
    }

    #[DataProvider('themes')]
    public function test_theme_colors_are_readable(string $key): void
    {
        $theme = AdminTheme::all()[$key];
        $primary = AdminTheme::palette($key, 'primary');
        $gray = AdminTheme::palette($key, 'gray');

        foreach ([600, 700] as $shade) {
            $this->assertGreaterThanOrEqual(4.5, Color::calculateContrastRatio('#ffffff', $primary[$shade]), "Chữ trắng trên nút {$shade}");
        }

        foreach (['canvas', 'panel'] as $surface) {
            $this->assertGreaterThanOrEqual(4.5, Color::calculateContrastRatio($gray[600], $theme[$surface]), "Chữ mờ trên {$surface}");
            $this->assertGreaterThanOrEqual(4.5, Color::calculateContrastRatio($primary[700], $theme[$surface]), "Liên kết trên {$surface}");
        }
    }

    public function test_admin_page_offers_every_theme(): void
    {
        $this->seed();
        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Chọn màu giao diện');

        foreach (AdminTheme::all() as $key => $theme) {
            $response->assertSee($theme['label'])->assertSee('html[data-admin-theme="'.$key.'"]', false);
        }
    }

    public function test_login_page_keeps_brand_theme(): void
    {
        $this->get('/admin/login')->assertOk()
            ->assertSee("dataset.adminTheme = true ? '".AdminTheme::LOGIN."'", false);
    }
}
