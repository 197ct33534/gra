{{--
    Mẫu "Hiện đại" (bento). Hướng thiết kế lấy từ skill ui-ux-pro-max (Bento Box Grid: ô kích thước khác nhau,
    bo 24px, nền xám sáng, một màu nhấn). Font đổi sang Bricolage Grotesque + Plus Jakarta Sans vì font
    skill đề xuất (Outfit) không có bộ chữ tiếng Việt.
--}}
@php
    $demoLinks = \App\Support\PublicTheme::demoLinks();
    $serviceDetails = [
        'maintenance' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        'repair' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        'bodywork' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
    ];
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
    $site = \App\Support\Showroom::data();
    $book = route('public.booking.create');
    $tel = $site['phone'] ? 'tel:'.preg_replace('/[^+0-9]/', '', $site['phone']) : null;
    $icons = [
        'maintenance' => '<path d="M12 3c-2.2 3.6-5.5 7-5.5 10.4a5.5 5.5 0 0 0 11 0C17.5 10 14.2 6.6 12 3Z"/><path d="M9.5 14.2a2.6 2.6 0 0 0 2.5 2.6"/>',
        'repair' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4l-5.6 5.6a1.8 1.8 0 0 0 2.6 2.6l5.6-5.6a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.6-.6-.6-2.6 2.5-2.5Z"/>',
        'bodywork' => '<path d="M5 15h14M6.5 15l1.6-4.2A2 2 0 0 1 10 9.5h4a2 2 0 0 1 1.9 1.3L17.5 15"/><rect x="3.5" y="15" width="17" height="3.5" rx="1.2"/><path d="M7 18.5v1.5M17 18.5v1.5"/>',
    ];
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }}: bảo dưỡng định kỳ, sửa chữa gầm – máy – điện và đồng sơn. Đặt lịch trực tuyến, gara gọi lại xác nhận giờ hẹn.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="home bn">
@include('public.partials.header')
<main>
    {{-- ============ Mở đầu: chính phần mở đầu cũng là lưới ô ============ --}}
    <section class="bn-wrap bn-hero" aria-labelledby="bn-title">
        <div class="bn-tile bn-hero-main">
            <p class="bn-chip">{{ $garageTitle }}</p>
            <h1 id="bn-title">Sửa xe minh bạch, <span>đặt lịch online.</span></h1>
            <p class="bn-lead">Chọn dịch vụ và giờ mang xe đến. Gara gọi lại chốt lịch, gửi báo giá từng khoản qua điện thoại và báo tiến độ đến lúc giao xe.</p>
            <div class="bn-actions">
                <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                <a class="btn btn-ghost btn-lg" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }}</a>
            </div>
        </div>

        <figure class="bn-tile bn-hero-photo">
            <img src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
        </figure>

        <{{ isset($demoLinks['status']) ? 'a' : 'div' }} class="bn-tile bn-hero-track" @if (isset($demoLinks['status'])) href="{{ $demoLinks['status'] }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
            <div class="bn-track-head"><span class="bn-live"></span>Tiến độ xe <small>Minh họa</small></div>
            <div class="bn-bar"><i style="--p: 62%"></i></div>
            <p class="bn-track-step"><b>Đang sửa chữa</b><span>Bước 4 / 5</span></p>
            @if (isset($demoLinks['status']))
                <span class="mock-link-label">Bấm để mở trang theo dõi ↗</span>
            @endif
        </{{ isset($demoLinks['status']) ? 'a' : 'div' }}>

        @if ($site['hours'])
            <div class="bn-tile bn-hero-fact">
                <small>Giờ mở cửa</small>
                <b>{{ $site['hours'] }}</b>
            </div>
        @endif

        @isset($site['stats']['Điểm đánh giá'])
            <div class="bn-tile bn-hero-fact bn-dark">
                <small>Đánh giá</small>
                <b class="bn-big">{{ $site['stats']['Điểm đánh giá'] }}</b>
            </div>
        @endisset

        <ul class="bn-tile bn-hero-assure" aria-label="Cam kết">
            <li>Không cần tài khoản</li>
            <li>Duyệt báo giá trực tuyến</li>
            @isset($site['stats']['Bảo hành'])<li>Bảo hành {{ $site['stats']['Bảo hành'] }}</li>@endisset
            @if ($tel)<li class="bn-call"><a href="{{ $tel }}">Gọi {{ $site['phone'] }}</a></li>@endif
        </ul>
    </section>

    {{-- ============ Số liệu ============ --}}
    @if ($site['stats'])
        <section class="bn-wrap bn-stats" aria-label="Số liệu">
            <dl>
                @foreach ($site['stats'] as $label => $value)
                    <div class="bn-tile reveal{{ mb_strlen($value) > 14 ? ' is-long' : '' }}"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif

    {{-- ============ Dịch vụ ============ --}}
    <section class="bn-wrap bn-section" id="dich-vu">
        <header class="bn-head">
            <p class="bn-chip">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
            <h2>Xe của bạn cần gì?</h2>
            <p>Chi phí cụ thể được báo trước và chỉ làm khi bạn đồng ý.</p>
        </header>
        <div class="bn-services">
            @foreach ($garage['public_services'] as $key => $name)
                @php($item = $site['services'][$key])
                <article class="bn-tile bn-service reveal">
                    <div class="bn-service-top">
                        <span class="bn-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$key] ?? $icons['repair'] !!}</svg></span>
                        @if (filled($item['duration']))<span class="bn-time">Dự kiến · {{ $item['duration'] }}</span>@endif
                    </div>
                    <h3>{{ $name }}</h3>
                    <p>{{ $serviceDetails[$key] ?? '' }}</p>
                    <ul class="bn-tags">@foreach ($item['items'] as $task)<li>{{ $task }}</li>@endforeach</ul>
                    <div class="bn-service-foot">
                        @if (filled($item['price']))<p class="bn-price">Từ {{ $item['price'] }}</p>@endif
                        <a class="btn btn-primary" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span class="arrow" aria-hidden="true">→</span></a>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    {{-- ============ Vì sao chọn ============ --}}
    <section class="bn-wrap bn-section" id="vi-sao">
        <header class="bn-head">
            <p class="bn-chip">Minh bạch từng bước</p>
            <h2>Vì sao chọn {{ $garage['name'] }}?</h2>
            <p>Mọi việc trên xe đều có lệnh sửa chữa riêng: bạn biết xe đang ở bước nào và trả tiền cho khoản nào.</p>
        </header>
        <div class="bn-why">
            <article class="bn-tile bn-why-quote reveal">
                <div>
                    <h3>Xem từng khoản trước khi duyệt</h3>
                    <p>Gara gửi liên kết báo giá: tiền công và phụ tùng tách riêng. Bạn đồng ý hoặc từ chối ngay trên điện thoại.</p>
                </div>
                {{-- Minh họa màn hình báo giá (không phải số liệu thật) --}}
                <{{ isset($demoLinks['quote']) ? 'a' : 'div' }} class="bn-quote-mock" @if (isset($demoLinks['quote'])) href="{{ $demoLinks['quote'] }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
                    <p class="bn-mock-top"><b>Báo giá</b><small>Minh họa</small></p>
                    @foreach ($site['services']['maintenance']['items'] ?? [] as $task)
                        <p class="bn-mock-row"><span>{{ $task }}</span><i></i></p>
                    @endforeach
                    <p class="bn-mock-btn">Đồng ý sửa chữa</p>
                    @if (isset($demoLinks['quote']))
                        <span class="mock-link-label">Bấm để mở báo giá thật ↗</span>
                    @endif
                </{{ isset($demoLinks['quote']) ? 'a' : 'div' }}>
            </article>
            <figure class="bn-tile bn-why-photo reveal">
                <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
            </figure>
            <article class="bn-tile reveal">
                <span class="bn-num">01</span>
                <h3>Chủ động giờ đến</h3>
                <p>Gửi khung giờ thuận tiện, gara gọi lại chốt lịch và chuẩn bị trước khi bạn đến.</p>
            </article>
            <article class="bn-tile bn-dark reveal">
                <span class="bn-num">02</span>
                <h3>Lịch sử theo biển số</h3>
                <p>Lần sau đến, gara biết xe đã làm gì và sắp đến hạn hạng mục nào.</p>
            </article>
            @isset($site['stats']['Bảo hành'])
                <article class="bn-tile bn-accent reveal">
                    <span class="bn-num">03</span>
                    <h3>Bảo hành {{ $site['stats']['Bảo hành'] }}</h3>
                    <p>Phiếu bảo hành ghi rõ từng hạng mục và điều kiện; mất phiếu, gara vẫn tra lại theo biển số.</p>
                </article>
            @endisset
        </div>
    </section>

    @include('public.partials.demo-flow')

    {{-- ============ Quy trình ============ --}}
    <section class="bn-wrap bn-section" aria-labelledby="bn-steps-title">
        <header class="bn-head">
            <p class="bn-chip">Quy trình</p>
            <h2 id="bn-steps-title">Ba bước đặt lịch</h2>
            <p>Lịch bạn gửi chỉ là yêu cầu. Giờ hẹn chính thức được chốt khi gara gọi lại.</p>
        </header>
        <ol class="bn-steps">
            <li class="bn-tile reveal"><span class="bn-step-n">1</span><h3>Gửi yêu cầu</h3><p>Họ tên, số điện thoại, biển số và giờ bạn muốn đến.</p></li>
            <li class="bn-tile reveal"><span class="bn-step-n">2</span><h3>Gara gọi xác nhận</h3><p>Chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</p></li>
            <li class="bn-tile reveal"><span class="bn-step-n">3</span><h3>Mang xe đến</h3><p>Xe được tiếp nhận và kiểm tra theo yêu cầu của bạn.</p></li>
            <li class="bn-tile bn-accent bn-steps-cta reveal"><a href="{{ $book }}">Bắt đầu đặt lịch <span aria-hidden="true">→</span></a></li>
        </ol>
    </section>

    {{-- ============ Đánh giá ============ --}}
    @if ($site['reviews'])
        <section class="bn-wrap bn-section" id="danh-gia">
            <header class="bn-head">
                <p class="bn-chip">Khách hàng nói</p>
                <h2>{{ $site['reviews_title'] }}</h2>
            </header>
            <div class="bn-reviews">
                @isset($site['stats']['Điểm đánh giá'])
                    <div class="bn-tile bn-dark bn-score reveal"><b>{{ $site['stats']['Điểm đánh giá'] }}</b><span>điểm trung bình</span></div>
                @endisset
                @foreach ($site['reviews'] as $review)
                    <figure class="bn-tile bn-review reveal">
                        <blockquote><p>“{{ $review['quote'] }}”</p></blockquote>
                        <figcaption><span class="bn-avatar" aria-hidden="true">{{ mb_substr(\Illuminate\Support\Str::afterLast($review['name'], ' '), 0, 1) }}</span><span><b>{{ $review['name'] }}</b><small>{{ $review['car'] }} · {{ $review['service'] }}</small></span></figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ============ Liên hệ ============ --}}
    @if ($site['has_contact'])
        <section class="bn-wrap bn-section bn-reach" id="lien-he">
            <div class="bn-tile bn-accent bn-reach-cta">
                <p class="bn-chip">Liên hệ</p>
                <h2>Ghé {{ $garage['name'] }} hoặc đặt lịch trước</h2>
                <a class="btn btn-light btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
            </div>
            <div class="bn-tile bn-reach-info">
                @include('public.partials.contact-info')
            </div>
        </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Ô trượt nhẹ khi cuộn tới (chỉ dịch chuyển, không làm mờ; tắt khi giảm chuyển động).
    (function () {
        const items = document.querySelectorAll('.reveal');
        if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        document.documentElement.classList.add('js-reveal');
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
        }, { rootMargin: '0px 0px -8% 0px' });
        items.forEach((el, i) => { el.style.setProperty('--d', (i % 4) * 60 + 'ms'); io.observe(el); });
    })();
</script>
</body>
</html>
