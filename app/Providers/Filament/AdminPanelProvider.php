<?php

namespace App\Providers\Filament;

use Filament\Auth\Pages\Login;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\GarageDashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => config('garage.onboarding_tour_enabled') ? view('filament.onboarding-tour.help-button') : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => config('garage.onboarding_tour_enabled') ? view('filament.onboarding-tour.tour') : '')
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(\Filament\Support\Enums\Width::Full)
            ->brandName(fn (): string => (string) config('garage.product_name'))
            ->brandLogo(fn (): View => view('filament.brand-name'))
            ->colors([
                // Đỏ Trung Nghĩa + nền xám ấm (Stone) cho hợp tông ngà của trang công khai.
                // Bảng màu đặt tay: sắc 600 đúng đỏ thương hiệu #b3121f để nút chính có chữ trắng.
                'primary' => array_map(Color::convertToOklch(...), [
                    50 => '#fdf3f3', 100 => '#fbe5e6', 200 => '#f6c9cc', 300 => '#ee9ea3', 400 => '#e2636c',
                    500 => '#cf2f3b', 600 => '#b3121f', 700 => '#8c0d18', 800 => '#740f18', 900 => '#5f1118', 950 => '#350509',
                ]),
                'gray' => Color::Stone,
                'purple' => Color::Violet,
            ])
            ->font('Be Vietnam Pro')
            ->favicon(asset('favicon.svg'))
            // Trang đăng nhập: cột thương hiệu bên trái.
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.auth.brand-aside'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): View => view('filament.brand-styles'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                GarageDashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->databaseNotifications()
            // Bảng danh sách gọn trên điện thoại (App\Filament\Support\PhoneTable).
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): View => view('filament.phone-table-styles'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
