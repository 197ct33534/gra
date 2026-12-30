<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Lọc "Từ ngày – Đến ngày" theo ngày Việt Nam. DB lưu giờ UTC, so thẳng ngày thì việc làm từ 00:00 đến 07:00 bị xếp vào hôm trước.
 */
final class LocalDateRange
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array{from?: ?string, until?: ?string}  $data
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $column, array $data): Builder
    {
        $timezone = (string) config('garage.timezone');

        return $query
            ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '>=', Carbon::parse($date, $timezone)->startOfDay()->utc()))
            ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where($column, '<=', Carbon::parse($date, $timezone)->endOfDay()->utc()));
    }
}
