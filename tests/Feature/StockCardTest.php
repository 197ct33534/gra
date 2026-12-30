<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\StockTransactionType;
use App\Filament\Resources\StockTransactions\Pages\ListStockTransactions;
use App\Filament\Resources\StockTransactions\StockTransactionResource;
use App\Models\Part;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CreditNoteService;
use App\Services\InventoryService;
use App\Services\PurchasingService;
use App\Services\QuickReceptionService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Thẻ kho: mã phiếu, tìm kiếm, lọc ngày, giá vốn, khớp tồn (PCL TK-C02, C03, C04, C07, C09, C10).
 */
class StockCardTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private User $advisor;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
        $this->part = app(InventoryService::class)->createPart([
            'sku' => 'PCL-TK', 'name' => 'PCL Lọc dầu', 'unit' => 'cái', 'oem_code' => 'OEM-9001',
            'cost_price' => 50000, 'selling_price' => 80000, 'stock_quantity' => 20, 'min_stock_alert' => 0,
        ], $this->admin->id);
    }

    /** @param array<string, mixed> $item */
    private function deliveredOrder(array $item = [], bool $deliver = true): WorkOrder
    {
        $order = app(QuickReceptionService::class)->receive([
            'license_plate' => '88T-001.01', 'phone' => '0912880201', 'customer_name' => 'PCL Thẻ kho',
            'brand' => 'Toyota', 'model' => 'Vios', 'reception_odo' => 10000, 'package_ids' => [],
        ], $this->advisor->id);
        $order->items()->create($item + ['item_type' => 'part', 'item_id' => $this->part->id, 'quantity' => 2, 'unit_price' => 80000]);
        $service = app(WorkOrderService::class);
        $service->recalculateTotals($order);
        $service->approveWorkOrder($order, $this->advisor->id);
        $service->issueInvoice($order, PaymentMethod::BankTransfer, (float) $order->fresh()->final_amount);

        if ($deliver) {
            $service->completeDelivery($order->fresh(), $this->advisor->id);
        }

        return $order->fresh();
    }

    private function assertLedgerMatchesStock(): void
    {
        foreach (Part::query()->where('sku', 'like', 'PCL-%')->withSum('stockTransactions', 'quantity')->get() as $part) {
            $this->assertSame((int) $part->stock_quantity, (int) $part->stock_transactions_sum_quantity, $part->sku);
        }
    }

    public function test_reference_shows_real_document_code_and_link(): void
    {
        $receipt = app(PurchasingService::class)->receiveGoods(Supplier::query()->firstOrFail(), [['part_id' => $this->part->id, 'quantity' => 10, 'unit_cost' => 56000]], $this->admin->id);
        $order = $this->deliveredOrder();
        $outside = Part::query()->create(['sku' => 'PCL-NGOAI', 'name' => 'PCL Cảm biến', 'unit' => 'cái', 'cost_price' => 0, 'selling_price' => 0, 'stock_quantity' => 0]);
        $other = app(QuickReceptionService::class)->receive([
            'license_plate' => '88T-001.03', 'phone' => '0912880203', 'customer_name' => 'PCL Mua ngoài',
            'brand' => 'Toyota', 'model' => 'Vios', 'reception_odo' => 10000, 'package_ids' => [],
        ], $this->advisor->id);
        $other->items()->create(['item_type' => 'part', 'item_id' => $outside->id, 'quantity' => 1, 'unit_price' => 900000, 'cost_price' => 700000, 'item_source' => 'direct_purchase']);
        app(WorkOrderService::class)->approveWorkOrder($other, $this->advisor->id);

        $rows = StockTransactionResource::getEloquentQuery()->get()->groupBy('part_id');
        $label = fn (Part $part, StockTransactionType $type): string => StockTransactionResource::referenceLabel($rows[$part->id]->where('transaction_type', $type)->sortByDesc('id')->first());

        $this->assertSame($receipt->code, $label($this->part, StockTransactionType::Import));
        $this->assertSame($order->code, $label($this->part, StockTransactionType::ExportWorkOrder));
        $this->assertSame($other->code, $label($outside, StockTransactionType::Import));
        $import = $rows[$this->part->id]->where('reference_id', $receipt->id)->where('transaction_type', StockTransactionType::Import)->first();
        $this->assertStringContainsString('/goods-receipts/'.$receipt->id, (string) StockTransactionResource::referenceUrl($import));
        $this->assertLedgerMatchesStock();
    }

    public function test_search_by_plate_phone_order_receipt_and_oem_code(): void
    {
        $receipt = app(PurchasingService::class)->receiveGoods(Supplier::query()->firstOrFail(), [['part_id' => $this->part->id, 'quantity' => 10, 'unit_cost' => 56000]], $this->admin->id);
        $order = $this->deliveredOrder();
        $export = StockTransaction::query()->where('reference_id', $order->id)->where('transaction_type', StockTransactionType::ExportWorkOrder)->firstOrFail();
        $import = StockTransaction::query()->where('part_id', $this->part->id)->where('reference_id', $receipt->id)->where('transaction_type', StockTransactionType::Import)->firstOrFail();

        foreach (['88t00101', '0912880201', 'PCL Thẻ kho', $order->code] as $search) {
            Livewire::test(ListStockTransactions::class)->searchTable($search)->assertCanSeeTableRecords([$export])->assertCanNotSeeTableRecords([$import]);
        }

        Livewire::test(ListStockTransactions::class)->searchTable($receipt->code)->assertCanSeeTableRecords([$import])->assertCanNotSeeTableRecords([$export]);
        Livewire::test(ListStockTransactions::class)->searchTable('OEM-9001')->assertCanSeeTableRecords([$import, $export]);
    }

    public function test_date_filter_uses_vietnam_days_also_from_a_link(): void
    {
        $today = now(self::TZ)->startOfDay();
        $rows = [];
        foreach (['late' => $today->copy()->subMinutes(30), 'early' => $today->copy()->addMinutes(30)] as $key => $at) {
            $rows[$key] = StockTransaction::query()->create(['part_id' => $this->part->id, 'transaction_type' => StockTransactionType::StocktakeAdjustment, 'quantity' => 1, 'unit_price' => 50000, 'created_by' => $this->admin->id]);
            StockTransaction::query()->whereKey($rows[$key]->id)->update(['created_at' => $at->copy()->utc()]);
        }
        $day = $today->toDateString();

        Livewire::test(ListStockTransactions::class)->searchTable('PCL-TK')
            ->filterTable('created_at', ['from' => $day, 'until' => $day])
            ->assertCanSeeTableRecords([$rows['early']])->assertCanNotSeeTableRecords([$rows['late']])
            ->assertSee('Từ ngày '.$today->format('d/m/Y'));

        Livewire::withQueryParams(['filters' => ['created_at' => ['from' => $day, 'until' => $day]], 'search' => 'PCL-TK'])
            ->test(ListStockTransactions::class)
            ->assertCanSeeTableRecords([$rows['early']])->assertCanNotSeeTableRecords([$rows['late']]);
    }

    public function test_advisor_sees_selling_price_but_not_cost(): void
    {
        $order = $this->deliveredOrder();
        $export = StockTransaction::query()->where('reference_id', $order->id)->where('part_id', $this->part->id)->firstOrFail();
        $opening = StockTransaction::query()->where('part_id', $this->part->id)->where('transaction_type', StockTransactionType::Import)->firstOrFail();

        $this->assertSame(50000.0, StockTransactionResource::visiblePrice($opening));
        $this->actingAs($this->advisor);
        $this->assertNull(StockTransactionResource::visiblePrice($opening));
        $this->assertSame(80000.0, StockTransactionResource::visiblePrice($export));
        Livewire::test(ListStockTransactions::class)->searchTable('PCL-TK')->assertSee('80.000')->assertDontSee('50.000 đ')
            ->callAction('export')->assertFileDownloaded();
    }

    public function test_restock_on_refund_is_noted_with_the_credit_note_code(): void
    {
        $order = $this->deliveredOrder();
        $this->assertSame(18, $this->part->fresh()->stock_quantity);
        $note = app(CreditNoteService::class)->issue($order->invoices()->firstOrFail(), 50000, 'PCL khách trả hàng', $this->admin->id, true, null, PaymentMethod::BankTransfer);

        $this->assertSame(20, $this->part->fresh()->stock_quantity);
        $this->assertSame('Hoàn kho theo phiếu điều chỉnh giảm '.$note->code, StockTransaction::query()->where('transaction_type', StockTransactionType::Return)->where('reference_id', $order->id)->value('note'));
        $this->assertLedgerMatchesStock();
    }
}
