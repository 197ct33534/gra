<?php

namespace Tests\Feature;

use App\Filament\Pages\NpsReport;
use App\Filament\Resources\CustomerFeedback\Pages\ListCustomerFeedback;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\QuickReceptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Đánh giá KH và Báo cáo NPS: tìm được, đọc hết nhận xét, đúng tháng theo giờ Việt Nam.
 */
class CustomerFeedbackAndNpsGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 16:00:00', self::TZ));
        $this->seed();
        WorkOrder::query()->update(['feedback_at' => null, 'feedback_score' => null, 'feedback_comment' => null]);
        $this->actingAs(User::query()->where('email', 'sa@gara.vn')->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function feedback(int $number, int $score, string $at, ?string $comment = null): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive(['license_plate' => '92P-001.0'.$number, 'phone' => '091330150'.$number, 'customer_name' => 'PCL Đánh giá '.$number, 'reception_odo' => 10000], auth()->id());
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'feedback_score' => $score, 'feedback_comment' => $comment, 'feedback_at' => Carbon::parse($at, self::TZ)->utc()])->saveQuietly();

        return $order->refresh();
    }

    public function test_feedback_is_found_by_plate_customer_and_phone_and_shown_in_full(): void
    {
        $long = str_repeat('Xe giao trễ, không ai báo. ', 8).'Gọi lại cho tôi hôm nay.';
        $order = $this->feedback(1, 1, '2026-12-20 09:00', $long);
        $other = $this->feedback(2, 5, '2026-12-21 09:00');

        foreach ([$order->code, '92P-001.01', '92p00101', 'PCL Đánh giá 1', '0913 301 501'] as $search) {
            Livewire::test(ListCustomerFeedback::class)->searchTable($search)->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$other]);
        }
        Livewire::test(ListCustomerFeedback::class)->assertSee('Gọi lại cho tôi hôm nay.')->assertSeeHtml('/admin/work-orders/'.$order->id);
    }

    public function test_report_month_follows_vietnam_time_and_numbers_are_readable(): void
    {
        $this->feedback(1, 5, '2026-12-01 00:05');
        $this->feedback(2, 1, '2026-11-30 23:55');
        $this->feedback(3, 5, '2026-12-31 23:59:59');
        $this->feedback(4, 2, '2026-12-15 12:00');

        $page = Livewire::test(NpsReport::class);
        $this->assertSame([3, 2, 1, 33.3], array_values(array_intersect_key($page->instance()->getStats(), array_flip(['count', 'promoters', 'detractors', 'nps']))));
        $page->assertSee('33,3')->assertDontSee('33.3');

        // Tháng chưa có đánh giá: không ghi điểm 0 vì khách chưa chấm gì.
        $page->set('month', '2026-05')->assertSee('Chưa có đánh giá nào trong tháng này.')->assertDontSee('0,00');
    }

    public function test_export_uses_vietnamese_labels(): void
    {
        $this->feedback(1, 5, '2026-12-01 00:05');
        $file = tempnam(sys_get_temp_dir(), 'nps');
        ob_start();
        $page = app(NpsReport::class);
        $page->mount();
        $page->exportExcel()->sendContent();
        file_put_contents($file, ob_get_clean());
        $zip = new \ZipArchive;
        $zip->open($file);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($file);

        $this->assertStringContainsString('12/2026', $xml);
        $this->assertStringNotContainsString('Promoters', $xml);
        $this->assertStringNotContainsString('Detractors', $xml);
    }
}
