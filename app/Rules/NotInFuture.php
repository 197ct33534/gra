<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Ngày hoặc giờ gõ trên form (giờ Việt Nam) không được ở tương lai.
 */
class NotInFuture implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $isFuture = filled($value) && Carbon::parse((string) $value, (string) config('garage.timezone'))->isFuture();
        } catch (Throwable) {
            return; // Ngày gõ sai dạng do rule khác báo.
        }

        if ($isFuture) {
            $fail(':Attribute không được ở tương lai.');
        }
    }
}
