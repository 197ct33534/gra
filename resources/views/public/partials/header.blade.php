@if ($site['sample'])
    <div class="sample-notice">Bản demo · Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</div>
@endif
<header class="site-header">
    <div class="wrap">
        <a class="wordmark" href="{{ url('/') }}"><span class="wordmark-box">{{ $garage['name'] }}</span></a>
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
            <button type="button" id="toggle" aria-expanded="false" aria-controls="navigation" aria-label="Menu">☰</button>
        </div>
    </div>
</header>
<script>
    const toggle = document.querySelector('#toggle');
    const nav = document.querySelector('#navigation');
    function showMenu(open) {
        nav.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
    }
    toggle.onclick = () => showMenu(!nav.classList.contains('open'));
    nav.onclick = () => showMenu(false);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && nav.classList.contains('open')) {
            showMenu(false);
            toggle.focus();
        }
    });
    window.addEventListener('scroll', () => document.querySelector('header').classList.toggle('scrolled', scrollY > 12), {passive:true});
</script>
