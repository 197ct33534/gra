<?php

namespace App\Filament\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tìm trong danh mục mà không cần gõ đúng dấu, đúng chữ hoa: "dia phanh", "ĐĨA PHANH" đều ra "Đĩa phanh".
 *
 * SQLite chỉ đổi hoa / thường được chữ không dấu nên phải so trong PHP. Chỉ dùng cho danh mục (vài nghìn dòng),
 * không dùng cho lệnh, hóa đơn.
 */
final class AccentlessSearch
{
    /**
     * Đặt vào ->searchable(query: AccentlessSearch::in(['name', 'sku'])).
     *
     * @param  list<string>  $columns
     */
    public static function in(array $columns): Closure
    {
        return fn (Builder $query, string $search): Builder => $query->whereKey(self::ids($query->getModel(), $columns, self::fold($search)));
    }

    public static function fold(?string $text): string
    {
        return mb_strtolower(Str::ascii((string) $text));
    }

    /**
     * @param  list<string>  $columns
     * @return list<int>
     */
    private static function ids(Model $model, array $columns, string $needle): array
    {
        return $model->newQueryWithoutScopes()->toBase()->get(['id', ...$columns])
            ->filter(fn (object $row): bool => collect($columns)->contains(fn (string $column): bool => str_contains(self::fold($row->{$column}), $needle)))
            ->pluck('id')
            ->all();
    }
}
