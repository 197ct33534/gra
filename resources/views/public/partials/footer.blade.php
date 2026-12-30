<footer class="site-footer">
    <div class="wrap footer-grid">
        <div class="footer-brand">
            @include('public.partials.wordmark')
            <p>{{ $garageTitle }} · {{ Str::ucfirst($site['service_text']) }}.</p>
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
    @if ($site['sample'])
        <p class="wrap sample-footnote">{{ empty($site['demo_garage']) ? 'Thông tin gara, giá và nhận xét trên trang là dữ liệu minh họa của bản giới thiệu.' : 'Bản xem thử làm cho '.$garage['name'].'. Tên, địa chỉ, số điện thoại lấy từ Google Maps; dịch vụ và hình ảnh là minh họa. Đây chưa phải website chính thức của gara.' }}</p>
    @endif
</footer>
{{-- Đang ở trang đặt lịch thì bỏ nút "Đặt lịch" nổi: khách điền xong hay bấm nhầm nút này, tưởng đã gửi. --}}
@php($booking = request()->routeIs('public.booking.*'))
@if (! $booking || $site['phone'] || $site['zalo'])
    <div class="dock">
        @include('public.partials.contact-links', ['mobile' => true])
        @unless ($booking)
            <a class="btn btn-primary btn-sm" href="{{ $book }}">Đặt lịch</a>
        @endunless
    </div>
@endif
@if ($site['sample'])
    {{-- Bản demo: số điện thoại, Zalo, bản đồ là dữ liệu mẫu, nên báo cho người bấm thử thay vì mở ngõ cụt. --}}
    <div class="demo-toast" id="demo-toast" role="status" aria-live="polite" hidden></div>
    <style>
        .sample-footnote { margin-top: 2rem; padding-top: 1rem; border-top: 1px solid var(--line); font-size: .82rem; color: var(--muted); }
        .demo-toast { position: fixed; left: 50%; bottom: calc(6rem + env(safe-area-inset-bottom)); z-index: 70; width: min(26rem, calc(100vw - 2rem)); transform: translateX(-50%); padding: .85rem 1rem; border-radius: 14px; background: #161412; color: #f4efe8; font: 500 .92rem/1.5 "Be Vietnam Pro", system-ui, sans-serif; box-shadow: 0 18px 40px -16px rgb(0 0 0 / .6); }
        .demo-toast b { color: #f0a33a; }
    </style>
    <script>
        (function () {
            const toast = document.getElementById('demo-toast');
            let timer;
            const say = (html) => { toast.innerHTML = html; toast.hidden = false; clearTimeout(timer); timer = setTimeout(() => { toast.hidden = true; }, 4200); };
            document.addEventListener('click', (e) => {
                const a = e.target.closest('a[href]');
                if (!a) return;
                const href = a.getAttribute('href');
                let msg = null;
                if (/zalo\.me/.test(href)) msg = '<b>Bản demo:</b> khi gara điền Zalo thật, nút này mở khung chat Zalo của gara.';
                if (msg) { e.preventDefault(); say(msg); }
            });
        })();
    </script>
@endif
