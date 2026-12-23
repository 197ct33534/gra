<?php

namespace Tests\Feature;

use App\Console\Commands\ImportDemoGarages;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Showroom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoGarageTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/demo-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config([
            'garage.name' => 'Trung Nghĩa',
            'garage.preview' => true,
            'garage.demo_file' => $this->dir.'/gara.json',
            'showroom.sample' => true,
            'showroom.stats' => ['Điểm đánh giá' => '4,8/5'],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function import(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(['Tên trên Google Maps', 'Tỉnh / thành hiện hành', 'Địa chỉ trên Google Maps', 'Điện thoại', 'Google Maps', 'Website / mạng xã hội'], null, 'B6');
        $sheet->fromArray(['Garage Minh Anh Auto - Cứu Hộ 24/7', 'Đà Nẵng', '12 Hùng Vương', '+84 909 000 111', 'Mở', ''], null, 'B7');
        $sheet->getCell('F7')->getHyperlink()->setUrl('https://www.google.com/maps?cid=1');
        (new Xlsx($book))->save($this->dir.'/gara.xlsx');
        $this->artisan('garage:demo-import', ['file' => $this->dir.'/gara.xlsx'])->assertSuccessful();

        return array_key_first(json_decode(file_get_contents($this->dir.'/gara.json'), true));
    }

    #[DataProvider('themes')]
    public function test_demo_uses_only_the_garages_own_details(string $theme): void
    {
        $slug = $this->import();
        $original = [config('garage'), config('showroom')];

        $this->get("/?gara={$slug}&theme={$theme}")->assertOk()
            ->assertSee('Garage Minh Anh Auto')->assertDontSee('Gara ô tô Garage')
            ->assertSee('12 Hùng Vương, Đà Nẵng')->assertSee('0909 000 111')
            ->assertSee('https://www.google.com/maps?cid=1')
            ->assertSee('Cứu hộ, sửa lưu động')
            ->assertSee('chưa phải website chính thức')->assertSee('noindex')
            ->assertDontSee('4,8/5')->assertDontSee('Trung Nghĩa');

        // Giữ gara khi sang trang đặt lịch, ?gara=0 thì về bản mẫu.
        $this->get('/dat-lich')->assertOk()->assertSee('Garage Minh Anh Auto')->assertSee('value="rescue"', false);
        config(['garage' => $original[0], 'showroom' => $original[1]]); // chạy thật thì mỗi lượt xem nạp lại cấu hình
        $this->get('/?gara=0')->assertSee('Trung Nghĩa')->assertDontSee('Minh Anh');
    }

    public static function themes(): array
    {
        return array_map(fn (string $t): array => [$t], ['classic', 'night', 'family', 'swiss', 'bento', 'journey']);
    }

    public function test_renamed_garage_keeps_its_link_and_name_after_reimport(): void
    {
        $slug = $this->import();
        $this->artisan('garage:demo-rename', ['gara' => $slug, 'name' => 'Ô tô Minh Ánh'])->assertSuccessful();
        $this->artisan('garage:demo-rename', ['gara' => 'khong-co', 'name' => 'X'])->assertFailed();

        $this->assertSame($slug, $this->import());
        $this->get("/?gara={$slug}")->assertOk()->assertSee('Ô tô Minh Ánh')->assertDontSee('Minh Anh Auto');
    }

    public function test_real_website_ignores_demo_garages(): void
    {
        $slug = $this->import();
        config(['garage.preview' => false]);

        $this->get("/?gara={$slug}")->assertOk()->assertDontSee('Minh Anh');
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->get('/demo-gara')->assertNotFound();
    }

    public function test_prospect_list_is_for_admins_only(): void
    {
        $this->import();

        $this->assertDirectoryDoesNotExist(public_path('demo-gara'));
        $this->get('/?gara=khong-co')->assertNotFound();
        $this->get('/demo-gara')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => UserRole::Technician]))->get('/demo-gara')->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->get('/demo-gara')->assertOk()->assertSee('Garage Minh Anh Auto - Cứu Hộ 24/7');
    }

    public function test_photos_appear_only_when_the_garage_has_them(): void
    {
        config(['showroom.sample' => false, 'showroom.photo_dir' => 'gara-khong-co']);
        $this->get('/')->assertOk()->assertDontSee('id="hinh-anh"', false)->assertDontSee('#hinh-anh');

        $dir = 'anh-demo-gara/test-'.uniqid();
        File::ensureDirectoryExists(public_path($dir));
        try {
            File::put(public_path($dir.'/mat-tien.jpg'), 'x');
            File::put(public_path($dir.'/01 thay dầu Vios.jpg'), 'x');
            File::put(public_path($dir.'/IMG_1234.jpg'), 'x');
            config(['showroom.photo_dir' => $dir]);
            $this->get('/')->assertSee($dir.'/mat-tien.jpg')->assertSee('Thay dầu Vios')
                ->assertDontSee('IMG 1234')->assertDontSee('Chỗ đặt ảnh thật');
        } finally {
            File::deleteDirectory(public_path($dir));
        }
    }

    public function test_names_and_hours_are_cleaned(): void
    {
        $this->assertSame('Gara ô tô Trung Nghĩa', Showroom::title('Trung Nghĩa'));
        $this->assertSame('Ô tô Đại Thống', Showroom::title('Ô tô Đại Thống'));
        $this->assertSame('Auto Kinh Bắc', ImportDemoGarages::shortName('Gara ô tô Bắc Ninh - Auto Kinh Bắc', 'Bắc Ninh'));
        $this->assertSame('Gara Thắng Duyên', ImportDemoGarages::shortName('Gara Thắng Duyên_ Sửa Chữa Ôtô / Cứu Hộ24/24'));
        $this->assertSame('Thứ 2 – Thứ 7: 08:00–17:00', ImportDemoGarages::hours([...array_fill(0, 6, '08:00–17:00'), 'Đóng cửa']));
        $this->assertSame('Mở cửa 24/24, cả tuần', ImportDemoGarages::hours(array_fill(0, 7, '24h')));
    }
}
