<?php

namespace App\Support;

/**
 * Bản xem thử mang tên từng gara sắp chào, nhập từ file Excel bằng `php artisan garage:demo-import`.
 *
 * Chỉ chạy trên bản trình diễn (GARAGE_PREVIEW=true). Mở bằng ?gara=<mã>, giữ trong phiên; ?gara=0 để về bản mẫu.
 * Chỉ dùng thông tin có thật trong file: không gắn giá, số liệu hay nhận xét mẫu vào tên một gara đang hoạt động.
 */
class DemoGarage
{
    public static function file(): string
    {
        return config('garage.demo_file') ?: storage_path('app/demo-gara.json');
    }

    /** @return array<string, array{name: string, full_name: string, province: string, address: string, phone: string, hours: string, maps: string, website: string, services: list<string>}> */
    public static function all(): array
    {
        return is_file(self::file()) ? (json_decode((string) file_get_contents(self::file()), true) ?: []) : [];
    }

    public static function save(array $garages): void
    {
        file_put_contents(self::file(), json_encode($garages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
    }

    public static function photoDir(string $slug): string
    {
        return 'anh-demo-gara/'.$slug; // khác tên với trang /demo-gara, trùng thì máy chủ mở thư mục thay vì mở trang
    }

    /** Đổi thông tin gara cho riêng lượt xem này. */
    public static function apply(string $slug, array $garage): void
    {
        $services = [];
        foreach ($garage['services'] as $key) {
            $services[$key] = config("service_catalog.{$key}.name");
        }
        $showroom = array_replace(config('showroom'), [
            'sample' => true,
            'demo_garage' => $slug,
            'phone' => $garage['phone'],
            'address' => $garage['address'],
            'hours' => $garage['hours'],
            'maps' => $garage['maps'],
            // Chưa biết gara dùng Zalo số nào: bản demo chặn nút này và báo cho người bấm.
            'zalo' => $garage['phone'],
            'facebook' => str_contains($garage['website'], 'facebook.com') ? $garage['website'] : null,
            'photo_dir' => self::photoDir($slug),
            'stats' => [],
            'reviews' => [],
            'services' => [],
        ]);

        config([
            'garage.name' => $garage['name'],
            'garage.public_services' => $services,
            'showroom' => $showroom,
        ]);
    }
}
