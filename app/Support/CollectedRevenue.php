<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Support\Carbon;

/**
 * Tiền đã thu theo ngày cho Bảng điều khiển: theo ngày thu tiền, hoặc theo ngày lập hóa đơn nếu gara chọn vậy.
 */
class CollectedRevenue
{
    public static function byPaymentDate(): bool
    {
        return config('garage.policies.revenue_date') !== 'invoice';
    }

    /**
     * @param  Carbon  $start  giờ Việt Nam
     * @param  Carbon  $end  giờ Việt Nam
     * @return array<string, float> ngày Y-m-d (giờ Việt Nam) => số tiền
     */
    public static function byDay(Carbon $start, Carbon $end): array
    {
        [$query, $date, $amount] = self::byPaymentDate()
            ? [InvoicePayment::query()->whereHas('invoice'), 'paid_at', 'amount']
            : [Invoice::query(), 'created_at', 'paid_amount'];

        return $query
            ->whereBetween($date, [$start->copy()->utc(), $end->copy()->endOfDay()->utc()])
            ->get([$date, $amount])
            ->groupBy(fn (Invoice|InvoicePayment $row): string => $row->{$date}?->copy()->timezone((string) config('garage.timezone'))->toDateString() ?? '')
            ->map(fn ($rows): float => round((float) $rows->sum($amount), 2))
            ->all();
    }
}
