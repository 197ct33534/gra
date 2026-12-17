<?php

namespace Tests\Feature;

use App\Enums\WorkOrderItemType;
use App\Filament\Pages\FinancialReports;
use App\Models\User;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Services\PayrollService;
use App\Services\WarrantyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * PDF in ra phải giữ được dấu tiếng Việt: CSS nằm trong <style> và chữ dùng font
 * DejaVu Sans (font lõi Times/Helvetica của dompdf không có glyph tiếng Việt → "?").
 */
class PdfVietnameseRenderingTest extends TestCase
{
    use RefreshDatabase;

    private const PARTS_SENTENCE = 'Bảo hành phụ tùng 06 tháng hoặc 10.000 km';

    public function test_warranty_card_view_keeps_css_inside_style_tag(): void
    {
        $card = $this->issueDemoCards()->first();

        $html = view('pdf.warranty_card', ['card' => $card, 'garage' => config('garage')])->render();

        $this->assertMatchesRegularExpression('/<style[^>]*>.*font-family:\s*"?DejaVu Sans/s', $html);

        $withoutStyle = (string) preg_replace('/<style[^>]*>.*?<\/style>/s', '', $html);
        $this->assertStringNotContainsString('box-sizing', $withoutStyle, 'CSS thô lọt ra ngoài thẻ <style>.');
        $this->assertStringNotContainsString('@page', $withoutStyle, 'CSS thô lọt ra ngoài thẻ <style>.');
    }

    public function test_warranty_card_pdf_embeds_vietnamese_capable_font(): void
    {
        $card = $this->issueDemoCards()->first();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());

        $response = $this->get(route('warranty-cards.pdf', $card))->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertPdfUsesOnlyDejaVu((string) $response->getContent());
    }

    public function test_new_labour_card_does_not_store_global_parts_sentence(): void
    {
        $labour = $this->issueDemoCards()
            ->first(fn (WarrantyCard $c): bool => $c->item_type === WorkOrderItemType::Service);

        $this->assertNotNull($labour, 'Lệnh demo cần có hạng mục tiền công để sinh thẻ.');
        $this->assertStringNotContainsString(self::PARTS_SENTENCE, (string) $labour->terms);
    }

    public function test_labour_card_prints_its_own_period_not_parts_sentence(): void
    {
        $labour = $this->issueDemoCards()
            ->first(fn (WarrantyCard $c): bool => $c->item_type === WorkOrderItemType::Service);
        $this->assertNotNull($labour);

        // Dữ liệu cũ: thẻ tiền công 3 tháng nhưng terms đang lưu câu bảo hành phụ tùng toàn cục.
        $labour->forceFill([
            'starts_at' => '2026-01-09',
            'ends_at' => '2026-04-09',
            'end_odo' => null,
            'terms' => (string) config('garage.warranty_terms'),
        ])->save();

        $html = view('pdf.warranty_card', ['card' => $labour->fresh(), 'garage' => config('garage')])->render();

        $this->assertStringNotContainsString(self::PARTS_SENTENCE, $html);
        $this->assertStringContainsString('Bảo hành đến hết ngày 09/04/2026.', $html);
    }

    public function test_part_card_terms_use_card_date_and_km(): void
    {
        $card = $this->issueDemoCards()->first();
        $card->forceFill(['ends_at' => '2026-07-09', 'end_odo' => 65000, 'terms' => null])->save();

        $html = view('pdf.warranty_card', ['card' => $card->fresh(), 'garage' => config('garage')])->render();

        $this->assertStringContainsString(
            'Bảo hành đến hết ngày 09/07/2026 hoặc đến khi xe đạt 65.000 km, tùy điều kiện nào đến trước.',
            $html,
        );
    }

    public function test_card_with_own_policy_prints_that_policy(): void
    {
        $card = $this->issueDemoCards()->first();
        $card->forceFill(['terms' => 'Bảo hành 12 tháng theo chính sách hãng.'])->save();

        $html = view('pdf.warranty_card', ['card' => $card->fresh(), 'garage' => config('garage')])->render();

        $this->assertStringContainsString('Bảo hành 12 tháng theo chính sách hãng.', $html);
    }

    public function test_financial_summary_view_declares_font_family_explicitly(): void
    {
        $this->seed();
        $page = new FinancialReports;
        $page->month = PayrollService::currentMonth();

        $html = view('pdf.financial-summary', $page->pdfViewData())->render();

        $this->assertMatchesRegularExpression('/<style[^>]*>.*font-family:\s*"DejaVu Sans"/s', $html);
        $this->assertStringNotContainsString('font:12px DejaVu Sans', $html);
    }

    public function test_financial_summary_pdf_embeds_vietnamese_capable_font(): void
    {
        $this->seed();
        $page = new FinancialReports;
        $page->month = PayrollService::currentMonth();

        $this->assertPdfUsesOnlyDejaVu($page->makePdf()->output());
    }

    /**
     * @return Collection<int, WarrantyCard>
     */
    private function issueDemoCards(): Collection
    {
        $this->seed();
        $order = WorkOrder::query()->where('code', 'RO-DEMO-REV-001')->firstOrFail();
        app(WarrantyService::class)->issueCardsForDelivery($order->fresh(['items', 'vehicle.customer']));

        $cards = WarrantyCard::query()->where('work_order_id', $order->id)->orderBy('id')->get();
        $this->assertNotEmpty($cards);

        return $cards;
    }

    private function assertPdfUsesOnlyDejaVu(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF-', $pdf);
        preg_match_all('#/BaseFont\s*/([A-Za-z0-9+_-]+)#', $pdf, $m);
        $fonts = array_unique($m[1]);

        $this->assertNotEmpty($fonts);
        foreach ($fonts as $font) {
            $this->assertStringContainsString('DejaVuSans', $font, 'PDF dùng font không có dấu tiếng Việt: '.$font);
        }
    }
}
