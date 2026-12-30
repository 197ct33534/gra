<?php

namespace App\Models;

use App\Enums\CreditNoteStatus;
use App\Enums\PaymentMethod;
use App\Enums\WorkOrderStatus;
use App\Services\PayrollService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CreditNote extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'invoice_id',
        'work_order_id',
        'amount',
        'refund_method',
        'reason',
        'restock',
        'status',
        'created_by',
        'issued_at',
        'notes',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refund_method' => PaymentMethod::class,
            'restock' => 'boolean',
            'status' => CreditNoteStatus::class,
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * Tiền đã hoàn lại khách trong khoảng thời gian, tính theo ngày lập phiếu.
     */
    public static function refundedBetween(Carbon $from, Carbon $to): float
    {
        return round((float) self::query()
            ->where('status', CreditNoteStatus::Issued)
            ->whereBetween('issued_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->sum('amount'), 2);
    }

    /**
     * Phiếu trừ vào lãi gộp và doanh số cố vấn của tháng này: theo tháng hoàn tiền, hoặc tháng giao xe nếu gara chọn vậy.
     *
     * @return Collection<int, CreditNote>
     */
    public static function deductedInMonth(string $month): Collection
    {
        ['start' => $start, 'end' => $end] = PayrollService::monthRange($month);

        return self::query()
            ->where('status', CreditNoteStatus::Issued)
            ->when(
                config('garage.policies.refund_month') === 'delivery',
                fn (Builder $query): Builder => $query->whereHas('workOrder', fn (Builder $query): Builder => $query
                    ->where('status', WorkOrderStatus::Delivered)
                    ->whereBetween('delivered_at', [$start, $end])),
                fn (Builder $query): Builder => $query->whereBetween('issued_at', [$start, $end]),
            )
            ->with(['invoice', 'workOrder.items'])
            ->get();
    }

    public function amountBeforeVat(): float
    {
        return round((float) $this->amount / (1 + (int) $this->invoice?->vat_rate / 100), 2);
    }

    /**
     * Giá vốn của phụ tùng kho khách trả lại theo phiếu này.
     */
    public function restockedCost(): float
    {
        return $this->restock
            ? round((float) $this->workOrder?->items
                ->filter(fn (WorkOrderItem $item): bool => $item->is_approved && $item->isStockPart())
                ->sum(fn (WorkOrderItem $item): float => $item->totalCost()), 2)
            : 0.0;
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
