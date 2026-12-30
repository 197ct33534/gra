<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Branch extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'address',
        'hotline',
        'is_active',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function cashSessions(): HasMany
    {
        return $this->hasMany(CashSession::class);
    }

    public function operatingExpenses(): HasMany
    {
        return $this->hasMany(OperatingExpense::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public static function cleanCode(?string $code): string
    {
        return Str::upper(trim((string) $code));
    }

    /**
     * Dữ liệu đang gắn với chi nhánh, VD ['1 nhân viên', '5 lệnh sửa chữa']. Rỗng là xóa được.
     *
     * @return list<string>
     */
    public function usage(): array
    {
        $counts = [
            'nhân viên' => $this->users()->count(),
            'lệnh sửa chữa' => $this->workOrders()->count(),
            'lịch hẹn' => $this->appointments()->count(),
            'phụ tùng' => $this->parts()->count(),
            'ca quỹ' => $this->cashSessions()->count(),
            'khoản chi phí' => $this->operatingExpenses()->count(),
            'phiếu chuyển kho' => StockTransfer::query()->where('from_branch_id', $this->id)->orWhere('to_branch_id', $this->id)->count(),
        ];

        return array_values(array_map(
            fn (string $label, int $count): string => $count.' '.$label,
            array_keys(array_filter($counts)),
            array_filter($counts),
        ));
    }

    /**
     * @param  Builder<Branch>  $query
     * @return Builder<Branch>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Có từ hai chi nhánh thì cùng một SKU nằm ở nhiều kho, màn kho phải ghi kèm mã chi nhánh.
     */
    public static function isMultiple(): bool
    {
        return once(fn (): bool => static::query()->count() > 1);
    }

    public static function defaultId(): ?int
    {
        $id = static::query()->where('is_default', true)->value('id')
            ?? static::query()->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
    }
}
