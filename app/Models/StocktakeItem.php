<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StocktakeItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stocktake_id',
        'part_id',
        'system_quantity',
        'counted_quantity',
        'difference',
        'unit_cost',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'system_quantity' => 'integer',
            'counted_quantity' => 'integer',
            'difference' => 'integer',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function varianceValue(): float
    {
        if ($this->difference === null) {
            return 0.0;
        }

        return round((float) $this->difference * (float) $this->unit_cost, 2);
    }

    /**
     * Số đếm phải so với tồn sổ đúng lúc nhập số đếm: kho vẫn xuất nhập trong lúc phiếu đang mở.
     */
    protected static function booted(): void
    {
        static::saving(function (StocktakeItem $item): void {
            if ($item->counted_quantity !== null && $item->isDirty('counted_quantity')) {
                $item->system_quantity = (int) Part::query()->whereKey($item->part_id)->value('stock_quantity');
            }

            $item->difference = $item->counted_quantity === null ? null : $item->counted_quantity - (int) $item->system_quantity;
        });
    }
}
