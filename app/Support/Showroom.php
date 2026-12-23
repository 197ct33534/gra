<?php

namespace App\Support;

class Showroom
{
    /** Tên để đọc trong câu: "Trung Nghĩa" → "Gara ô tô Trung Nghĩa"; tên đã nói rõ là gara thì giữ nguyên. */
    public static function title(string $name): string
    {
        return self::namesItself($name) ? $name : 'Gara ô tô '.$name;
    }

    public static function namesItself(string $name): bool
    {
        return (bool) preg_match('/\b(gara|garage|ga ra|ô ?tô|oto|auto|workshop|service|car|cứu hộ|xưởng)\b/iu', $name);
    }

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
        foreach (['phone', 'address', 'zalo', 'facebook', 'hours', 'maps'] as $key) {
            $site[$key] = (string) $site[$key];
        }
        if ($site['zalo'] && preg_match('/^\+?[\d .-]+$/', $site['zalo'])) {
            $site['zalo'] = 'https://zalo.me/'.preg_replace('/\D/', '', $site['zalo']);
        }
        foreach (['zalo', 'facebook', 'maps'] as $key) {
            if (! preg_match('~^https?://~i', $site[$key])) {
                $site[$key] = '';
            }
        }
        $site['has_contact'] = $site['phone'] || $site['address'] || $site['hours'] || $site['maps'] || $site['zalo'] || $site['facebook'];
        $site['stats'] = array_filter($site['stats'], 'filled');
        $site['reviews'] = array_filter($site['reviews'], fn ($review) =>
            filled($review['name'] ?? null) && filled($review['car'] ?? null)
            && filled($review['service'] ?? null) && filled($review['quote'] ?? null)
        );
        // Tiêu đề mục đánh giá: dữ liệu mẫu ghi rõ là minh họa, nhưng nhẹ nhàng hơn chữ "mẫu" ở mọi chỗ.
        $site['reviews_title'] = $site['sample'] ? 'Nhận xét minh họa' : 'Đánh giá của khách hàng';
        $site['services'] = self::services($site['services']);
        $site['service_text'] = self::sentence(array_slice(array_column($site['services'], 'short'), 0, 4));
        $site = self::photos($site);
        $site['has_prices'] = count(array_filter(array_column($site['services'], 'price'), 'filled')) >= 3;
        if (! $site['reviews']) {
            unset($site['menu']['danh-gia']);
        }
        if (! $site['gallery']) {
            unset($site['menu']['hinh-anh']);
        }
        if (! $site['has_contact']) {
            unset($site['menu']['lien-he']);
        }

        return $site;
    }

    /** Ghép nhóm dịch vụ gara chọn (garage.public_services) với danh mục có sẵn và giá riêng của gara. */
    private static function services(array $own): array
    {
        $services = [];
        foreach (config('garage.public_services') as $key => $name) {
            $services[$key] = array_replace(
                ['short' => mb_strtolower($name), 'detail' => '', 'items' => [], 'icon' => null, 'price' => null, 'duration' => null],
                config("service_catalog.$key", []),
                array_filter($own[$key] ?? [], 'filled'),
            );
        }

        return $services;
    }

    private static function sentence(array $parts): string
    {
        $last = array_pop($parts);

        return $parts ? implode(', ', $parts).' và '.$last : (string) $last;
    }

    /**
     * Ảnh thật trong public/<photo_dir>: "mat-tien.*" thay ảnh mở đầu, ảnh còn lại vào mục Hình ảnh.
     * Bản trình diễn chưa đủ ảnh thì thêm ô trống ghi rõ chỗ đặt ảnh; website thật thì ẩn cả mục.
     */
    private static function photos(array $site): array
    {
        $dir = trim((string) $site['photo_dir'], '/');
        $files = $dir !== '' && is_dir(public_path($dir))
            ? array_filter(scandir(public_path($dir)), fn (string $f): bool => (bool) preg_match('/\.(jpe?g|png|webp)$/i', $f))
            : [];
        natcasesort($files);

        $site['own_photo'] = false;
        $site['hero_alt'] = 'Kỹ thuật viên kiểm tra khoang máy ô tô';
        $site['gallery'] = [];
        foreach ($files as $file) {
            $path = $dir.'/'.rawurlencode($file);
            if (preg_match('/^mat[-_ ]tien\./i', $file)) {
                $site['hero'] = $path;
                $site['hero_alt'] = 'Mặt tiền '.config('garage.name');
                $site['own_photo'] = true;

                continue;
            }
            $site['gallery'][] = ['src' => $path, 'caption' => self::caption($file)];
        }
        $site['gallery'] = array_slice($site['gallery'], 0, 12);

        if ($site['sample'] && count($site['gallery']) < 3) {
            $slots = ['Khu cầu nâng', 'Thợ đang làm việc', 'Xe trước khi sửa', 'Xe sau khi sửa', 'Máy chẩn đoán', 'Khu khách ngồi chờ'];
            foreach (array_slice($slots, count($site['gallery'])) as $slot) {
                $site['gallery'][] = ['src' => null, 'caption' => $slot];
            }
        }

        return $site;
    }

    /** "02 - thay dầu Vios.jpg" → "Thay dầu Vios"; tên máy ảnh tự đặt (IMG_1234, 2026-12-01…) thì không có chú thích. */
    private static function caption(string $file): string
    {
        $name = str_replace(['_', '-'], ' ', pathinfo($file, PATHINFO_FILENAME));
        $name = trim(preg_replace('/^\d{1,2}[\s.]+/', '', $name));

        return preg_match('/\d{4,}|^(img|dsc|photo|image|zalo|z\d)/i', $name) ? '' : mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }
}
