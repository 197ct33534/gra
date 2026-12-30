<?php

namespace App\Models;

use App\Enums\SupplierBillStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SupplierBill extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'supplier_id',
        'goods_receipt_id',
        'bill_number',
        'bill_date',
        'due_date',
        'vat_rate',
        'amount_before_vat',
        'vat_amount',
        'total_amount',
        'paid_amount',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'due_date' => 'date',
            'vat_rate' => 'integer',
            'amount_before_vat' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => SupplierBillStatus::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function outstandingAmount(): float
    {
        return max(0.0, round((float) $this->total_amount - (float) $this->paid_amount, 2));
    }

    /**
     * @param  Builder<SupplierBill>  $query
     * @return Builder<SupplierBill>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [
            SupplierBillStatus::Unpaid->value,
            SupplierBillStatus::PartiallyPaid->value,
        ]);
    }

    /**
     * Quá hạn tính từ ngày hôm sau của hạn trả, theo giờ Việt Nam.
     *
     * @param  Builder<SupplierBill>  $query
     * @return Builder<SupplierBill>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where(fn (Builder $query): Builder => $query
            ->whereDate('due_date', '<', self::today())
            ->when(config('garage.policies.pay_now_becomes_overdue'), fn (Builder $query): Builder => $query
                ->orWhere(fn (Builder $query): Builder => $query->whereNull('due_date')->whereDate('bill_date', '<', self::today()))));
    }

    public function isOverdue(): bool
    {
        $due = $this->dueOn();

        return $due !== null
            && $this->status !== SupplierBillStatus::Paid
            && $due->toDateString() < self::today();
    }

    /**
     * Ngày phải trả. "Trả ngay" (không có hạn) thì tới hạn ngay ngày hóa đơn.
     */
    public function dueOn(): ?Carbon
    {
        return $this->due_date ?? (config('garage.policies.pay_now_becomes_overdue') ? $this->bill_date : null);
    }

    private static function today(): string
    {
        return now((string) config('garage.timezone'))->toDateString();
    }

    public function refreshPaymentStatus(): void
    {
        $this->status = SupplierBillStatus::for((float) $this->total_amount, (float) $this->paid_amount);
        $this->save();
    }
}
