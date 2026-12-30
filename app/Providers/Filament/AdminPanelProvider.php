<?php

namespace App\Providers\Filament;

use App\Filament\GarageDashboard;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\AdminTheme;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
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
            ->login(Login::class)
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.theme-picker'))
            // Nút dấu hỏi luôn có vì là lối duy nhất vào Cẩm nang; mục Robot chỉ hiện khi bật tour.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.onboarding-tour.help-button'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => config('garage.onboarding_tour_enabled') ? view('filament.onboarding-tour.tour') : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.session-expired'))
            ->hiddenErrorNotification(419)
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->brandName(fn (): string => (string) config('garage.product_name'))
            ->brandLogo(fn (): View => view('filament.brand-name'))
            ->colors([
                // Bộ màu mặc định; các bộ khác đổi biến CSS ở filament.brand-styles (App\Support\AdminTheme).
                'primary' => array_map(Color::convertToOklch(...), AdminTheme::palette(AdminTheme::DEFAULT, 'primary')),
                'gray' => array_map(Color::convertToOklch(...), AdminTheme::palette(AdminTheme::DEFAULT, 'gray')),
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
                EnsureUserIsActive::class,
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
