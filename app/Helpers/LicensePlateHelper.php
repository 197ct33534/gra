<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Builder;

final class LicensePlateHelper
{
    /**
     * "51f-123.45", "51f12345", "51F 123.45" đều về "51F12345".
     */
    public static function clean(?string $plate): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $plate)) ?? '';
    }

    /**
     * Biểu thức SQL bỏ dấu chấm, gạch ngang, khoảng trắng của cột biển số để so với chuỗi đã clean().
     */
    public static function cleanedColumnSql(string $column): string
    {
        return "replace(replace(replace(replace(upper({$column}), '-', ''), '.', ''), ' ', ''), '_', '')";
    }

    /**
     * Tìm xe theo biển số (bỏ qua ký tự đặc biệt) hoặc theo số điện thoại/tên chủ xe.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function applyVehicleSearch(Builder $query, string $search, string $plateColumn = 'vehicles.license_plate'): Builder
    {
        $plate = self::clean($search);

        return $query->where(function (Builder $query) use ($search, $plate, $plateColumn): void {
            if ($plate !== '') {
                $query->orWhereRaw(self::cleanedColumnSql($plateColumn).' like ?', ['%'.$plate.'%']);
            }

            $query->orWhereHas('customer', fn (Builder $query): Builder => self::applyCustomerSearch($query, $search));
        });
    }

    /**
     * Tìm lệnh sửa chữa theo biển số, hoặc theo khách của chính lệnh đó (không phải chủ xe hiện tại).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query  truy vấn trên bảng work_orders
     * @return Builder<TModel>
     */
    public static function applyOrderSearch(Builder $query, string $search): Builder
    {
        $plate = self::clean($search);

        return $query->where(fn (Builder $query): Builder => $query
            ->whereHas('customer', fn (Builder $query): Builder => self::applyCustomerSearch($query, $search))
            ->when($plate !== '', fn (Builder $query): Builder => $query->orWhereHas(
                'vehicle',
                fn (Builder $query): Builder => $query->whereRaw(self::cleanedColumnSql('license_plate').' like ?', ['%'.$plate.'%']),
            )));
    }

    /**
     * Tìm khách theo số điện thoại (bỏ dấu cách/chấm, "+84 901..." hiểu là "0901...") hoặc theo tên.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query  truy vấn trên bảng customers
     * @return Builder<TModel>
     */
    public static function applyCustomerSearch(Builder $query, string $search): Builder
    {
        $phone = preg_replace('/\D/', '', $search) ?? '';
        // DB lưu "0901234567"; khách đọc số dạng quốc tế 84 + 9 số.
        if (strlen($phone) === 11 && str_starts_with($phone, '84')) {
            $phone = '0'.substr($phone, 2);
        }
        $name = trim($search);

        return $query->where(function (Builder $query) use ($phone, $name): void {
            if (strlen($phone) >= 3) {
                $query->orWhere('phone', 'like', '%'.$phone.'%');
            }

            if ($name !== '') {
                $query->orWhere('name', 'like', '%'.$name.'%');
            }
        });
    }
}
