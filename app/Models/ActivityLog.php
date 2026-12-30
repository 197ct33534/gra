<?php

namespace App\Models;

use App\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Nhật ký thao tác nhạy cảm (giá, giảm giá, xóa, chỉnh kho). Chỉ ghi thêm, không sửa.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTOR_CUSTOMER = 'customer';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'event',
        'subject_type',
        'subject_id',
        'subject_label',
        'description',
        'properties',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => ActivityEvent::class,
            'properties' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actorName(): string
    {
        return $this->user?->name
            ?? (($this->properties['actor'] ?? null) === self::ACTOR_CUSTOMER ? 'Khách (qua link)' : 'Hệ thống');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
