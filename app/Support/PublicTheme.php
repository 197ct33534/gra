<?php

namespace App\Support;

/**
 * Mẫu giao diện cho trang công khai (trang chủ + đặt lịch).
 *
 * - Gara dùng thật: chọn một mẫu bằng GARAGE_PUBLIC_THEME trong .env.
 * - Bản trình diễn (GARAGE_PREVIEW=true): xem thử mẫu khác bằng ?theme=<mã>, lựa chọn được giữ trong phiên
 *   để đi sang /dat-lich vẫn cùng mẫu. Thêm &embed=1 (khung xem trước) thì không ghi vào phiên.
 *
 * Mỗi mẫu (trừ 'classic' là mặc định) gồm:
 *   resources/views/public/themes/<mã>/home.blade.php  — trang chủ riêng (dùng chung header/footer)
 *   public/css/themes/<mã>.css                         — nạp sau public-site.css, phủ cả trang đặt lịch
 */
class PublicTheme
{
    public const DEFAULT = 'classic';

    /**
     * @return array<string, array{name: string, tagline: string, audience: string, swatches: list<string>, fonts: ?string}>
     */
    public static function all(): array
    {
        return [
            'classic' => [
                'name' => 'Cổ điển ấm',
                'tagline' => 'Nền ngà, chữ to kiểu tạp chí, một điểm nhấn đỏ.',
                'audience' => 'Gara gia đình, khách quen lâu năm',
                'swatches' => ['#faf6ef', '#23201e', '#b3121f'],
                'fonts' => null,
            ],
            'night' => [
                'name' => 'Xưởng đêm',
                'tagline' => 'Nền tối công nghiệp, số liệu dạng bảng đo, đèn hổ phách.',
                'audience' => 'Gara chuyên máy, độ xe, khách trẻ',
                'swatches' => ['#0e0f10', '#e9e6df', '#f2a516'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap',
            ],
            'family' => [
                'name' => 'Thân thiện',
                'tagline' => 'Màu đất ấm, bo góc mềm, lời lẽ gần gũi như hàng xóm.',
                'audience' => 'Khách gia đình, phụ nữ, xe đi phố',
                'swatches' => ['#f4efe6', '#2e3b34', '#1e6b4f'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&family=Lora:ital,wght@0,600;1,500&display=swap',
            ],
            'swiss' => [
                'name' => 'Chuẩn hãng',
                'tagline' => 'Trắng đen tương phản, lưới nghiêm, xanh cobalt như đại lý chính hãng.',
                'audience' => 'Gara lớn, đội xe doanh nghiệp, xe sang',
                'swatches' => ['#ffffff', '#0b0b0c', '#1b49c8'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800;900&display=swap',
            ],
            // Mẫu thứ 5: hướng Bento Grid lấy từ skill ui-ux-pro-max, font đổi sang cặp có tiếng Việt.
            'bento' => [
                'name' => 'Hiện đại',
                'tagline' => 'Lưới ô Bento kiểu ứng dụng, nền xám sáng, điểm nhấn cam.',
                'audience' => 'Gara đời mới, khách văn phòng đặt lịch trên điện thoại',
                'swatches' => ['#f5f5f7', '#1d1d1f', '#c2410c'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
            ],
        ];
    }

    public static function current(): string
    {
        $themes = self::all();

        if (config('garage.preview')) {
            $asked = request()->query('theme');
            if (is_string($asked) && isset($themes[$asked])) {
                if (! request()->boolean('embed') && request()->hasSession()) {
                    request()->session()->put('public_theme', $asked);
                }

                return $asked;
            }

            $saved = request()->hasSession() ? request()->session()->get('public_theme') : null;
            if (is_string($saved) && isset($themes[$saved])) {
                return $saved;
            }
        }

        $configured = (string) config('garage.public_theme', self::DEFAULT);

        return isset($themes[$configured]) ? $configured : self::DEFAULT;
    }

    /** @return array{name: string, tagline: string, audience: string, swatches: list<string>, fonts: ?string} */
    public static function info(?string $key = null): array
    {
        return self::all()[$key ?? self::current()];
    }

    public static function homeView(?string $key = null): string
    {
        $key ??= self::current();
        $view = "public.themes.{$key}.home";

        return $key !== self::DEFAULT && view()->exists($view) ? $view : 'public.home';
    }

    /** Đường dẫn CSS riêng của mẫu (kèm ?v= theo thời điểm sửa), hoặc null với mẫu mặc định. */
    public static function stylesheet(?string $key = null): ?string
    {
        $key ??= self::current();
        $file = public_path("css/themes/{$key}.css");

        return $key !== self::DEFAULT && is_file($file)
            ? asset("css/themes/{$key}.css").'?v='.filemtime($file)
            : null;
    }

    /** Có hiện thanh chọn mẫu / trang giới thiệu mẫu không (chỉ trên bản trình diễn, không trong khung xem trước). */
    public static function canSwitch(): bool
    {
        return (bool) config('garage.preview') && ! request()->boolean('embed');
    }
}
