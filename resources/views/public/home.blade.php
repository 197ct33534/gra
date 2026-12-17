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
    $trackSteps = ['Tiếp nhận xe', 'Kiểm tra & chẩn đoán', 'Báo giá đã duyệt', 'Đang sửa chữa', 'Bàn giao xe'];
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }}: bảo dưỡng định kỳ, sửa chữa gầm – máy – điện và đồng sơn. Đặt lịch trực tuyến, gara gọi lại xác nhận giờ hẹn.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="home">
@include('public.partials.header')
<main>
    {{-- ============ Mở đầu ============ --}}
    <section class="cover">
        <div class="wrap cover-grid">
            <div class="cover-copy">
                <p class="eyebrow">{{ $garageTitle }}</p>
                <h1 >Chăm xe theo <em>lịch của bạn.</em></h1>
                <p class="hero-lead">Chọn giờ bảo dưỡng, sửa chữa hoặc đồng sơn. Gara gọi lại chốt lịch, gửi báo giá qua điện thoại và báo tiến độ từng bước cho đến lúc giao xe.</p>
                <div class="actions">
                    <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                    <a class="btn btn-ghost btn-lg" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }}</a>
                </div>
                <ul class="assure" aria-label="Cam kết">
                    <li>Không cần tài khoản</li>
                    <li>Duyệt báo giá trực tuyến</li>
                    @isset($site['stats']['Bảo hành'])<li>Bảo hành {{ $site['stats']['Bảo hành'] }}</li>@endisset
                </ul>
                @if ($tel)
                    <p class="cover-call">Cần gấp? <a href="{{ $tel }}">Gọi {{ $site['phone'] }}</a></p>
                @endif
            </div>

            <figure class="cover-media">
                <div class="cover-photo">
                    <img src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
                </div>

                {{-- Minh họa giao diện theo dõi tiến độ mà khách nhận qua link --}}
                <{{ isset($demoLinks['status']) ? 'a' : 'div' }} class="track-card" @if (isset($demoLinks['status'])) href="{{ $demoLinks['status'] }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
                    <div class="track-head">
                        <span class="track-live"><i></i>Theo dõi xe</span>
                        <span class="track-tag">Minh họa</span>
                    </div>
                    <div class="plate-chip">51K-123.45</div>
                    <ol class="track-steps">
                        @foreach ($trackSteps as $i => $label)
                            <li class="{{ $i < 3 ? 'is-done' : ($i === 3 ? 'is-now' : '') }}">{{ $label }}</li>
                        @endforeach
                    </ol>
                    @if (isset($demoLinks['status']))
                        <span class="mock-link-label">Bấm để mở trang theo dõi ↗</span>
                    @endif
                </{{ isset($demoLinks['status']) ? 'a' : 'div' }}>

                @if ($site['hours'] || isset($site['stats']['Điểm đánh giá']))
                    <figcaption>
                        @if ($site['hours'])<span><small>Giờ mở cửa</small><b>{{ $site['hours'] }}</b></span>@endif
                        @isset($site['stats']['Điểm đánh giá'])<span><small>Đánh giá</small><b>{{ $site['stats']['Điểm đánh giá'] }}</b></span>@endisset
                    </figcaption>
                @endif
            </figure>
        </div>
    </section>

    {{-- ============ Số liệu ============ --}}
    @if ($site['stats'])
    <div class="proof">
        <dl class="wrap">
            @foreach ($site['stats'] as $label => $value)
                <div class="reveal{{ mb_strlen($value) > 14 ? ' is-long' : '' }}"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </div>
    @endif

    {{-- ============ Dịch vụ ============ --}}
    <section class="section" id="dich-vu">
        <div class="wrap">
            <div class="section-head">
                <div>
                    <p class="eyebrow">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
                    <h2>Xe của bạn cần gì?</h2>
                </div>
                <p>Chọn nhóm dịch vụ khi đặt lịch. Chi phí cụ thể được báo trước và chỉ làm khi bạn đồng ý.</p>
            </div>

            <ol class="service-list">
                @foreach ($garage['public_services'] as $key => $name)
                    @php($item = $site['services'][$key])
                    <li class="service reveal">
                        <span class="service-num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <div class="service-main">
                            <h3>{{ $name }}</h3>
                            <p>{{ $serviceDetails[$key] ?? '' }}</p>
                            <ul class="service-tasks">@foreach ($item['items'] as $task)<li>{{ $task }}</li>@endforeach</ul>
                        </div>
                        <div class="service-meta">
                            @if (filled($item['price']))<p class="service-price">Từ {{ $item['price'] }}</p>@endif
                            @if (filled($item['duration']))<p class="service-time">Dự kiến · {{ $item['duration'] }}</p>@endif
                            <a class="btn btn-dark" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span class="arrow" aria-hidden="true">→</span></a>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- ============ Vì sao chọn ============ --}}
    <section class="section why" id="vi-sao">
        <div class="wrap">
            <div class="section-head">
                <div>
                    <p class="eyebrow">Minh bạch từng bước</p>
                    <h2>Vì sao chọn {{ $garage['name'] }}?</h2>
                </div>
                <p>Mọi việc trên xe đều có lệnh sửa chữa riêng: bạn biết xe đang ở bước nào và trả tiền cho khoản nào.</p>
            </div>

            <div class="bento">
                <article class="tile tile-quote reveal">
                    <div class="tile-text">
                        <span class="tile-num">01</span>
                        <h3>Xem từng khoản trước khi duyệt</h3>
                        <p>Gara gửi liên kết báo giá: tiền công và phụ tùng tách riêng. Bạn đồng ý hoặc từ chối ngay trên điện thoại.</p>
                    </div>
                    {{-- Minh họa màn hình báo giá trên điện thoại (không phải số liệu thật) --}}
                    <{{ isset($demoLinks['quote']) ? 'a' : 'div' }} class="phone-mock" @if (isset($demoLinks['quote'])) href="{{ $demoLinks['quote'] }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
                        <div class="phone-screen">
                            <div class="ph-top"><span class="ph-brand">{{ $garage['name'] }}</span><span class="ph-tag">Minh họa</span></div>
                            <p class="ph-title">Báo giá sửa chữa</p>
                            <div class="plate-chip plate-sm">51K-123.45</div>
                            <ul class="ph-items">
                                @foreach ($site['services']['maintenance']['items'] ?? [] as $task)
                                    <li><span>{{ $task }}</span><i></i></li>
                                @endforeach
                            </ul>
                            <div class="ph-total"><span>Tổng cộng</span><i></i></div>
                            <span class="ph-btn">Đồng ý sửa chữa</span>
                            <span class="ph-link">Từ chối / yêu cầu chỉnh sửa</span>
                            @if (isset($demoLinks['quote']))
                                <span class="mock-link-label">Bấm để mở báo giá thật ↗</span>
                            @endif
                        </div>
                    </{{ isset($demoLinks['quote']) ? 'a' : 'div' }}>
                </article>

                <article class="tile tile-photo reveal">
                    <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
                </article>

                <article class="tile reveal">
                    <span class="tile-num">02</span>
                    <h3>Chủ động giờ đến</h3>
                    <p>Gửi khung giờ thuận tiện, gara gọi lại chốt lịch và chuẩn bị trước khi bạn đến.</p>
                </article>

                <article class="tile tile-dark reveal">
                    <span class="tile-num">03</span>
                    <h3>Theo dõi sau sửa chữa</h3>
                    <p>Lịch sử sửa chữa lưu theo biển số. Lần sau đến, gara biết xe đã làm gì và đến hạn gì.</p>
                </article>

                @isset($site['stats']['Bảo hành'])
                    <article class="tile tile-red reveal">
                        <span class="tile-num">04</span>
                        <h3>Bảo hành {{ $site['stats']['Bảo hành'] }}</h3>
                        <p>Phiếu bảo hành ghi rõ từng hạng mục và điều kiện; mất phiếu, gara vẫn tra lại theo biển số.</p>
                    </article>
                @endisset
            </div>
        </div>
    </section>

    @include('public.partials.demo-flow')

    {{-- ============ Quy trình đặt lịch ============ --}}
    <section class="section steps" aria-labelledby="quy-trinh-title">
        <div class="wrap">
            <div class="section-head">
                <div>
                    <p class="eyebrow eyebrow-light">Quy trình</p>
                    <h2 id="quy-trinh-title">Ba bước đặt lịch</h2>
                </div>
                <p>Lịch bạn gửi chỉ là yêu cầu. Giờ hẹn chính thức được chốt khi gara gọi lại.</p>
            </div>
            <ol class="step-list">
                <li class="step reveal">
                    <h3>Gửi yêu cầu</h3>
                    <p>Điền họ tên, số điện thoại, biển số và giờ bạn muốn mang xe đến.</p>
                </li>
                <li class="step reveal">
                    <h3>Gara gọi xác nhận</h3>
                    <p>Gara gọi lại để chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</p>
                </li>
                <li class="step reveal">
                    <h3>Mang xe đến</h3>
                    <p>Đến đúng giờ đã hẹn, xe được tiếp nhận và kiểm tra theo yêu cầu.</p>
                </li>
            </ol>
            <a class="btn btn-primary btn-lg steps-cta" href="{{ $book }}">Bắt đầu đặt lịch <span class="arrow" aria-hidden="true">→</span></a>
        </div>
    </section>

    {{-- ============ Đánh giá ============ --}}
    @if ($site['reviews'])
    <section class="section" id="danh-gia">
        <div class="wrap">
            <div class="section-head">
                <div>
                    <p class="eyebrow">Khách hàng nói</p>
                    <h2>{{ $site['reviews_title'] }}</h2>
                </div>
                @isset($site['stats']['Điểm đánh giá'])<p class="score"><b>{{ $site['stats']['Điểm đánh giá'] }}</b> điểm trung bình</p>@endisset
            </div>
            <div class="reviews">
                @foreach ($site['reviews'] as $review)
                    <figure class="review reveal">
                        <blockquote><p>{{ $review['quote'] }}</p></blockquote>
                        <figcaption><b>{{ $review['name'] }}</b><span>{{ $review['car'] }} · {{ $review['service'] }}</span></figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- ============ Liên hệ ============ --}}
    @if ($site['has_contact'])
    <section class="reach" id="lien-he">
        <div class="wrap reach-grid">
            <div>
                <p class="eyebrow eyebrow-light">Liên hệ</p>
                <h2>Ghé {{ $garage['name'] }} hoặc đặt lịch trước</h2>
                <a class="btn btn-light btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
            </div>
            @include('public.partials.contact-info')
        </div>
    </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Hiện dần khi cuộn tới (tắt khi người dùng chọn giảm chuyển động).
    (function () {
        const items = document.querySelectorAll('.reveal');
        if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        document.documentElement.classList.add('js-reveal');
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
        }, { rootMargin: '0px 0px -8% 0px' });
        items.forEach((el, i) => { el.style.setProperty('--d', (i % 4) * 70 + 'ms'); io.observe(el); });
    })();
</script>
</body>
</html>
