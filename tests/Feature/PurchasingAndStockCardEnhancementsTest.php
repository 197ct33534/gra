<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockTransactionType;
use App\Enums\SupplierBillStatus;
use App\Enums\SupplierPaymentMethod;
use App\Filament\Resources\GoodsReceipts\Pages\ViewGoodsReceipt;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\StockTransactions\Pages\ListStockTransactions;
use App\Filament\Resources\StockTransactions\StockTransactionResource;
use App\Filament\Resources\SupplierBills\Pages\ListSupplierBills;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\GoodsReceipt;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PurchasingAndStockCardEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_card_computes_chronological_running_balance_and_exports_excel(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $partA = Part::query()->create([
            'sku' => 'TEST-CARD-A',
            'name' => 'Lọc dầu thử nghiệm A',
            'unit' => 'cái',
            'cost_price' => 100000,
            'selling_price' => 180000,
            'stock_quantity' => 7,
            'reserved_quantity' => 0,
            'min_stock_alert' => 2,
        ]);

        $partB = Part::query()->create([
            'sku' => 'TEST-CARD-B',
            'name' => 'Bugi thử nghiệm B',
            'unit' => 'cái',
            'cost_price' => 80000,
            'selling_price' => 140000,
            'stock_quantity' => 20,
            'reserved_quantity' => 0,
            'min_stock_alert' => 4,
        ]);

        $t1 = StockTransaction::query()->create([
            'part_id' => $partA->id,
            'transaction_type' => StockTransactionType::Import,
            'quantity' => 10,
            'unit_price' => 100000,
            'note' => 'Nhập đợt 1',
            'created_by' => $admin->id,
            'created_at' => Carbon::parse('2026-10-01 08:00:00'),
        ]);

        $t2 = StockTransaction::query()->create([
            'part_id' => $partB->id,
            'transaction_type' => StockTransactionType::Import,
            'quantity' => 20,
            'unit_price' => 80000,
            'note' => 'Nhập B',
            'created_by' => $admin->id,
            'created_at' => Carbon::parse('2026-10-01 09:00:00'),
        ]);

        $t3 = StockTransaction::query()->create([
            'part_id' => $partA->id,
            'transaction_type' => StockTransactionType::ExportWorkOrder,
            'quantity' => -3,
            'unit_price' => 180000,
            'note' => 'Xuất sửa xe',
            'created_by' => $admin->id,
            'created_at' => Carbon::parse('2026-10-02 10:00:00'),
        ]);

        $balances = StockTransactionResource::getEloquentQuery()
            ->whereIn('id', [$t1->id, $t2->id, $t3->id])
            ->get()
            ->keyBy('id');

        $this->assertSame(10, (int) $balances[$t1->id]->getAttribute('running_balance'));
        $this->assertSame(20, (int) $balances[$t2->id]->getAttribute('running_balance'));
        $this->assertSame(7, (int) $balances[$t3->id]->getAttribute('running_balance'));

        Livewire::test(ListStockTransactions::class)
            ->assertCanSeeTableRecords([$t3, $t2, $t1])
            ->callAction('export')
            ->assertFileDownloaded();
    }

    public function test_legacy_opening_stock_is_included_even_when_card_is_filtered(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $part = Part::create([
            'sku' => 'OLD-CARD', 'name' => 'Lọc dầu', 'unit' => 'cái',
            'cost_price' => 50000, 'selling_price' => 80000, 'stock_quantity' => 10,
        ]);
        $this->freezeTime();
        $inventory = app(InventoryService::class);
        $first = $inventory->adjustStock($part, 8, $admin->id);
        $second = $inventory->adjustStock($part, 12, $admin->id);

        $this->assertSame(8, (int) StockTransactionResource::getEloquentQuery()->findOrFail($first->id)->running_balance);
        $this->assertSame(12, (int) StockTransactionResource::getEloquentQuery()->findOrFail($second->id)->running_balance);
    }

    public function test_order_view_refreshes_actions_items_and_bills_after_each_receipt(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);
        $supplier = Supplier::create(['code' => 'NCC-REFRESH', 'name' => 'NCC thử nghiệm']);
        $order = PurchaseOrder::create([
            'code' => 'PO-REFRESH',
            'supplier_id' => $supplier->id,
            'status' => PurchaseOrderStatus::Draft,
            'created_by' => $admin->id,
        ]);
        $item = $order->items()->create([
            'part_id' => Part::where('sku', 'CAST-5W30')->firstOrFail()->id,
            'quantity_ordered' => 10,
            'unit_cost' => 50000,
        ]);

        $page = Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
            ->callAction('markOrdered')
            ->assertHasNoActionErrors()
            ->assertSee('Đã đặt')
            ->assertActionHidden('markOrdered')
            ->assertActionVisible('receiveGoods');

        foreach ([6, 4] as $quantity) {
            $page->callAction('receiveGoods', [
                'invoice_no_supplier' => 'REFRESH-'.$quantity,
                'vat_rate' => 8,
                'lines' => [[
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_cost' => 50000,
                ]],
            ])->assertHasNoActionErrors()
                ->assertSee('REFRESH-'.$quantity);

            $quantities = $quantity === 6 ? [6, 4] : [10, 0];
            $this->assertMatchesRegularExpression(
                sprintf('/SL đã nhập\s+%d\s+SL còn lại\s+%d\b/u', ...$quantities),
                strip_tags($page->html()),
            );

            if ($quantity === 6) {
                $page->assertSee('Nhập một phần')
                    ->assertSee('324.000 đ')
                    ->assertActionVisible('receiveGoods')
                    ->assertActionHidden('cancelOrder');
            }
        }

        $page->assertSee('Đã nhập đủ')
            ->assertSee('REFRESH-6')
            ->assertSee('216.000 đ')
            ->assertActionHidden('receiveGoods');
    }

    public function test_full_purchasing_flow_and_supplier_debt_history_and_exports(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->actingAs($admin);

        $supplier = Supplier::query()->create([
            'name' => 'NCC Demo Luồng Mua',
            'code' => 'NCC-DEMO-99',
            'phone' => '0909888777',
            'payment_terms_days' => 15,
            'is_active' => true,
        ]);

        $part = Part::query()->where('sku', 'CAST-5W30')->firstOrFail();

        $purchasing = app(PurchasingService::class);
        $po = PurchaseOrder::query()->create([
            'code' => $purchasing->nextPurchaseOrderCode(),
            'supplier_id' => $supplier->id,
            'status' => PurchaseOrderStatus::Draft,
            'created_by' => $admin->id,
            'subtotal' => 0,
            'notes' => 'Đặt bổ sung dầu nhớt',
        ]);
        $po->items()->create([
            'part_id' => $part->id,
            'quantity_ordered' => 10,
            'quantity_received' => 0,
            'unit_cost' => 150000,
        ]);
        $po->recalculateSubtotal();

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->id])
            ->assertSee($po->code)
            ->callAction('markOrdered')
            ->assertHasNoActionErrors();

        $this->assertSame(PurchaseOrderStatus::Ordered, $po->fresh()->status);

        $poItem = $po->items()->sole();

        Livewire::test(ListPurchaseOrders::class)
            ->callTableAction('receiveGoods', $po->fresh(), data: [
                'invoice_no_supplier' => 'HD-NCC-99',
                'invoice_date' => now()->toDateString(),
                'vat_rate' => 8,
                'lines' => [
                    [
                        'purchase_order_item_id' => $poItem->id,
                        'quantity' => 10,
                        'unit_cost' => 150000,
                    ],
                ],
            ])
            ->assertHasNoTableActionErrors()
            ->callAction('export')
            ->assertFileDownloaded();

        $po->refresh();
        $this->assertSame(PurchaseOrderStatus::Received, $po->status);

        $receipt = GoodsReceipt::query()->where('purchase_order_id', $po->id)->sole();
        Livewire::test(ViewGoodsReceipt::class, ['record' => $receipt->id])
            ->assertSee($receipt->code)
            ->assertSee($part->sku)
            ->assertSee($part->name)
            ->assertSee('HD-NCC-99');

        $bill = SupplierBill::query()->where('goods_receipt_id', $receipt->id)->sole();
        $this->assertSame(SupplierBillStatus::Unpaid, $bill->status);

        Livewire::test(ListSuppliers::class)
            ->assertCanSeeTableRecords([$supplier]);

        Livewire::test(ListSupplierBills::class)
            ->callTableAction('pay', $bill, data: [
                'amount' => 1000000,
                'method' => SupplierPaymentMethod::BankTransfer->value,
                'paid_at' => now()->toDateTimeString(),
                'reference' => 'CK-NCC-01',
                'notes' => 'Thanh toán đợt 1',
            ])
            ->assertHasNoTableActionErrors()
            ->callTableAction('payments', $bill->fresh())
            ->assertHasNoTableActionErrors()
            ->callAction('export')
            ->assertFileDownloaded();

        $bill->refresh();
        $this->assertSame(SupplierBillStatus::PartiallyPaid, $bill->status);
        $this->assertSame('1000000.00', $bill->paid_amount);
    }
}
