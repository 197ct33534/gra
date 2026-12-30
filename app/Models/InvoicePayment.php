<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một lần thu (dương) hoặc trả lại (âm) trên hóa đơn. InvoiceObserver tự ghi mỗi khi số đã thu đổi.
 */
class InvoicePayment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['invoice_id', 'amount', 'paid_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
