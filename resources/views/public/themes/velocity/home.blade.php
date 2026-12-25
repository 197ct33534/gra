@php
    $garageTitle = \App\Support\Showroom::title($garage['name']);
    $site = \App\Support\Showroom::data();
    $book = route('public.booking.create');
    $site['menu'] = ['dich-vu' => 'Dịch vụ', 'bang-gia' => $site['has_prices'] ? 'Bảng giá' : 'Chi tiết dịch vụ', 'vi-sao' => 'Quy trình'] + $site['menu'];
    $photos = [
        'maintenance' => 'workshop.webp',
        'repair' => 'mechanic.webp',
        'bodywork' => 'images/velocity/detailing.webp',
        'detailing' => 'images/velocity/detailing.webp',
    ];
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }} cung cấp dịch vụ {{ $site['service_text'] }}. Chọn dịch vụ, gửi lịch hẹn và nhận cuộc gọi xác nhận từ gara.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="velocity">
@include('public.partials.header')
<main>
    <div class="v-night">
        <section class="wrap v-hero" aria-labelledby="v-title">
            <div class="v-copy">
                <p>Gara ô tô</p>
                <h1 id="v-title">Chăm xe theo <span>lịch của bạn.</span></h1>
                <p>Bảo dưỡng và sửa chữa ô tô</p>
            </div>
            <img class="v-car" src="{{ asset($site['own_photo'] ? $site['hero'] : 'images/velocity/garage.webp') }}"
                 fetchpriority="high" alt="{{ $site['own_photo'] ? $site['hero_alt'] : 'Ô tô màu than chì dưới ánh đèn xanh trong xưởng' }}">
            <a class="btn btn-primary v-cta" href="{{ $book }}">Đặt lịch ngay
                <svg class="arrow" aria-hidden="true" viewBox="0 0 28 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12h24L16 2m10 10L16 22"/></svg>
            </a>
        </section>
        <section class="wrap v-feature" id="dich-vu">
            <div class="v-heading">
                <h2>Dịch vụ nổi bật</h2>
                <a href="#bang-gia">{{ $site['has_prices'] ? 'Bảng giá' : 'Chi tiết' }} ↓</a>
            </div>
            <div class="v-cards">
                @foreach ($garage['public_services'] as $key => $name)
                    @php($item = $site['services'][$key])
                    <a href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">
                        <div class="v-photo">
                            <img src="{{ asset($photos[$key] ?? $site['hero']) }}" alt="" class="v-{{ $key }}">
                        </div>
                        <h3>{{ $name }}</h3>
                        <span>{{ filled($item['price']) ? 'Từ '.$item['price'] : 'Đặt lịch →' }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>

    <section class="wrap v-section" id="bang-gia">
        <h2>{{ $site['has_prices'] ? 'Bảng giá dịch vụ' : 'Chi tiết dịch vụ' }}</h2>
        <p>Chọn dịch vụ để đặt lịch. Gara sẽ xác nhận chi phí với bạn trước khi sửa.</p>
        <div class="v-list">
            @foreach ($garage['public_services'] as $key => $name)
                @php($item = $site['services'][$key])
                <a href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">
                    <div class="v-photo">
                        <img loading="lazy" src="{{ asset($photos[$key] ?? $site['hero']) }}" alt="" class="v-{{ $key }}">
                    </div>
                    <div>
                        <h3>{{ $name }}</h3>
                        @if (filled($item['detail']))<p>{{ $item['detail'] }}</p>@endif
                        @if (filled($item['duration']))<small>Dự kiến {{ $item['duration'] }}</small>@endif
                    </div>
                    <strong>{{ filled($item['price']) ? 'Từ '.$item['price'] : 'Đặt lịch' }}</strong>
                    <span aria-hidden="true">→</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="wrap v-section" id="vi-sao">
        <h2>Từ đặt lịch đến nhận xe</h2>
        <ol class="v-steps">
            <li><h3>Chọn giờ mang xe đến</h3><p>Gửi biển số, số điện thoại và thời gian mong muốn. Gara sẽ gọi lại xác nhận.</p></li>
            <li><h3>Duyệt báo giá</h3><p>Xem tiền công và phụ tùng trên điện thoại. Bạn duyệt báo giá rồi gara mới bắt đầu sửa.</p></li>
            <li><h3>Theo dõi tiến độ</h3><p>Mở liên kết gara gửi để xem xe đang ở bước nào và khi nào có thể đến nhận.</p></li>
        </ol>
        @if ($site['stats'])
            <dl class="v-stats">
                @foreach ($site['stats'] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
    </section>

    @include('public.partials.workshop-photos')
    @include('public.partials.demo-flow')

    @if ($site['reviews'])
        <section class="wrap v-section" id="danh-gia">
            <h2>{{ $site['reviews_title'] }}</h2>
            <div class="v-reviews">
                @foreach ($site['reviews'] as $review)
                    <figure>
                        <blockquote>“{{ $review['quote'] }}”</blockquote>
                        <figcaption><strong>{{ $review['name'] }}</strong> · {{ $review['car'] }} · {{ $review['service'] }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif
    @if ($site['has_contact'])
        <section class="wrap v-section v-contact" id="lien-he">
            <div>
                <h2>Liên hệ gara</h2>
                <a class="btn btn-primary" href="{{ $book }}">Đặt lịch ngay <span aria-hidden="true">→</span></a>
            </div>
            @include('public.partials.contact-info')
        </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Trên điện thoại chỉ cần thanh đặt lịch cố định sau khi nút chính đã cuộn qua.
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            document.querySelector('.dock').classList.toggle('v-hide', entry.isIntersecting);
        }).observe(document.querySelector('.v-hero'));
    }
</script>
</body>
</html>
