<footer class="site-footer">
    <div class="wrap">
        <div><span class="wordmark-box">{{ $garage['name'] }}</span><p>© {{ now()->year }} Gara ô tô {{ $garage['name'] }}</p></div>
        <nav aria-label="Cuối trang">
            @foreach ($site['menu'] as $id => $label)
                <a href="{{ url('/') }}#{{ $id }}">{{ $label }}</a>
            @endforeach
        </nav>
        @include('public.partials.contact-info')
    </div>
</footer>
<div class="dock">
    @include('public.partials.contact-links', ['mobile' => true])
    <a class="btn btn-primary btn-sm" href="{{ $book }}">Đặt lịch</a>
</div>
