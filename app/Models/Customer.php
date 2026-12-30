<?php

namespace App\Models;

use App\Enums\CustomerType;
use App\Enums\InvoicePayer;
use App\Enums\LoyaltyTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Customer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'email',
        'address',
        'customer_type',
        'tax_code',
        'credit_limit',
        'payment_terms_days',
        'loyalty_points',
        'loyalty_tier',
        'wallet_balance',
        'reminder_opt_out',
        'messaging_opt_in',
        'messaging_opt_in_at',
        'messaging_opt_in_source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_type' => CustomerType::class,
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'loyalty_points' => 'integer',
            'loyalty_tier' => LoyaltyTier::class,
            'wallet_balance' => 'decimal:2',
            'reminder_opt_out' => 'boolean',
            'messaging_opt_in' => 'boolean',
            'messaging_opt_in_at' => 'datetime',
        ];
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function fleetContracts(): HasMany
    {
        return $this->hasMany(FleetContract::class);
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(CustomerWalletTransaction::class);
    }

    public function activeFleetContract(): ?FleetContract
    {
        return $this->fleetContracts()->active()->latest('id')->first();
    }

    /**
     * Số ngày được nợ của hóa đơn lập ngày này: theo hợp đồng đội xe đang áp dụng, không có thì theo hồ sơ khách.
     */
    public function paymentTermsDays(Carbon $invoicedAt): ?int
    {
        return $this->fleetContracts
            ->filter(fn (FleetContract $contract): bool => $contract->isInForce($invoicedAt))
            ->sortByDesc('id')
            ->first()?->payment_terms_days ?? $this->payment_terms_days;
    }

    /**
     * Khách còn nợ. Phần công ty bảo hiểm chưa trả không phải nợ của khách nên không tính vào hạn mức.
     */
    public function outstandingReceivable(): float
    {
        return (float) Invoice::query()
            ->forPayer(InvoicePayer::Customer)
            ->whereHas('workOrder', fn ($q) => $q->where('customer_id', $this->id))
            ->outstanding()
            ->get()
            ->sum(fn (Invoice $invoice): float => $invoice->outstandingAmount());
    }

    public function effectiveCreditLimit(): ?float
    {
        $contract = $this->activeFleetContract();

        if ($contract instanceof FleetContract && $contract->effectiveCreditLimit() !== null) {
            return $contract->effectiveCreditLimit();
        }

        // Hạn mức riêng chỉ dành cho doanh nghiệp; khách cá nhân không thấy ô này trên hồ sơ.
        return $this->customer_type === CustomerType::Company && $this->credit_limit !== null ? (float) $this->credit_limit : null;
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            if ($customer->messaging_opt_in && $customer->messaging_opt_in_at === null) {
                $customer->messaging_opt_in_at = now();
                $customer->messaging_opt_in_source ??= 'manual';
            }

            if ($customer->isDirty('customer_type') && $customer->customer_type === CustomerType::Individual) {
                $customer->credit_limit = null;
                $customer->payment_terms_days = 0;
            }

            if (! $customer->messaging_opt_in) {
                $customer->messaging_opt_in_at = null;
                $customer->messaging_opt_in_source = null;
            }
        });
    }
}
