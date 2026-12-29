{{--
    Màu khu quản trị. Các bộ màu (theme) khai báo ở App\Support\AdminTheme, đổi bằng nút bảng màu
    (filament.theme-picker). Trang và widget tự viết dùng biến --gv-* dưới đây: biến tự đổi theo theme và
    theo chế độ tối, không cần viết thêm quy tắc .dark.
--}}
@php($isLogin = request()->routeIs('filament.admin.auth.login'))
<script>
    // Đặt theme trước khi trang vẽ ra để không nháy màu.
    (function () {
        var themes = @js(array_keys(\App\Support\AdminTheme::all()));
        var theme = @js(\App\Support\AdminTheme::DEFAULT);
        try { theme = localStorage.getItem('garage-admin-theme') || theme; } catch (e) {}
        if (themes.indexOf(theme) < 0) theme = @js(\App\Support\AdminTheme::DEFAULT);
        window.garageAdminTheme = theme;
        document.documentElement.dataset.adminTheme = @js($isLogin) ? @js(\App\Support\AdminTheme::LOGIN) : theme;
    })();
</script>
<style>
    {!! \App\Support\AdminTheme::css() !!}
    :root {
        --gv-sunken: var(--gray-100); --gv-ink: var(--gray-900); --gv-ink-2: var(--gray-700); --gv-muted: var(--gray-600);
        --gv-line: var(--gray-200); --gv-line-strong: var(--gray-300);
        --gv-accent: var(--primary-700); --gv-on-accent: #fff;
        --gv-pick: var(--primary-600); --gv-on-pick: #fff; --gv-pick-soft: var(--primary-50);
        --gv-danger: #b91c1c; --gv-warn: #a34a08; --gv-ok: #15803d;
    }
    html.dark {
        --gv-canvas: var(--gray-950); --gv-panel: var(--gray-900);
        --gv-sunken: color-mix(in srgb, var(--gray-900) 55%, var(--gray-950)); --gv-ink: var(--gray-100); --gv-ink-2: var(--gray-200); --gv-muted: var(--gray-400);
        --gv-line: var(--gray-800); --gv-line-strong: var(--gray-600);
        --gv-accent: var(--primary-400); --gv-on-accent: var(--gray-950); --gv-pick-soft: color-mix(in srgb, var(--primary-600) 28%, var(--gray-900));
        --gv-danger: #f87171; --gv-warn: #fbbf24; --gv-ok: #4ade80;
    }

    /* ---------- Chung ---------- */
    .fi-body { -webkit-font-smoothing: antialiased; background: var(--gv-canvas); color: var(--gv-ink); }
    .fi-header-heading { letter-spacing: -.03em; }
    .fi-header-subheading { font-variant-numeric: tabular-nums; }
    .fi-btn.fi-color-primary:not(.fi-outlined, [aria-pressed="false"]):hover { background-color: var(--primary-700); color: #fff; }
    :root:not(.dark) :is(.fi-section:not(.fi-section-not-contained):not(.fi-aside), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-modal-window, .fi-dropdown-panel, .fi-input-wrp:not(.fi-disabled), .fi-topbar, .fi-sidebar-header) { background-color: var(--gv-panel); }
    :root:not(.dark) .fi-input-wrp:not(.fi-disabled):not(.fi-invalid):not(:focus-within) { box-shadow: 0 0 0 1px var(--gv-line-strong); }
    /* Chữ gợi ý, dấu gạch "không có", đơn vị: đủ tương phản */
    .fi-body :is(.fi-ta-placeholder, .fi-select-input-placeholder, .fi-input-wrp-label) { color: var(--gv-muted); }
    .fi-body :is(input, textarea)::placeholder { color: var(--gv-muted); opacity: 1; }
    :root:not(.dark) .fi-breadcrumbs-item-label { color: var(--gv-muted); }
    .dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label, .dark .fi-pagination-item.fi-active .fi-pagination-item-label { color: var(--primary-300); }
    :root:not(.dark) .fi-fo-field-label-required-mark { color: var(--gv-danger); }

    /* Biểu đồ cột: tô đặc theo màu nhấn của theme */
    .fi-wi-chart .fi-color .fi-wi-chart-bg-color, .fi-wi-chart .fi-color .fi-wi-chart-border-color { color: var(--primary-600) !important; }

    /* ---------- Cột menu ---------- */
    .fi-sidebar { background: var(--gv-panel); border-right: 1px solid var(--gv-line); }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--gv-pick-soft); box-shadow: inset 3px 0 0 var(--gv-pick); }
@foreach (\App\Support\AdminTheme::all() as $key => $theme)
@if ($theme['sidebar'] === 'dark')
    /* Menu tối: đảo bảng xám ngay trong cột menu, nội dung bên phải không đổi */
    html[data-admin-theme="{{ $key }}"]:not(.dark) .fi-sidebar { background: #16233b; border-color: #16233b; --gv-pick-soft: #274066; --gv-pick: #60a5fa; --primary-600: #93c5fd; --primary-700: #dbeafe; --gray-50: #22324f; --gray-100: #22324f; --gray-200: #2f415f; --gray-400: #9fb0ca; --gray-500: #a9b8cf; --gray-600: #c2cee0; --gray-700: #dde5f0; --gray-950: #ffffff; }
    html[data-admin-theme="{{ $key }}"]:not(.dark) .fi-sidebar .fi-sidebar-header { background: #16233b; }
@endif
@endforeach

    /* ---------- Trang đăng nhập ---------- */
    .vt-auth-aside { --brand: #1965dc; --night: #081933; --line: #284577; --muted: #bdcfee; position: relative; overflow: hidden; display: flex; flex-direction: column; gap: 2.25rem; padding: clamp(1.5rem, 4vw, 3.5rem); background: radial-gradient(ellipse at 96% 42%, #134689, transparent 62%),var(--night); color: #eff6ff; }
    .vt-auth-aside::before { content: ""; position: absolute; right: -9rem; top: -9rem; width: 28rem; height: 28rem; border-radius: 50%; border: 1px solid var(--line); box-shadow: 0 0 0 4.5rem rgb(255 255 255 / .015), 0 0 0 9rem rgb(255 255 255 / .012); pointer-events: none; }
    .vt-auth-aside::after { content: ""; position: absolute; left: 0; bottom: 0; width: 100%; height: 6px; background: linear-gradient(90deg, var(--brand) 0 32%, transparent 32%); }
    .vt-auth-top { display: flex; align-items: center; gap: .9rem; }
    .vt-auth-mark { background: var(--brand); color: #fff; font-weight: 800; font-style: italic; letter-spacing: -.045em; font-size: 1.35rem; line-height: 1.15; padding: .42rem .8rem .46rem; border-radius: 4px; box-shadow: inset 0 -3px 0 rgb(0 0 0 / .2); }
    .vt-auth-kicker { font-size: .72rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); padding-left: .9rem; border-left: 1px solid var(--line); }
    .vt-auth-copy { position: relative; margin-top: auto; }
    .vt-auth-copy h2 { margin: 0; font-size: clamp(2.2rem, 3.6vw, 3.6rem); line-height: 1.06; letter-spacing: -.04em; font-weight: 800; color: #fff; max-width: 12ch; }
    .vt-auth-copy em { font-family: "Lora", Georgia, serif; font-style: italic; font-weight: 500; letter-spacing: -.02em; color: #8edaff; }
    .vt-auth-copy p { margin: 1.25rem 0 0; max-width: 46ch; color: var(--muted); font-size: 1.02rem; line-height: 1.65; }
    .vt-auth-copy ul { list-style: none; margin: 1.5rem 0 0; padding: 0; display: grid; gap: .6rem; }
    .vt-auth-copy li { display: flex; gap: .7rem; align-items: center; font-size: .95rem; color: #eff6ff; }
    .vt-auth-copy li::before { content: ""; flex: none; width: 1.1rem; height: 2px; background: var(--brand); }
    .vt-board { position: relative; border: 1px solid var(--line); border-radius: 18px; background: #102953; padding: 1rem; box-shadow: 0 40px 60px -40px #000; }
    .vt-board-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: .85rem; font-size: .82rem; font-weight: 700; color: #fff; }
    .vt-board-head span { display: inline-flex; align-items: center; gap: .5rem; }
    .vt-board-head i { width: .5rem; height: .5rem; border-radius: 50%; background: #3fb36b; animation: vt-pulse 1.8s infinite; }
    .vt-board-head small { font-size: .62rem; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); border: 1px solid var(--line); border-radius: 999px; padding: .12rem .55rem; }
    .vt-board-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
    .vt-col { display: grid; align-content: start; gap: .45rem; background: #091e40; border-radius: 12px; padding: .6rem; }
    .vt-col p { margin: 0 0 .15rem; display: flex; justify-content: space-between; font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
    .vt-col b { color: #fff; }
    .vt-card { display: grid; gap: .1rem; background: #193966; border: 1px solid #275389; border-radius: 9px; padding: .5rem .55rem; }
    .vt-card span { font: 700 .78rem/1.2 ui-monospace, "Cascadia Mono", Consolas, monospace; color: #fff; letter-spacing: .04em; }
    .vt-card small { font-size: .7rem; color: var(--muted); }
    .vt-card.is-hot { border-color: var(--brand); box-shadow: inset 3px 0 0 var(--brand); }
    @keyframes vt-pulse { 0% { box-shadow: 0 0 0 0 rgb(63 179 107 / .5); } 70% { box-shadow: 0 0 0 7px rgb(63 179 107 / 0); } 100% { box-shadow: 0 0 0 0 rgb(63 179 107 / 0); } }

    .fi-simple-layout:has(.vt-auth-aside) .fi-simple-main { box-shadow: 0 40px 80px -50px rgb(35 25 15 / .45); }
    .fi-simple-layout:has(.vt-auth-aside) .fi-simple-header-heading { letter-spacing: -.03em; }
    :root:not(.dark) .fi-simple-layout:has(.vt-auth-aside) { background: #eff4fb; }

    @media (min-width: 1024px) {
        .fi-simple-layout:has(.vt-auth-aside) { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); align-items: stretch; min-height: 100dvh; }
        .fi-simple-layout:has(.vt-auth-aside) > .vt-auth-aside { grid-column: 1; grid-row: 1 / span 4; min-height: 100dvh; }
        .fi-simple-layout:has(.vt-auth-aside) > .fi-simple-main-ctn { grid-column: 2; grid-row: 1 / span 4; display: flex; align-items: center; justify-content: center; padding: 2rem; }
    }
    @media (max-width: 1023px) {
        .vt-auth-aside { gap: 1.25rem; padding: 1.5rem 1.25rem 1.75rem; }
        .vt-auth-aside::before { display: none; }
        .vt-auth-copy h2 { font-size: clamp(1.8rem, 8vw, 2.4rem); }
        .vt-auth-copy p { font-size: .95rem; }
        .vt-auth-copy ul, .vt-board { display: none; }
        .fi-simple-layout:has(.vt-auth-aside) { justify-content: flex-start; }
        .fi-simple-layout:has(.vt-auth-aside) > .vt-auth-aside { align-self: stretch; width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) { .vt-board-head i { animation: none; } }
</style>
<link rel="stylesheet" href="{{ asset('css/garage-admin.css') }}?v={{ filemtime(public_path('css/garage-admin.css')) }}">
