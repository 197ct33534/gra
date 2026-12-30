<?php

namespace App\Models;

use App\Enums\EInvoiceStatus;
use App\Enums\InvoicePayer;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Helpers\LicensePlateHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Invoice extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'invoice_number',
        'work_order_id',
        'payer_type',
        'payer_name',
        'due_date',
        'vat_zero_reason',
        'total_amount',
        'paid_amount',
        'loyalty_points_redeemed',
        'loyalty_discount_amount',
        'credited_amount',
        'payment_method',
        'payment_status',
        'notes',
        'vat_rate',
        'amount_before_vat',
        'vat_amount',
        'einvoice_status',
        'einvoice_number',
        'einvoice_series',
        'einvoice_template',
        'einvoice_provider',
        'einvoice_provider_id',
        'einvoice_tax_authority_code',
        'einvoice_lookup_url',
        'einvoice_issued_at',
        'einvoice_canceled_at',
        'einvoice_error',
        'einvoice_payload',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'payer_type' => 'customer',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'loyalty_points_redeemed' => 'integer',
            'loyalty_discount_amount' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'payer_type' => InvoicePayer::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'vat_rate' => 'integer',
            'due_date' => 'date',
            'amount_before_vat' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'einvoice_status' => EInvoiceStatus::class,
            'einvoice_issued_at' => 'datetime',
            'einvoice_canceled_at' => 'datetime',
            'einvoice_payload' => 'array',
        ];
    }

    /**
     * Lúc tiền thật sự về (ngân hàng báo) cho lần lưu sắp tới; để trống = ngay lúc lưu.
     */
    public ?Carbon $receivedAt = null;

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function payer(): InvoicePayer
    {
        return $this->payer_type ?? InvoicePayer::Customer;
    }

    public function isInsurancePayer(): bool
    {
        return $this->payer() === InvoicePayer::Insurance;
    }

    /**
     * Số còn nợ tính trong SQL, cùng công thức với outstandingAmount().
     */
    public const OUTSTANDING_SQL = 'total_amount - COALESCE(loyalty_discount_amount, 0) - COALESCE(credited_amount, 0) - paid_amount';

    /**
     * Tổng phải thu sau khi trừ điểm loyalty và số đã điều chỉnh giảm / hoàn tiền.
     */
    public function amountDue(): float
    {
        return max(0.0, round((float) $this->total_amount - (float) $this->loyalty_discount_amount - (float) $this->credited_amount, 2));
    }

    public function outstandingAmount(): float
    {
        return max(0.0, round($this->amountDue() - (float) $this->paid_amount, 2));
    }

    /**
     * Hóa đơn đã lập bao nhiêu ngày, đếm theo ngày trên lịch Việt Nam (mọi màn hình dùng chung một cách đếm).
     */
    public function debtAgeDays(?Carbon $asOf = null): int
    {
        $timezone = (string) config('garage.timezone');
        $issued = ($this->created_at ?? now())->copy()->timezone($timezone)->startOfDay();

        return max(0, (int) $issued->diffInDays(($asOf ?? now())->copy()->timezone($timezone)->startOfDay()));
    }

    public static function statusFor(float $total, float $paid): PaymentStatus
    {
        if ($paid + 0.001 >= $total) {
            return PaymentStatus::Paid;
        }

        return $paid > 0 ? PaymentStatus::PartiallyPaid : PaymentStatus::Unpaid;
    }

    public function syncPaymentStatus(): void
    {
        $this->payment_status = self::statusFor($this->amountDue(), (float) $this->paid_amount);
    }

    /**
     * Tìm như khách và thu ngân hay hỏi: số hóa đơn, mã lệnh, biển số, số điện thoại, tên khách.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeMatchingSearch(Builder $query, string $search): void
    {
        $query->where(fn (Builder $query): Builder => $query
            ->where('invoice_number', 'like', '%'.$search.'%')
            ->orWhereHas('workOrder', fn (Builder $query): Builder => $query->where('code', 'like', '%'.$search.'%'))
            ->orWhereHas('workOrder', fn (Builder $query): Builder => LicensePlateHelper::applyOrderSearch($query, $search)));
    }

    /**
     * Hóa đơn còn phải thu.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeOutstanding(Builder $query): void
    {
        $query->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid]);
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    public function scopeForPayer(Builder $query, InvoicePayer $payer): void
    {
        $query->where('payer_type', $payer);
    }
}
