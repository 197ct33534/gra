<?php

namespace App\Models;

use App\Enums\WorkOrderItemType;
use App\Models\Concerns\KeptWhileInUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use KeptWhileInUse;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'labor_cost',
        'technician_payout',
        'standard_time_minutes',
        'warranty_months',
        'warranty_km',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'labor_cost' => 'decimal:2',
            'technician_payout' => 'decimal:2',
            'standard_time_minutes' => 'integer',
            'warranty_months' => 'integer',
            'warranty_km' => 'integer',
        ];
    }

    protected function catalogItemType(): WorkOrderItemType
    {
        return WorkOrderItemType::Service;
    }

    public function workOrderItems(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class, 'item_id')
            ->where('work_order_items.item_type', WorkOrderItemType::Service->value);
    }
}
