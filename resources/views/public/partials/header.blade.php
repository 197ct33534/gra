@if (($site['sample'] || config('garage.preview')) && ! \App\Support\PublicTheme::presenting())
    <div class="sample-notice">
        <div class="sample-notice-in">
            @if (! empty($site['demo_garage']))
                <span class="sample-notice-text">Bản xem thử <span class="sample-notice-full">cho {{ $garage['name'] }} · Dịch vụ và hình ảnh còn là minh họa.</span></span>
            @else
                <span class="sample-notice-text">Bản demo · <span class="sample-notice-full">Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</span><span class="sample-notice-short">dữ liệu minh họa</span></span>
            @endif
            @include('public.partials.theme-switcher')
        </div>
    </div>
@endif
@include('public.partials.info-bar')
<header class="site-header">
    <div class="wrap">
        <a class="wordmark" href="{{ url('/') }}" aria-label="{{ $garage['name'] }} – trang chủ">
            @include('public.partials.wordmark')
            @unless (\App\Support\Showroom::namesItself($garage['name']))
                <span class="wordmark-sub">Gara ô tô</span>
            @endunless
        </a>
        <nav class="site-nav" id="navigation" aria-label="Menu chính">
            @foreach ($site['menu'] as $id => $label)
                <a class="nav-link" href="{{ url('/') }}#{{ $id }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="tools">
            @if ($site['phone'])
                <a class="phone" href="tel:{{ preg_replace('/[^+0-9]/', '', $site['phone']) }}">{{ $site['phone'] }}</a>
            @endif
            <a class="btn btn-primary btn-sm" href="{{ $book }}">Đặt lịch</a>
            <button type="button" id="toggle" aria-expanded="false" aria-controls="navigation" aria-label="Mở menu">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</header>
<script>
    const toggle = document.querySelector('#toggle');
    const nav = document.querySelector('#navigation');
    function showMenu(open) {
        nav.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Đóng menu' : 'Mở menu');
    }
    toggle.onclick = () => showMenu(!nav.classList.contains('open'));
    nav.onclick = () => showMenu(false);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && nav.classList.contains('open')) {
            showMenu(false);
            toggle.focus();
        }
    });
    window.addEventListener('scroll', () => document.querySelector('.site-header').classList.toggle('scrolled', scrollY > 12), {passive:true});
</script>
