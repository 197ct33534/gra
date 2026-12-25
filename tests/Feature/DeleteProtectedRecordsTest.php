<?php

namespace Tests\Feature;

use App\Enums\InvoicePayer;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Parts\Pages\EditPart;
use App\Filament\Resources\Parts\Pages\ListParts;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\ListWorkOrders;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\InventoryService;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bản ghi đã gắn chứng từ không xóa được: phải báo lý do, không lỗi 500 và không mất ảnh.
 */
class DeleteProtectedRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const BLOCKED_TITLE = 'Không xóa được vì đã có dữ liệu liên quan';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_deleting_part_with_stock_history_explains_why_it_is_blocked(): void
    {
        $part = $this->part('QA-USED', 10);

        Livewire::test(EditPart::class, ['record' => $part->id])
            ->callAction('delete')
            ->assertNotified(self::BLOCKED_TITLE);

        $this->assertModelExists($part);
    }

    public function test_part_without_history_is_still_deleted(): void
    {
        $part = $this->part('QA-UNUSED', 0);

        Livewire::test(EditPart::class, ['record' => $part->id])->callAction('delete');

        $this->assertModelMissing($part);
    }

    public function test_blocked_work_order_delete_keeps_reception_photos(): void
    {
        $order = $this->invoicedOrderWithPhoto();
        $path = $order->getFirstMedia('reception_photos')->getPath();

        Livewire::test(EditWorkOrder::class, ['record' => $order->id])
            ->callAction('delete')
            ->assertNotified(self::BLOCKED_TITLE);

        $this->assertModelExists($order);
        $this->assertCount(1, $order->fresh()->getMedia('reception_photos'));
        $this->assertFileExists($path);
    }

    public function test_blocked_bulk_delete_keeps_reception_photos(): void
    {
        $order = $this->invoicedOrderWithPhoto();
        $path = $order->getFirstMedia('reception_photos')->getPath();

        Livewire::test(ListWorkOrders::class)
            ->selectTableRecords([$order->id])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

        $this->assertModelExists($order);
        $this->assertCount(1, $order->fresh()->getMedia('reception_photos'));
        $this->assertFileExists($path);
    }

    public function test_bulk_delete_removes_only_unused_parts(): void
    {
        $used = $this->part('QA-USED', 10);
        $unused = $this->part('QA-UNUSED', 0);

        Livewire::test(ListParts::class)
            ->selectTableRecords([$used->id, $unused->id])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }

    private function part(string $sku, int $stock): Part
    {
        return app(InventoryService::class)->createPart([
            'sku' => $sku, 'name' => $sku, 'unit' => 'Cái',
            'category_id' => Part::query()->firstOrFail()->category_id,
            'cost_price' => 50000, 'selling_price' => 80000, 'stock_quantity' => $stock,
        ], $this->admin->id);
    }

    private function invoicedOrderWithPhoto(): WorkOrder
    {
        Storage::fake('public');
        config(['media-library.disk_name' => 'public']);

        $order = WorkOrder::query()->firstOrFail();
        if (! $order->invoices()->exists()) {
            Invoice::query()->create([
                'work_order_id' => $order->id,
                'invoice_number' => 'QA-INV-1',
                'payer_type' => InvoicePayer::Customer,
                'payment_method' => PaymentMethod::Cash,
                'total_amount' => 100000,
                'paid_amount' => 0,
            ]);
        }
        $order->addMedia(UploadedFile::fake()->image('xe.jpg'))->toMediaCollection('reception_photos');

        return $order->fresh();
    }
}
