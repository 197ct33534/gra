<?php

namespace App\Filament\Support;

use App\Models\Vehicle;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Schemas\Components\Utilities\Get;

/**
 * ODO tăng bất thường (thường là gõ dư số 0) thì hiện ô xác nhận, tích vào mới lưu được.
 */
class OdoCheck
{
    /** Xe mới chưa có số cũ để so: từ mức này mới hỏi lại. */
    private const NEW_VEHICLE_LIMIT = 1_000_000;

    /**
     * @param  Closure  $vehicle  trả về xe đang nhập (null nếu xe mới), nhận $get và $record của form
     * @param  Closure|null  $saved  ODO đã lưu trên lệnh đang sửa: giữ nguyên số đó thì không hỏi lại
     */
    public static function confirm(Closure $vehicle, ?Closure $saved = null): Checkbox
    {
        $warning = function (Get $get, Checkbox $component) use ($vehicle, $saved): ?string {
            $odo = (int) $get('reception_odo');

            if ($saved !== null && $odo === $component->evaluate($saved)) {
                return null;
            }

            return self::warning($component->evaluate($vehicle), $odo);
        };

        return Checkbox::make('odo_confirmed')
            ->label('Đã xem lại đồng hồ, số km này đúng')
            ->helperText($warning)
            ->visible(fn (Get $get, Checkbox $component): bool => $warning($get, $component) !== null)
            ->accepted()
            ->validationMessages(['accepted' => 'Số km tăng bất thường. Kiểm tra lại, đúng rồi thì tích vào ô này.'])
            ->dehydrated(false);
    }

    public static function warning(?Vehicle $vehicle, int $odo): ?string
    {
        $limit = (int) config('garage.policies.odo_jump_km');

        if ($limit <= 0) {
            return null;
        }

        $km = fn (int $value): string => number_format($value, 0, ',', '.').' km';
        $last = (int) $vehicle?->current_odo;

        if ($last === 0) {
            return $odo >= self::NEW_VEHICLE_LIMIT ? $km($odo).' là rất lớn. Có gõ dư số 0 không?' : null;
        }

        return $odo - $last > $limit
            ? 'Lần trước '.$km($last).', nay '.$km($odo).': tăng '.$km($odo - $last).'. Có gõ dư số 0 không?'
            : null;
    }
}
