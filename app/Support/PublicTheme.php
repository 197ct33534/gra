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
     * Thứ tự = thứ tự giới thiệu: hai mẫu khuyên dùng đứng đầu.
     *
     * @return array<string, array{name: string, tagline: string, audience: string, strength: string, badge: ?string, swatches: list<string>, fonts: ?string}>
     */
    public static function all(): array
    {
        return [
            // Hướng Bento Grid lấy từ skill ui-ux-pro-max, font đổi sang cặp có tiếng Việt.
            'bento' => [
                'name' => 'Hiện đại',
                'tagline' => 'Lưới ô kiểu ứng dụng, nền xám sáng, điểm nhấn cam.',
                'audience' => 'Gara muốn tăng lịch hẹn online, khách văn phòng',
                'strength' => 'Nút đặt lịch, giá và cam kết nằm ngay màn hình đầu',
                'badge' => 'Khuyên dùng · nhiều lịch đặt',
                'swatches' => ['#f5f5f7', '#1d1d1f', '#c2410c'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
            ],
            'night' => [
                'name' => 'Xưởng đêm',
                'tagline' => 'Nền tối công nghiệp, số liệu dạng bảng đo, đèn hổ phách.',
                'audience' => 'Gara chuyên máy, độ xe, muốn hình ảnh mạnh',
                'strength' => 'Ấn tượng thị giác mạnh nhất, bảng giá dạng thông số',
                'badge' => 'Khuyên dùng · hình ảnh',
                'swatches' => ['#0e0f10', '#e9e6df', '#f2a516'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap',
            ],
            'velocity' => [
                'name' => 'Tốc độ',
                'tagline' => 'Xanh đêm, ảnh xe toàn chiều rộng và nút đặt lịch xanh điện.',
                'audience' => 'Gara bảo dưỡng, sửa chữa và chăm sóc xe',
                'strength' => 'Xem giá theo dịch vụ và chọn nhanh ngày giờ mang xe đến',
                'badge' => 'Mẫu trong video',
                'swatches' => ['#050e1c', '#145afa', '#83d5ff'],
                'fonts' => null,
            ],
            // Kể chuyện theo cuộn trang: mỗi hồi một cảnh vẽ SVG nhiều lớp, xe chạy theo tay cuộn. Font dùng sẵn trong head.
            'journey' => [
                'name' => 'Hành trình',
                'tagline' => 'Tranh vẽ kể chuyện theo cuộn trang: xe đi từ bình minh, vào xưởng, về nhà lúc hoàng hôn.',
                'audience' => 'Gara muốn có câu chuyện riêng, khác hẳn website gara thường thấy',
                'strength' => 'Dễ nhớ nhất: khách cuộn đến đâu hiểu quy trình đến đó',
                'badge' => null,
                'swatches' => ['#f3ead8', '#2a211d', '#a52a1c'],
                'fonts' => null,
            ],
            'swiss' => [
                'name' => 'Chuẩn hãng',
                'tagline' => 'Trắng đen tương phản, lưới nghiêm, xanh cobalt như đại lý chính hãng.',
                'audience' => 'Gara lớn, đội xe doanh nghiệp, xe sang',
                'strength' => 'Đọc hiểu nhanh nhất, bảng giá rõ từng dòng',
                'badge' => null,
                'swatches' => ['#ffffff', '#0b0b0c', '#1b49c8'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800;900&display=swap',
            ],
            'classic' => [
                'name' => 'Cổ điển ấm',
                'tagline' => 'Nền ngà, chữ to kiểu tạp chí, một điểm nhấn đỏ.',
                'audience' => 'Gara gia đình, khách quen lâu năm',
                'strength' => 'Ấm, đáng tin, kể rõ quy trình minh bạch',
                'badge' => null,
                'swatches' => ['#faf6ef', '#23201e', '#b3121f'],
                'fonts' => null,
            ],
            'family' => [
                'name' => 'Thân thiện',
                'tagline' => 'Màu đất ấm, bo góc mềm, lời lẽ gần gũi như hàng xóm.',
                'audience' => 'Khách gia đình, xe đi phố, khách lần đầu đi gara',
                'strength' => 'Nhẹ nhàng, gần gũi, dễ đọc với người ít đi gara',
                'badge' => null,
                'swatches' => ['#f4efe6', '#2e3b34', '#1e6b4f'],
                'fonts' => 'https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&family=Lora:ital,wght@0,600;1,500&display=swap',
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

    /** @return array{name: string, tagline: string, audience: string, strength: string, badge: ?string, swatches: list<string>, fonts: ?string} */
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

    /** Có hiện thanh chọn mẫu không (bản trình diễn, không trong khung xem trước, không khi đang trình chiếu). */
    public static function canSwitch(): bool
    {
        return (bool) config('garage.preview') && ! request()->boolean('embed') && ! self::presenting();
    }

    /**
     * Chế độ trình chiếu cho buổi giới thiệu: ẩn dải "Bản demo" và nút chọn mẫu (chú thích dữ liệu minh họa
     * chuyển xuống chân trang). Bật bằng ?trinh-chieu=1, tắt bằng ?trinh-chieu=0; giữ trong phiên.
     */
    public static function presenting(): bool
    {
        if (! config('garage.preview')) {
            return false;
        }
        $asked = request()->query('trinh-chieu');
        if (is_string($asked) && in_array($asked, ['0', '1'], true)) {
            if (request()->hasSession()) {
                request()->session()->put('public_presenting', $asked === '1');
            }

            return $asked === '1';
        }

        return request()->hasSession() && (bool) request()->session()->get('public_presenting', false);
    }

    /**
     * Link bấm thử luồng thật cho khách xem trong buổi demo: báo giá chờ duyệt, theo dõi xe đang sửa,
     * vào phần mềm quản lý. Chỉ có trên bản trình diễn; thiếu dữ liệu thì bỏ link đó.
     *
     * @return array{quote: ?string, status: ?string, admin: string}|null
     */
    public static function demoLinks(): ?array
    {
        if (! config('garage.preview')) {
            return null;
        }

        try {
            $quote = \App\Models\WorkOrder::query()
                ->where('status', \App\Enums\WorkOrderStatus::Quoted)
                ->whereNotNull('quote_approval_token')->whereNull('quote_rejected_at')
                ->latest('id')->value('quote_approval_token');
            $status = \App\Models\WorkOrder::query()
                ->where('status', \App\Enums\WorkOrderStatus::InProgress)
                ->whereNotNull('status_token')
                ->latest('id')->value('status_token');
        } catch (\Throwable) {
            $quote = $status = null;
        }

        return [
            'quote' => $quote ? route('public.quote.show', $quote) : null,
            'status' => $status ? route('public.status.show', $status) : null,
            'admin' => url('/admin'),
        ];
    }
}
