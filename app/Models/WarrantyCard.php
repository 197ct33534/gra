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
        return $this->status === WarrantyCardStatus::Active
            && ! $this->isPastDate($date)
            && ! $this->isPastOdo($odo);
    }

    /**
     * Còn hạn hết ngày ends_at theo giờ Việt Nam (DB và now() là UTC, chậm hơn 7 tiếng).
     */
    public function isPastDate(?Carbon $date = null): bool
    {
        return $this->ends_at !== null
            && ($date ?? now())->copy()->timezone((string) config('garage.timezone'))->toDateString() > $this->ends_at->toDateString();
    }

    public function isPastOdo(?int $odo): bool
    {
        return $odo !== null && $this->end_odo !== null && $odo > $this->end_odo;
    }

    /**
     * Tình trạng thật lúc xem: không có việc nào tự đổi cột status khi thẻ quá ngày hoặc xe chạy quá số km.
     */
    public function currentStatus(): WarrantyCardStatus
    {
        return $this->status === WarrantyCardStatus::Active && ! $this->isValidAt(odo: $this->vehicle?->current_odo)
            ? WarrantyCardStatus::Expired
            : $this->status;
    }

    /**
     * Lọc theo currentStatus().
     *
     * @param  Builder<WarrantyCard>  $query
     */
    public function scopeWithCurrentStatus(Builder $query, WarrantyCardStatus $status): void
    {
        match ($status) {
            WarrantyCardStatus::Active => $query->active(),
            WarrantyCardStatus::Expired => $query->where(fn (Builder $query): Builder => $query
                ->where('status', WarrantyCardStatus::Expired)
                ->orWhere(fn (Builder $query): Builder => $query->where('status', WarrantyCardStatus::Active)->pastLimits())),
            default => $query->where('status', $status),
        };
    }

    /**
     * Quá ngày hoặc quá số km.
     *
     * @param  Builder<WarrantyCard>  $query
     */
    public function scopePastLimits(Builder $query): void
    {
        $query->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('ends_at')
                ->whereDate('ends_at', '<', now((string) config('garage.timezone'))->toDateString()))
            ->orWhere(fn (Builder $query): Builder => $query
                ->whereNotNull('end_odo')
                ->whereHas('vehicle', fn (Builder $query): Builder => $query->whereColumn('vehicles.current_odo', '>', 'warranty_cards.end_odo'))));
    }

    /**
     * Còn dùng được: chưa bảo hành lần nào, chưa quá ngày, chưa quá km.
     *
     * @param  Builder<WarrantyCard>  $query
     * @return Builder<WarrantyCard>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', WarrantyCardStatus::Active)->whereNot(fn (Builder $query): Builder => $query->pastLimits());
    }

    /**
     * @param  Builder<WarrantyCard>  $query
     * @return Builder<WarrantyCard>
     */
    public function scopeExpiringSoon(Builder $query, int $withinDays = 30): Builder
    {
        $today = now((string) config('garage.timezone'));

        // So theo ngày: cột lưu kèm 00:00:00 nên so chuỗi sẽ rớt thẻ hết hạn đúng ngày cuối.
        return $query->active()
            ->whereDate('ends_at', '>=', $today->toDateString())
            ->whereDate('ends_at', '<=', $today->copy()->addDays($withinDays)->toDateString());
    }
}
