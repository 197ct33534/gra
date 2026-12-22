<?php

namespace App\Support;

/**
 * Các bộ màu của khu quản trị. Người dùng chọn ở nút bảng màu trên thanh trên cùng; lựa chọn lưu trong
 * trình duyệt (giống nút sáng/tối có sẵn của Filament) nên mỗi máy có thể dùng một bộ khác nhau.
 *
 * Mỗi bộ chỉ khai báo bảng màu nhấn (primary), bảng xám (gray) và nền; phần còn lại suy ra ở css().
 * Sắc primary 600 và 700 phải đủ đậm để đọc được chữ trắng (WCAG AA 4.5:1), có AdminThemeTest kiểm tra.
 */
final class AdminTheme
{
    public const DEFAULT = 'blue';

    /** Trang đăng nhập có cột thương hiệu màu đỏ nên luôn dùng bộ này. */
    public const LOGIN = 'red';

    private const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    private const SLATE = ['#f8fafc', '#f1f5f9', '#e2e8f0', '#cbd5e1', '#94a3b8', '#64748b', '#475569', '#334155', '#1e293b', '#141c2b', '#0c121d'];

    private const NEUTRAL = ['#fafafa', '#f4f4f5', '#e4e4e7', '#d0d0d6', '#a1a1aa', '#6b6b74', '#52525b', '#3f3f46', '#2a2a2e', '#1c1c1f', '#131315'];

    private const BLUE = ['#eff6ff', '#dbeafe', '#bfdbfe', '#93c5fd', '#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#1e40af', '#1e3a8a', '#172554'];

    /**
     * @return array<string, array{label: string, description: string, primary: list<string>, gray: list<string>, canvas: string, panel: string, sidebar: string}>
     */
    public static function all(): array
    {
        return [
            'blue' => [
                'label' => 'Xanh dương',
                'description' => 'Nền sáng, menu trắng',
                'primary' => self::BLUE,
                'gray' => self::SLATE,
                'canvas' => '#f5f7fa',
                'panel' => '#ffffff',
                'sidebar' => 'light',
            ],
            'navy' => [
                'label' => 'Menu xanh đậm',
                'description' => 'Menu tối, nội dung sáng',
                'primary' => self::BLUE,
                'gray' => self::SLATE,
                'canvas' => '#f5f7fa',
                'panel' => '#ffffff',
                'sidebar' => 'dark',
            ],
            'teal' => [
                'label' => 'Xanh ngọc',
                'description' => 'Nền sáng, dịu mắt',
                'primary' => ['#effaf8', '#d5f2ed', '#aee4dc', '#7acfc4', '#43b3a6', '#1f9488', '#0d766c', '#0e5f58', '#104c47', '#113f3b', '#052523'],
                'gray' => self::NEUTRAL,
                'canvas' => '#f5f7f6',
                'panel' => '#ffffff',
                'sidebar' => 'light',
            ],
            'red' => [
                'label' => 'Đỏ Trung Nghĩa',
                'description' => 'Màu thương hiệu, nền trắng',
                'primary' => ['#fdf3f3', '#fbe5e6', '#f6c9cc', '#ee9ea3', '#e2636c', '#cf2f3b', '#b3121f', '#8c0d18', '#740f18', '#5f1118', '#350509'],
                'gray' => self::NEUTRAL,
                'canvas' => '#f6f6f7',
                'panel' => '#ffffff',
                'sidebar' => 'light',
            ],
            'soft' => [
                'label' => 'Xám dịu',
                'description' => 'Bớt chói khi nhìn cả ngày',
                'primary' => ['#f1f4f8', '#e0e7ef', '#c5d2e0', '#9db3c9', '#7391b0', '#557698', '#425f7f', '#364d67', '#304257', '#2b394a', '#1c2531'],
                'gray' => self::NEUTRAL,
                'canvas' => '#e6e8ea',
                'panel' => '#fafbfb',
                'sidebar' => 'light',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function palette(string $theme, string $color): array
    {
        return array_combine(self::SHADES, self::all()[$theme][$color]);
    }

    /** CSS đổi biến màu theo thuộc tính data-admin-theme của thẻ html. */
    public static function css(): string
    {
        $css = '';

        foreach (self::all() as $key => $theme) {
            // Bộ mặc định áp cả khi trình duyệt tắt JavaScript.
            $root = $key === self::DEFAULT ? ":root, html[data-admin-theme=\"{$key}\"]" : "html[data-admin-theme=\"{$key}\"]";
            $variables = ["--gv-canvas:{$theme['canvas']}", "--gv-panel:{$theme['panel']}"];

            foreach (['primary', 'gray'] as $color) {
                foreach (self::palette($key, $color) as $shade => $hex) {
                    $variables[] = "--{$color}-{$shade}:{$hex}";
                }
            }

            $css .= "{$root}{".implode(';', $variables)."}\n";
        }

        return $css;
    }
}
