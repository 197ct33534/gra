<?php

namespace App\Support;

class Showroom
{
    public static function data(): array
    {
        $site = config('showroom');
        array_walk_recursive($site, static function (&$value): void {
            if (is_string($value)) {
                $value = trim($value);
                if (in_array(mb_strtolower($value), ['chưa có', 'chờ cập nhật', '[tên khách]', '[dòng xe]', '[dịch vụ]'], true)) {
                    $value = null;
                }
            }
        });
        foreach (['phone', 'address', 'zalo', 'hours', 'maps'] as $key) {
            $site[$key] = (string) $site[$key];
        }
        if ($site['zalo'] && preg_match('/^\+?[\d .-]+$/', $site['zalo'])) {
            $site['zalo'] = 'https://zalo.me/'.preg_replace('/\D/', '', $site['zalo']);
        }
        foreach (['zalo', 'maps'] as $key) {
            if (! preg_match('~^https?://~i', $site[$key])) {
                $site[$key] = '';
            }
        }
        $site['has_contact'] = $site['phone'] || $site['address'] || $site['hours'] || $site['maps'] || $site['zalo'];
        $site['stats'] = array_filter($site['stats'], 'filled');
        $site['reviews'] = array_filter($site['reviews'], fn ($review) =>
            filled($review['name'] ?? null) && filled($review['car'] ?? null)
            && filled($review['service'] ?? null) && filled($review['quote'] ?? null)
        );
        // Tiêu đề mục đánh giá: dữ liệu mẫu ghi rõ là minh họa, nhưng nhẹ nhàng hơn chữ "mẫu" ở mọi chỗ.
        $site['reviews_title'] = $site['sample'] ? 'Nhận xét minh họa' : 'Đánh giá của khách hàng';
        $site['has_prices'] = count(array_filter(array_column($site['services'], 'price'), 'filled')) >= 3;
        if (! $site['reviews']) {
            unset($site['menu']['danh-gia']);
        }
        if (! $site['has_contact']) {
            unset($site['menu']['lien-he']);
        }

        return $site;
    }
}
