{{-- Nút chọn theme khu quản trị (render hook USER_MENU_BEFORE). Lựa chọn lưu trong trình duyệt. --}}
@php
    use App\Support\AdminTheme;
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament::dropdown placement="bottom-end" width="xs" teleport>
    <x-slot name="trigger">
        <x-filament::icon-button :icon="Heroicon::OutlinedSwatch" color="gray" size="lg" label="Chọn màu giao diện" tooltip="Màu giao diện" data-theme-picker />
    </x-slot>

    <div
        class="tp-list"
        role="radiogroup"
        aria-label="Màu giao diện"
        x-data="{
            theme: window.garageAdminTheme,
            pick(theme) {
                this.theme = window.garageAdminTheme = theme
                document.documentElement.dataset.adminTheme = theme
                try { localStorage.setItem('garage-admin-theme', theme) } catch (e) {}
                document.querySelectorAll('.fi-wi-chart canvas').forEach((canvas) => window.Alpine.$data(canvas).updateChartTheme?.())
            },
        }"
    >
        @foreach (AdminTheme::all() as $key => $theme)
            <button type="button" role="radio" class="tp-item" data-theme="{{ $key }}" x-bind:aria-checked="theme === '{{ $key }}'" x-on:click="pick('{{ $key }}')">
                <span class="tp-swatch" aria-hidden="true" style="background: {{ $theme['canvas'] }}">
                    <i style="background: {{ $theme['sidebar'] === 'dark' ? '#16233b' : $theme['panel'] }}"></i>
                    <b style="background: {{ $theme['primary'][6] }}"></b>
                </span>
                <span><strong>{{ $theme['label'] }}</strong><small>{{ $theme['description'] }}</small></span>
                <x-filament::icon :icon="Heroicon::Check" class="tp-check" />
            </button>
        @endforeach
        <p>Bản sáng hoặc tối: chọn trong menu tài khoản.</p>
    </div>
</x-filament::dropdown>

<style>
    .tp-list { padding: 6px; display: grid; gap: 2px; }
    .tp-item { display: grid; grid-template-columns: 44px 1fr 20px; align-items: center; gap: 12px; width: 100%; min-height: 48px; padding: 6px 8px; border-radius: 8px; text-align: left; color: var(--gv-ink); cursor: pointer; }
    .tp-item:hover { background: var(--gv-sunken); }
    .tp-item[aria-checked="true"] { background: var(--gv-pick-soft); }
    .tp-item strong { display: block; font-size: 14px; font-weight: 600; line-height: 1.35; }
    .tp-item small { display: block; font-size: 12px; line-height: 1.4; color: var(--gv-muted); }
    .tp-swatch { position: relative; height: 30px; border-radius: 6px; overflow: hidden; border: 1px solid var(--gv-line-strong); }
    .tp-swatch i { position: absolute; inset: 0 auto 0 0; width: 13px; }
    .tp-swatch b { position: absolute; right: 5px; bottom: 5px; width: 16px; height: 7px; border-radius: 3px; }
    .tp-check { width: 20px; height: 20px; color: var(--gv-accent); visibility: hidden; }
    .tp-item[aria-checked="true"] .tp-check { visibility: visible; }
    .tp-list p { margin: 4px 8px 4px; font-size: 12px; color: var(--gv-muted); }
</style>
