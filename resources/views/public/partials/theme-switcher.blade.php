{{-- Thanh chọn mẫu giao diện: chỉ hiện trên bản trình diễn (PublicTheme::canSwitch). Kiểu viết riêng, không phụ thuộc mẫu. --}}
@if (\App\Support\PublicTheme::canSwitch())
    @php($tsCurrent = \App\Support\PublicTheme::current())
    <details class="ts" id="theme-switcher">
        <summary>
            <span class="ts-dots" aria-hidden="true">@foreach (\App\Support\PublicTheme::info($tsCurrent)['swatches'] as $c)<i style="background: {{ $c }}"></i>@endforeach</span>
            <span><small>Mẫu giao diện</small>{{ \App\Support\PublicTheme::info($tsCurrent)['name'] }}</span>
        </summary>
        <div class="ts-pop">
            <p class="ts-title">Xem trang này với mẫu khác</p>
            @foreach (\App\Support\PublicTheme::all() as $key => $theme)
                <a href="{{ request()->url() }}?theme={{ $key }}" @class(['ts-item', 'is-on' => $key === $tsCurrent]) @if ($key === $tsCurrent) aria-current="true" @endif>
                    <span class="ts-dots" aria-hidden="true">@foreach ($theme['swatches'] as $c)<i style="background: {{ $c }}"></i>@endforeach</span>
                    <span><b>{{ $theme['name'] }}</b><small>{{ $theme['audience'] }}</small></span>
                </a>
            @endforeach
            <a class="ts-all" href="{{ route('public.themes') }}">So sánh tất cả mẫu →</a>
        </div>
    </details>
    <style>
        .ts { position: fixed; left: 1rem; bottom: 1rem; z-index: 60; font: 500 14px/1.35 "Be Vietnam Pro", system-ui, sans-serif; color: #f4efe8; }
        .ts summary { list-style: none; display: flex; align-items: center; gap: .65rem; min-height: 44px; padding: .45rem .9rem .45rem .55rem; border-radius: 999px; background: #161412; border: 1px solid #3a3430; box-shadow: 0 14px 30px -12px rgb(0 0 0 / .55); cursor: pointer; }
        .ts summary::-webkit-details-marker { display: none; }
        .ts summary:hover { border-color: #6b625c; }
        .ts summary small, .ts-item small { display: block; font-size: 11px; color: #b9aea3; letter-spacing: .04em; }
        .ts summary > span:last-child { font-weight: 700; }
        .ts summary:focus-visible, .ts a:focus-visible { outline: 3px solid #f0a33a; outline-offset: 2px; }
        .ts-dots { display: inline-flex; }
        .ts-dots i { width: 16px; height: 16px; border-radius: 50%; border: 2px solid #161412; margin-left: -6px; }
        .ts-dots i:first-child { margin-left: 0; }
        .ts-pop { position: absolute; left: 0; bottom: calc(100% + .5rem); width: min(19rem, calc(100vw - 2rem)); padding: .6rem; border-radius: 16px; background: #161412; border: 1px solid #3a3430; box-shadow: 0 24px 50px -16px rgb(0 0 0 / .6); display: grid; gap: .2rem; }
        .ts-title { margin: .2rem .4rem .35rem; font-size: 11px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #b9aea3; }
        .ts-item, .ts-all { display: flex; align-items: center; gap: .7rem; min-height: 44px; padding: .45rem .55rem; border-radius: 10px; color: inherit; text-decoration: none; }
        .ts-item:hover { background: #24201d; }
        .ts-item.is-on { background: #2b2623; box-shadow: inset 3px 0 0 #f0a33a; }
        .ts-all { justify-content: center; margin-top: .25rem; border-top: 1px solid #3a3430; border-radius: 0 0 10px 10px; font-weight: 700; color: #f0a33a; }
        @media (max-width: 640px) { .ts { left: .75rem; bottom: calc(5rem + env(safe-area-inset-bottom)); } .ts summary { padding: .45rem .7rem; } .ts summary > span:last-child { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; } }
        @media print { .ts { display: none; } }
    </style>
@endif
