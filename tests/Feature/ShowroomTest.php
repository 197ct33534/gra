<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowroomTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_details_and_incomplete_reviews_are_hidden(): void
    {
        foreach (['address', 'hours', 'phone', 'zalo', 'maps'] as $key) {
            config(["showroom.$key" => null]);
        }
        config([
            'showroom.stats' => ['Bảo hành' => 'chưa có'],
            'showroom.address' => 'Chờ cập nhật',
            'showroom.reviews' => [['name' => 'Chưa đủ thông tin']],
            'showroom.services.maintenance.price' => '100.000đ',
            'showroom.services.repair.price' => '200.000đ',
            'showroom.services.bodywork.price' => null,
        ]);
        foreach (['/', '/dat-lich'] as $url) {
            $this->get($url)->assertOk()->assertSee('Từ 100.000đ')
                ->assertDontSee('Chờ cập nhật')->assertDontSee('chờ cập nhật')
                ->assertDontSee('Xem bảng giá')->assertDontSee('#danh-gia')->assertDontSee('#lien-he')
                ->assertDontSee('Chưa đủ thông tin')->assertDontSee('tel:')->assertDontSee('Zalo')
                ->assertDontSee('Bảo hành');
        }
        $this->get('/')->assertSee('Xem dịch vụ')->assertDontSee('class="proof"', false);
    }

    public function test_confirmed_fields_are_shared_between_pages(): void
    {
        config([
            'showroom.phone' => '0900 000 000',
            'showroom.zalo' => '0900 000 000',
            'showroom.hours' => '08h–17h',
            'showroom.stats' => ['Bảo hành' => '6 tháng', 'Năm hoạt động' => null],
            'showroom.reviews' => [['name' => 'A', 'car' => 'B', 'service' => 'C', 'quote' => 'Nhận xét thử']],
            'showroom.services.maintenance.duration' => '45 phút',
        ]);
        foreach (['maintenance', 'repair', 'bodywork'] as $key) {
            config(["showroom.services.$key.price" => '100.000đ']);
        }
        foreach (['/', '/dat-lich'] as $url) {
            $this->get($url)->assertOk()->assertSee('tel:0900000000')->assertSee('https://zalo.me/0900000000')
                ->assertSee('08h–17h')->assertSee('Từ 100.000đ')->assertSee('45 phút');
        }
        $this->get('/')->assertSee('Xem bảng giá')->assertSee('Nhận xét thử')
            ->assertSee('6 tháng')->assertDontSee('Năm hoạt động');
    }
}
