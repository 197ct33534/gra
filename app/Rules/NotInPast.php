<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Giờ gõ trên form (giờ Việt Nam) không được ở quá khứ. Giờ đã lưu sẵn thì không xét lại.
 */
class NotInPast implements ValidationRule
{
    public function __construct(private readonly ?Carbon $saved = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $time = filled($value) ? Carbon::parse((string) $value, (string) config('garage.timezone')) : null;
        } catch (Throwable) {
            return; // Giờ gõ sai dạng do rule khác báo.
        }

        if ($time === null || $this->saved?->copy()->startOfMinute()->equalTo($time->copy()->startOfMinute())) {
            return;
        }

        if ($time->lt(now()->startOfMinute())) {
            $fail('Giờ hẹn giao đã qua. Chọn giờ từ bây giờ trở đi.');
        }
    }
}
