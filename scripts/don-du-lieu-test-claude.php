<?php

/**
 * Dọn dữ liệu TEST-CLAUDE tạo khi test trên website ngày 25/12/2026. Chạy một lần rồi có thể xóa file này.
 *
 *   php scripts/don-du-lieu-test-claude.php          Chỉ xem trước, không xóa gì.
 *   php scripts/don-du-lieu-test-claude.php --xoa    Xóa thật (nên chạy "php artisan garage:backup" trước).
 *
 * Nếu có dữ liệu khác đang dùng tới bản ghi thử thì script dừng, không xóa gì.
 * Nhật ký thao tác (activity_logs) được giữ nguyên.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
(require __DIR__.'/../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$ids = fn (string $table, Closure $where): array => $where(DB::table($table))->pluck('id')->all();

$run = function (bool $delete) use ($ids): array {
    // Bản ghi gốc: khớp chính xác mã / tên đã tạo.
    $customers = $ids('customers', fn ($q) => $q->where('name', 'TEST-CLAUDE Khách')->where('phone', '0900000000'));
    $parts = $ids('parts', fn ($q) => $q->where('sku', 'TEST-CLAUDE-01'));
    $suppliers = $ids('suppliers', fn ($q) => $q->where('code', 'TEST-CLAUDE-NCC'));
    $categories = $ids('part_categories', fn ($q) => $q->where('name', 'TEST-CLAUDE Nhóm'));
    $vehicles = $ids('vehicles', fn ($q) => $q->where('license_plate', '99T99999')->whereIn('customer_id', $customers));
    $orders = $ids('work_orders', fn ($q) => $q->where('code', 'RO-20261225-0001')->whereIn('vehicle_id', $vehicles));
    $invoices = $ids('invoices', fn ($q) => $q->where('invoice_number', 'INV-20261225-0001')->whereIn('work_order_id', $orders));
    $purchases = $ids('purchase_orders', fn ($q) => $q->whereIn('code', ['PO-20261225-0001', 'PO-20261225-0002'])->whereIn('supplier_id', $suppliers));
    $receipts = $ids('goods_receipts', fn ($q) => $q->where('code', 'GR-20261225-0001')->whereIn('purchase_order_id', $purchases));
    $stocktakes = $ids('stocktakes', fn ($q) => $q->whereIn('code', ['KK-20261225-0001', 'KK-20261225-0002'])->where('note', 'like', 'TEST-CLAUDE%'));
    $sessions = $ids('cash_sessions', fn ($q) => $q->where('note', 'like', '%TEST-CLAUDE%'));
    $items = $ids('work_order_items', fn ($q) => $q->whereIn('work_order_id', $orders));

    // Thứ tự xóa: bảng con trước, bảng cha sau.
    $targets = [
        'cash_movements' => $ids('cash_movements', fn ($q) => $q->whereIn('cash_session_id', $sessions)),
        'cash_sessions' => $sessions,
        'loyalty_transactions' => $ids('loyalty_transactions', fn ($q) => $q->whereIn('customer_id', $customers)),
        'customer_wallet_transactions' => $ids('customer_wallet_transactions', fn ($q) => $q->whereIn('customer_id', $customers)),
        'customer_messages' => $ids('customer_messages', fn ($q) => $q->whereIn('customer_id', $customers)),
        'warranty_cards' => $ids('warranty_cards', fn ($q) => $q->whereIn('work_order_id', $orders)),
        'invoices' => $invoices,
        'work_order_items' => $items,
        'work_orders' => $orders,
        'vehicles' => $vehicles,
        'customers' => $customers,
        'stock_transactions' => $ids('stock_transactions', fn ($q) => $q->whereIn('part_id', $parts)),
        'stocktake_items' => $ids('stocktake_items', fn ($q) => $q->whereIn('stocktake_id', $stocktakes)),
        'stocktakes' => $stocktakes,
        'supplier_bills' => $ids('supplier_bills', fn ($q) => $q->whereIn('goods_receipt_id', $receipts)),
        'goods_receipt_items' => $ids('goods_receipt_items', fn ($q) => $q->whereIn('goods_receipt_id', $receipts)),
        'goods_receipts' => $receipts,
        'purchase_order_items' => $ids('purchase_order_items', fn ($q) => $q->whereIn('purchase_order_id', $purchases)),
        'purchase_orders' => $purchases,
        'parts' => $parts,
        'suppliers' => $suppliers,
        'part_categories' => $categories,
    ];

    $problems = [];

    // 1. Không dòng nào ngoài danh sách được trỏ tới bản ghi sắp xóa (kể cả khóa ngoại cascade / set null).
    foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
        foreach (Schema::getForeignKeys($table['name']) as $key) {
            $parentIds = $targets[$key['foreign_table']] ?? [];
            if ($parentIds === []) {
                continue;
            }

            $outside = DB::table($table['name'])
                ->whereIn($key['columns'][0], $parentIds)
                ->whereNotIn('id', $targets[$table['name']] ?? [])
                ->count();
            if ($outside > 0) {
                $problems[] = "{$table['name']}: {$outside} dòng khác đang dùng {$key['foreign_table']} thử";
            }
        }
    }

    // 2. Quan hệ không có khóa ngoại: hạng mục lệnh, gói dịch vụ, ảnh đính kèm.
    foreach (['work_order_items', 'service_package_items', 'vehicle_recommendations'] as $table) {
        $outside = DB::table($table)->where('item_type', 'part')->whereIn('item_id', $parts)
            ->whereNotIn('id', $targets[$table] ?? [])->count();
        if ($outside > 0) {
            $problems[] = "{$table}: {$outside} dòng khác đang dùng phụ tùng thử";
        }
    }
    $media = DB::table('media')
        ->where(fn ($q) => $q->where(fn ($q) => $q->where('model_type', 'like', '%WorkOrder')->whereIn('model_id', $orders))
            ->orWhere(fn ($q) => $q->where('model_type', 'like', '%Vehicle')->whereIn('model_id', $vehicles)))
        ->count();
    if ($media > 0) {
        $problems[] = "media: {$media} ảnh đính kèm lệnh / xe thử";
    }

    // 3. Chứng từ thử không được chứa dữ liệu thật.
    $otherLines = DB::table('stocktake_items')->whereIn('stocktake_id', $stocktakes)->whereNotIn('part_id', $parts)->count();
    if ($otherLines > 0) {
        $problems[] = "stocktake_items: phiếu kiểm kê thử có {$otherLines} phụ tùng khác";
    }
    $otherCash = DB::table('cash_movements')->whereIn('cash_session_id', $sessions)
        ->where(fn ($q) => $q->whereNull('note')->orWhere(fn ($q) => $q
            ->where('note', 'not like', '%TEST-CLAUDE%')
            ->where('note', 'not like', '%INV-20261225-0001%')))
        ->count();
    if ($otherCash > 0) {
        $problems[] = "cash_movements: ca quỹ thử có {$otherCash} khoản thu chi khác";
    }

    if ($delete && $problems === []) {
        foreach ($targets as $table => $rows) {
            DB::table($table)->whereIn('id', $rows)->delete();
        }
    }

    return [array_map('count', $targets), $problems];
};

$delete = in_array('--xoa', $argv, true);
[$counts, $problems] = DB::transaction(fn (): array => $run($delete));

echo 'Database: '.DB::connection()->getDatabaseName().' ('.DB::connection()->getDriverName().")\n\n";
foreach ($counts as $table => $count) {
    printf("  %-30s %d\n", $table, $count);
}
printf("  %-30s %d\n\n", 'TỔNG', array_sum($counts));

if ($problems !== []) {
    echo "DỪNG, KHÔNG XÓA GÌ. Có dữ liệu khác liên quan:\n  - ".implode("\n  - ", $problems)."\n";
    exit(1);
}

echo $delete ? "Đã xóa xong các dòng trên.\n" : "Mới xem trước, chưa xóa gì. Thêm --xoa để xóa thật.\n";
