<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'commission_rate',
        'branch_id',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'commission_rate' => 'decimal:2',
            'onboarding_tours_seen' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Email đăng nhập lưu chữ thường, để hai người không trùng nhau chỉ khác chữ hoa.
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => $value === null ? null : Str::lower(trim($value)));
    }

    /**
     * So email không phân biệt hoa thường (tài khoản tạo trước đây có thể còn chữ hoa).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWhereEmailIs(Builder $query, string $email): Builder
    {
        return $query->whereRaw('lower(email) = ?', [Str::lower(trim($email))]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeTechnicians(Builder $query): Builder
    {
        return $query->where('role', UserRole::Technician);
    }

    /**
     * Còn làm việc. Người đã nghỉ vẫn giữ tên trên lệnh cũ nhưng không đăng nhập, không được giao việc hay nhận thông báo.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // So với false: máy vừa cập nhật code mà chưa chạy migrate thì cột chưa có, không được khóa cả gara ở ngoài.
        return $panel->getId() === 'admin' && $this->is_active !== false;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isServiceAdvisor(): bool
    {
        return $this->role === UserRole::ServiceAdvisor;
    }

    public function isTechnician(): bool
    {
        return $this->role === UserRole::Technician;
    }

    /**
     * Giá vốn, lãi gộp, điều chỉnh tồn kho: chỉ chủ gara.
     */
    public function canSeeCosts(): bool
    {
        return $this->isAdmin();
    }

    /**
     * Đơn giá, tổng tiền, doanh thu: không hiển thị cho thợ.
     */
    public function canSeeMoney(): bool
    {
        return ! $this->isTechnician();
    }

    public function canSeeCustomerPhone(): bool
    {
        return ! $this->isTechnician() || config('garage.policies.technician_sees_phone');
    }

    /**
     * Robot dẫn đường: tour của trang này đã xem (hoặc bỏ qua) chưa.
     */
    public function hasSeenTour(string $tour): bool
    {
        return array_key_exists($tour, $this->onboarding_tours_seen ?? []);
    }

    public function markTourSeen(string $tour): void
    {
        if ($this->hasSeenTour($tour)) {
            return;
        }

        $this->forceFill([
            'onboarding_tours_seen' => [...($this->onboarding_tours_seen ?? []), $tour => now()->toDateTimeString()],
        ])->save();
    }

    /**
     * Người đang đăng nhập; null khi chạy console/queue.
     */
    public static function current(): ?self
    {
        $user = auth()->user();

        return $user instanceof self ? $user : null;
    }

    /**
     * Quyền theo người đang đăng nhập; console/seeder (không đăng nhập) được coi như chủ gara.
     */
    public static function currentCanSeeCosts(): bool
    {
        return self::current()?->canSeeCosts() ?? true;
    }

    public static function currentCanSeeCustomerPhone(): bool
    {
        return self::current()?->canSeeCustomerPhone() ?? true;
    }

    public static function currentCanSeeMoney(): bool
    {
        return self::current()?->canSeeMoney() ?? true;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function advisedWorkOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'service_advisor_id');
    }

    public function technicianWorkOrderItems(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class, 'technician_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Đã có tên trên lệnh, thẻ kho hoặc nhật ký: xóa đi thì chứng từ cũ và lương khoán mất tên người làm.
     */
    public function hasWorkHistory(): bool
    {
        return $this->advisedWorkOrders()->exists()
            || $this->technicianWorkOrderItems()->exists()
            || $this->stockTransactions()->exists()
            || $this->activityLogs()->exists();
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class, 'created_by');
    }
}
