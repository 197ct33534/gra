<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperatingExpense extends Model
{
    use BelongsToBranch;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'expense_date',
        'category',
        'description',
        'amount',
        'note',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            'Mặt bằng' => 'Mặt bằng',
            'Điện nước' => 'Điện nước',
            'Marketing' => 'Marketing',
            'Dụng cụ' => 'Dụng cụ',
            'Khác' => 'Khác',
        ];
    }
}
