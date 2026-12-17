<footer class="site-footer">
    <div class="wrap footer-grid">
        <div class="footer-brand">
            <span class="wordmark-box">{{ $garage['name'] }}</span>
            <p>{{ $garageTitle }} · Bảo dưỡng, sửa chữa và đồng sơn ô tô.</p>
            <p class="footer-copy">© {{ now()->year }} {{ $garageTitle }}</p>
        </div>
        <nav aria-label="Cuối trang">
            <small>Khám phá</small>
            @foreach ($site['menu'] as $id => $label)
                <a href="{{ url('/') }}#{{ $id }}">{{ $label }}</a>
            @endforeach
            <a href="{{ $book }}">Đặt lịch</a>
        </nav>
        @include('public.partials.contact-info')
    </div>
</footer>
<div class="dock">
    @include('public.partials.contact-links', ['mobile' => true])
    <a class="btn btn-primary btn-sm" href="{{ $book }}">Đặt lịch</a>
</div>
