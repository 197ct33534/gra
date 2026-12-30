<?php

namespace App\Models;

use App\Enums\StockTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransaction extends Model
{
    public const DIRECT_PURCHASE_NOTE = 'Mua ngoài';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'part_id',
        'transaction_type',
        'quantity',
        'unit_price',
        'reference_id',
        'note',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => StockTransactionType::class,
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'reference_id' => 'integer',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'reference_id');
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'reference_id');
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class, 'reference_id');
    }

    public function stockTransfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'reference_id');
    }

    /**
     * reference_id trỏ tới bảng nào là tùy loại giao dịch. Hàng mua ngoài cho xe cũng ghi "Nhập kho" nhưng theo lệnh, không theo phiếu nhập.
     */
    public function referenceRelation(): ?string
    {
        if ($this->reference_id === null) {
            return null;
        }

        return match ($this->transaction_type) {
            StockTransactionType::Import => str_starts_with((string) $this->note, self::DIRECT_PURCHASE_NOTE) ? 'workOrder' : 'goodsReceipt',
            StockTransactionType::ExportWorkOrder, StockTransactionType::Return => 'workOrder',
            StockTransactionType::StocktakeAdjustment => 'stocktake',
            StockTransactionType::TransferOut, StockTransactionType::TransferIn => 'stockTransfer',
            default => null,
        };
    }

    /**
     * Đơn giá của dòng này là giá bán (xuất cho xe, hoàn kho) hay giá vốn (các loại còn lại).
     */
    public function isSellingPrice(): bool
    {
        return in_array($this->transaction_type, [StockTransactionType::ExportWorkOrder, StockTransactionType::Return], true);
    }
}
