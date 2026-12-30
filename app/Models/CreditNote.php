<?php

namespace App\Models;

use App\Enums\CreditNoteStatus;
use App\Enums\PaymentMethod;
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
