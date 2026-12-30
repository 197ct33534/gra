<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cẩm nang sử dụng: mở được từ dấu hỏi, tên nút và menu trong cẩm nang khớp phần mềm (PCL CNS).
 */
class UserManualTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    public function test_help_button_leads_to_the_manual_even_when_the_robot_is_off(): void
    {
        config(['garage.onboarding_tour_enabled' => false]);
        $this->actingAs($this->user('sa@gara.vn'));

        $this->get('/admin/customers')
            ->assertOk()
            ->assertSee('data-tour="help-button"', false)
            ->assertSee('/admin/cam-nang', false)
            ->assertDontSee('Robot hướng dẫn');
        $this->get('/admin/cam-nang')->assertOk()->assertSee('dấu hỏi')->assertDontSee('Robot');
    }

    public function test_technician_has_no_help_button(): void
    {
        $this->actingAs($this->user('tech1@gara.vn'))->get('/admin')->assertOk()->assertDontSee('data-tour="help-button"', false);
    }

    public function test_manual_mentions_the_robot_when_it_is_on(): void
    {
        config(['garage.onboarding_tour_enabled' => true]);

        $this->actingAs($this->user('sa@gara.vn'))->get('/admin/cam-nang')->assertOk()->assertSee('Robot hướng dẫn trang này');
    }

    /**
     * Đổi chữ trên menu mà quên sửa cẩm nang thì test này báo.
     */
    public function test_every_menu_named_in_the_manual_exists(): void
    {
        preg_match_all('/menu \*\*(.+?)\*\*/iu', (string) file_get_contents(resource_path('markdown/cam-nang.md')), $found);
        $menus = array_unique($found[1]);
        $this->assertGreaterThan(8, count($menus));

        $sidebar = $this->actingAs($this->user('admin@gara.vn'))->get('/admin')->assertOk();
        foreach ($menus as $menu) {
            $sidebar->assertSee($menu);
        }
    }
}
