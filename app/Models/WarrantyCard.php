<?php

namespace App\Models;

use App\Enums\WarrantyCardStatus;
use App\Enums\WorkOrderItemType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class WarrantyCard extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'vehicle_id',
        'customer_id',
        'work_order_id',
        'work_order_item_id',
        'item_type',
        'item_id',
        'item_name',
        'starts_at',
        'ends_at',
        'start_odo',
        'end_odo',
        'status',
        'terms',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => WorkOrderItemType::class,
            'starts_at' => 'date',
            'ends_at' => 'date',
            'start_odo' => 'integer',
            'end_odo' => 'integer',
            'status' => WarrantyCardStatus::class,
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }

    /**
     * Điều khoản in trên phiếu: chính sách riêng của hạng mục nếu có; nếu không thì
     * câu mô tả đúng thời hạn của chính thẻ (ngày hết hạn / km), không dùng câu chung
     * "Bảo hành phụ tùng 06 tháng…" vì có thể mâu thuẫn với thẻ tiền công 3 tháng.
     */
    public function printedTerms(): string
    {
        $terms = trim((string) $this->terms);
        $globalSentences = array_filter([
            trim((string) config('garage.warranty_terms')),
            trim((string) config('garage.warranty')),
        ]);

        if ($terms !== '' && ! in_array($terms, $globalSentences, true)) {
            return $terms;
        }

        return static::describePeriod($this->ends_at, $this->end_odo);
    }

    public static function describePeriod(?Carbon $endsAt, ?int $endOdo): string
    {
        $date = $endsAt?->format('d/m/Y');
        $km = $endOdo !== null ? number_format($endOdo, 0, ',', '.').' km' : null;

        return match (true) {
            $date !== null && $km !== null => "Bảo hành đến hết ngày {$date} hoặc đến khi xe đạt {$km}, tùy điều kiện nào đến trước.",
            $date !== null => "Bảo hành đến hết ngày {$date}.",
            $km !== null => "Bảo hành đến khi xe đạt {$km}.",
            default => 'Thời hạn bảo hành theo thông tin trên phiếu.',
        };
    }

    public function isValidAt(?Carbon $date = null, ?int $odo = null): bool
    {
        if ($this->status !== WarrantyCardStatus::Active) {
            return false;
        }

        $date ??= now();

        if ($this->ends_at instanceof Carbon && $date->startOfDay()->gt($this->ends_at->copy()->endOfDay())) {
            return false;
        }

        if ($odo !== null && $this->end_odo !== null && $odo > $this->end_odo) {
            return false;
        }

        return true;
    }

    /**
     * @param  Builder<WarrantyCard>  $query
     * @return Builder<WarrantyCard>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', WarrantyCardStatus::Active);
    }

    /**
     * @param  Builder<WarrantyCard>  $query
     * @return Builder<WarrantyCard>
     */
    public function scopeExpiringSoon(Builder $query, int $withinDays = 30): Builder
    {
        return $query->active()
            ->whereNotNull('ends_at')
            ->whereBetween('ends_at', [now()->toDateString(), now()->addDays($withinDays)->toDateString()]);
    }
}
