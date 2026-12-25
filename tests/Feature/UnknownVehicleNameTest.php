<?php

namespace Tests\Feature;

use App\Filament\Pages\WorkshopBoard;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Services\CustomerPortalService;
use App\Services\MessagingService;
use App\Services\QuickReceptionService;
use App\Services\QuoteApprovalService;
use App\Services\WorkOrderPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Xe tiếp nhận nhanh / đặt lịch web chưa có hãng, dòng xe: khách không được thấy "Chưa rõ Chưa rõ".
 */
class UnknownVehicleNameTest extends TestCase
{
    use RefreshDatabase;

    private const UNKNOWN = QuickReceptionService::UNKNOWN;

    private WorkOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->order = WorkOrder::query()->with('vehicle.customer')->firstOrFail();
        $this->order->vehicle->update(['brand' => self::UNKNOWN, 'model' => self::UNKNOWN, 'year' => null]);
    }

    public function test_name_keeps_only_known_parts(): void
    {
        $name = fn (?string $brand, ?string $model, ?int $year = null, bool $withYear = true): string => Vehicle::nameOf(
            new Vehicle(['brand' => $brand, 'model' => $model, 'year' => $year]),
            $withYear,
        );

        $this->assertSame('Toyota Vios 2022', $name('Toyota', 'Vios', 2022));
        $this->assertSame('Toyota Vios', $name('Toyota', 'Vios', 2022, false));
        $this->assertSame('Toyota', $name('Toyota', self::UNKNOWN));
        $this->assertSame('', $name(self::UNKNOWN, self::UNKNOWN));
        $this->assertSame('', Vehicle::nameOf(null));
    }

    public function test_customer_pages_hide_the_unknown_name(): void
    {
        $portal = app(CustomerPortalService::class);

        foreach ([
            app(QuoteApprovalService::class)->publicUrl($this->order),
            $portal->statusUrl($this->order),
            $portal->feedbackUrl($this->order),
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSee($this->order->vehicle->license_plate)
                ->assertDontSee(self::UNKNOWN);
        }
    }

    public function test_printed_documents_hide_the_unknown_name(): void
    {
        $printer = app(WorkOrderPrintService::class);
        $invoice = $this->order->invoices()->first() ?? Invoice::query()->create([
            'work_order_id' => $this->order->id,
            'invoice_number' => 'QA-INV-1',
            'payer_type' => 'customer',
            'payment_method' => 'cash',
            'total_amount' => 100000,
            'paid_amount' => 0,
        ]);
        $card = new WarrantyCard(['code' => 'BH-QA', 'item_type' => 'part', 'starts_at' => now(), 'ends_at' => now()->addMonth()]);
        $card->setRelations(['vehicle' => $this->order->vehicle, 'customer' => $this->order->vehicle->customer, 'workOrder' => $this->order]);

        foreach ([
            'pdf.quotation' => $printer->quotationData($this->order),
            'pdf.job_card' => $printer->jobCardData($this->order),
            'pdf.invoice' => $printer->invoiceData($this->order, $invoice),
            'pdf.warranty_card' => ['card' => $card, 'garage' => config('garage')],
        ] as $view => $data) {
            $html = view($view, $data)->render();
            $this->assertStringNotContainsString(self::UNKNOWN, $html, $view);
            $this->assertStringNotContainsString('( )', $html, $view);
            $this->assertStringNotContainsString('()', strip_tags((string) preg_replace('/<style.*?<\/style>/s', '', $html)), $view);
        }
    }

    public function test_reminder_message_names_the_car_by_plate_only(): void
    {
        $body = app(MessagingService::class)->reminderBody($this->order->vehicle->fresh());

        $this->assertStringContainsString('Xe '.$this->order->vehicle->license_plate.' ', $body);
        $this->assertStringNotContainsString(self::UNKNOWN, $body);
        $this->assertStringNotContainsString('()', $body);
    }

    public function test_staff_screens_show_unknown_once(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());

        $this->get('/admin/vehicles')->assertOk()
            ->assertSee(self::UNKNOWN)
            ->assertDontSee(self::UNKNOWN.' '.self::UNKNOWN);
        Livewire::test(WorkshopBoard::class)->assertDontSee(self::UNKNOWN.' '.self::UNKNOWN);
    }
}
