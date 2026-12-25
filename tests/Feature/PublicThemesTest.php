<?php

namespace Tests\Feature;

use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Services\QuoteApprovalService;
use App\Support\PublicTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Mẫu giao diện trang công khai: mẫu nào cũng phải giữ đủ chức năng cơ bản và luật ẩn thông tin chưa xác nhận.
 */
class PublicThemesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function themes(): array
    {
        return collect(array_keys(PublicTheme::all()))->mapWithKeys(fn (string $k) => [$k => [$k]])->all();
    }

    private function fullShowroom(): void
    {
        config([
            'garage.preview' => true,
            'showroom.phone' => '0900 000 000',
            'showroom.zalo' => '0900 000 000',
            'showroom.address' => '1 Đường Thử, Quận Thử',
            'showroom.hours' => '08h–17h',
            'showroom.maps' => 'https://maps.example.test/gara',
            'showroom.stats' => ['Bảo hành' => '6 tháng', 'Năm hoạt động' => '12 năm'],
            'showroom.reviews' => [['name' => 'Anh Thử', 'car' => 'Xe Thử', 'service' => 'Bảo dưỡng', 'quote' => 'Nhận xét thử nghiệm']],
            'showroom.services.maintenance.duration' => '45 phút',
        ]);
        foreach (['maintenance', 'repair', 'bodywork'] as $key) {
            config(["showroom.services.$key.price" => '100.000đ']);
        }
    }

    private function emptyShowroom(): void
    {
        config(['garage.preview' => true]);
        foreach (['address', 'hours', 'phone', 'zalo', 'maps'] as $key) {
            config(["showroom.$key" => null]);
        }
        config(['showroom.stats' => [], 'showroom.reviews' => []]);
        foreach (['maintenance', 'repair', 'bodywork'] as $key) {
            config(["showroom.services.$key.price" => null, "showroom.services.$key.duration" => null]);
        }
    }

    #[DataProvider('themes')]
    public function test_home_keeps_every_basic_function(string $theme): void
    {
        $this->fullShowroom();

        $response = $this->get('/?theme='.$theme)->assertOk()
            ->assertSee(route('public.booking.create'), false)
            ->assertSee('id="dich-vu"', false)->assertSee('id="vi-sao"', false)
            ->assertSee('id="danh-gia"', false)->assertSee('id="lien-he"', false)
            ->assertSee('#dich-vu', false)
            ->assertSee('tel:0900000000', false)->assertSee('https://zalo.me/0900000000', false)
            ->assertSee('https://maps.example.test/gara', false)
            ->assertSee('08h–17h')->assertSee('1 Đường Thử, Quận Thử')
            ->assertSee('Từ 100.000đ')->assertSee('45 phút')
            ->assertSee('Nhận xét thử nghiệm')->assertSee('6 tháng')->assertSee('12 năm')
            ->assertSee('id="navigation"', false)->assertSee('class="dock"', false);

        foreach (config('garage.public_services') as $key => $name) {
            $response->assertSee($name)->assertSee(route('public.booking.create', ['dich-vu' => $key]), false);
        }

        if ($theme !== PublicTheme::DEFAULT) {
            $response->assertSee("css/themes/{$theme}.css", false);
            $this->assertSame("public.themes.{$theme}.home", PublicTheme::homeView($theme), "Thiếu trang chủ riêng của mẫu {$theme}");
        }
    }

    #[DataProvider('themes')]
    public function test_home_hides_details_that_are_not_confirmed(string $theme): void
    {
        $this->emptyShowroom();

        $this->get('/?theme='.$theme)->assertOk()
            ->assertSee(route('public.booking.create'), false)
            ->assertDontSee('tel:', false)->assertDontSee('Zalo')
            ->assertDontSee('#danh-gia', false)->assertDontSee('#lien-he', false)
            ->assertDontSee('Bảo hành')->assertDontSee('100.000đ');
    }

    #[DataProvider('themes')]
    public function test_booking_page_follows_the_chosen_theme_and_still_posts(string $theme): void
    {
        $this->fullShowroom();

        $this->get('/?theme='.$theme)->assertOk();
        $page = $this->get(route('public.booking.create'))->assertOk()
            ->assertSee('action="'.route('public.booking.store').'"', false)
            ->assertSee('name="license_plate"', false)->assertSee('name="scheduled_start"', false);

        if ($theme !== PublicTheme::DEFAULT) {
            $page->assertSee("css/themes/{$theme}.css", false);
        }
    }

    public function test_velocity_uses_the_video_art_and_preselects_the_requested_service(): void
    {
        $this->fullShowroom();
        config(['showroom.photo_dir' => '']);

        $this->get('/?theme=velocity')->assertOk()
            ->assertSee('Chăm xe theo')->assertSee('lịch của bạn.')
            ->assertSee('images/velocity/garage.webp', false)
            ->assertSee('id="bang-gia"', false);
        $this->get(route('public.booking.create', ['dich-vu' => 'maintenance']))->assertOk()
            ->assertSee('value="maintenance" checked', false)
            ->assertSee('Ngày mang xe đến')->assertSee('Giờ hẹn gợi ý');
        $this->get('/dat-lich?theme=classic')->assertOk()->assertDontSee('v-shortcuts');
    }

    public function test_visitors_cannot_switch_theme_outside_the_demo(): void
    {
        config(['garage.preview' => false, 'garage.public_theme' => 'classic']);

        $this->get('/?theme=night')->assertOk()->assertDontSee('css/themes/night.css', false)
            ->assertDontSee('id="theme-switcher"', false);
        $this->get('/mau-giao-dien')->assertNotFound();
    }

    public function test_garage_picks_its_theme_in_config(): void
    {
        config(['garage.preview' => false, 'garage.public_theme' => 'swiss']);

        $this->get('/')->assertOk()->assertSee('css/themes/swiss.css', false);
        $this->get(route('public.booking.create'))->assertOk()->assertSee('css/themes/swiss.css', false);
    }

    public function test_demo_shows_the_theme_gallery_and_switcher(): void
    {
        config(['garage.preview' => true]);

        $gallery = $this->get('/mau-giao-dien')->assertOk();
        foreach (PublicTheme::all() as $key => $theme) {
            $gallery->assertSee($theme['name'])->assertSee('?theme='.$key.'&amp;embed=1', false);
        }
        $this->get('/')->assertSee('id="theme-switcher"', false);
        $this->get('/?embed=1')->assertDontSee('id="theme-switcher"', false);
    }

    public function test_presentation_mode_hides_demo_chrome_but_keeps_an_honest_footnote(): void
    {
        $this->fullShowroom();
        config(['showroom.sample' => true]);

        $this->get('/')->assertSee('class="sample-notice"', false)->assertSee('id="theme-switcher"', false);

        $this->get('/?trinh-chieu=1')->assertOk()
            ->assertDontSee('class="sample-notice"', false)->assertDontSee('id="theme-switcher"', false)
            ->assertSee('dữ liệu minh họa')->assertSee('Nhận xét minh họa');
        // Giữ trong phiên khi sang trang đặt lịch, tắt lại bằng ?trinh-chieu=0.
        $this->get(route('public.booking.create'))->assertDontSee('class="sample-notice"', false);
        $this->get('/?trinh-chieu=0')->assertSee('class="sample-notice"', false);
    }

    public function test_demo_flow_links_only_appear_on_the_demo(): void
    {
        config(['garage.preview' => true]);
        $this->get('/')->assertOk()->assertSee('id="demo-flow-title"', false)->assertSee(url('/admin'), false);

        config(['garage.preview' => false]);
        $this->get('/')->assertOk()->assertDontSee('id="demo-flow-title"', false);
    }

    public function test_quote_page_keeps_only_the_footnote_in_presentation_mode(): void
    {
        config(['garage.preview' => true, 'showroom.sample' => true]);
        $quote = $this->demoQuoteUrl();

        $this->get($quote)->assertOk()->assertSee('class="sample-notice"', false);
        $this->get('/?trinh-chieu=1')->assertOk();
        $this->get($quote)->assertOk()
            ->assertDontSee('class="sample-notice"', false)
            ->assertSee('Dữ liệu minh họa của bản giới thiệu.');
    }

    public function test_quote_illustrations_open_the_pending_demo_quote(): void
    {
        config(['garage.preview' => true]);
        $quote = $this->demoQuoteUrl();

        foreach (['classic' => 'phone-mock', 'bento' => 'bn-quote-mock', 'family' => 'fm-mock'] as $theme => $class) {
            $page = $this->get('/?theme='.$theme)->assertOk();

            $this->assertMatchesRegularExpression(
                '~<a class="'.$class.'"\s+href="'.preg_quote($quote, '~').'" target="_blank"[^>]*>(?:(?!</a>).)*Bấm để mở báo giá thật ↗~s',
                $page->getContent(),
            );
        }
    }

    public function test_booking_page_keeps_the_scheduled_start_field_in_presentation_mode(): void
    {
        config(['garage.preview' => true]);

        $this->get(route('public.booking.create', ['trinh-chieu' => 1]))->assertOk()
            ->assertSee('name="scheduled_start"', false);
    }

    public function test_journey_preview_is_read_only(): void
    {
        config(['garage.preview' => true]);
        $home = $this->get('/?theme=journey')->assertOk()->assertDontSee(url('/admin'), false);
        foreach (['quote', 'status'] as $screen) {
            $url = route('journey.demo', $screen);
            $home->assertSee($url, false);
            $this->get($url)->assertOk()->assertSee('DEMO-01')->assertSee('Toyota Vios')
                ->assertSee('495.000')->assertDontSee('<form', false);
        }
        config(['garage.preview' => false]);
        $this->get('/demo/journey/quote')->assertNotFound();
    }

    private function demoQuoteUrl(): string
    {
        $this->seed();

        $order = WorkOrder::query()->where('status', WorkOrderStatus::Quoted)->latest('id')->firstOrFail();

        return route('public.quote.show', app(QuoteApprovalService::class)->ensureToken($order));
    }
}
