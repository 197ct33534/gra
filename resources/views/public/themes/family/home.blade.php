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

    // Biểu tượng tự vẽ cho từng nhóm dịch vụ (nét mảnh, bo tròn). Nhóm lạ dùng hình chiếc xe.
    $serviceIcons = [
        'maintenance' => '<path d="M32 9c7.5 10.5 14.5 18.6 14.5 27.5a14.5 14.5 0 0 1-29 0C17.5 27.6 24.5 19.5 32 9Z"/><path d="M25.5 38.5a6.5 6.5 0 0 0 6.5 6.5"/><path d="M50 12v6M47 15h6"/>',
        'repair' => '<path d="M41.2 10.8a12.5 12.5 0 0 0-15.1 16L10.8 42.1a4.4 4.4 0 0 0 0 6.2l4.9 4.9a4.4 4.4 0 0 0 6.2 0l15.3-15.3a12.5 12.5 0 0 0 16-15.1l-7.6 7.6-6.9-1.5-1.5-6.9Z"/><circle cx="16.6" cy="47.4" r="1.6"/>',
        'bodywork' => '<rect x="17" y="24" width="20" height="30" rx="5"/><path d="M21 24v-5.5h12V24"/><path d="M24.5 13.5h5v5h-5z"/><path d="M42 14.5l7-3.5M42 20h8M42 25.5l7 3.5"/><path d="M17 38h20"/>',
    ];
    $fallbackIcon = '<path d="M10 40v-7l6-10c1.4-2.3 3-3 6-3h20c3 0 4.6.7 6 3l6 10v7"/><path d="M8 40h48"/><circle cx="20" cy="42" r="5"/><circle cx="44" cy="42" r="5"/><path d="M18 30h28"/>';
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }}: bảo dưỡng định kỳ, sửa chữa gầm – máy – điện và đồng sơn. Đặt lịch trực tuyến, gara gọi lại xác nhận giờ hẹn.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="home fm">
@include('public.partials.header')
<main>
    {{-- ============ Mở đầu: chữ bên trái, ảnh trong khung vòm bên phải ============ --}}
    <section class="fm-hero">
        <div class="wrap fm-hero-grid">
            <div class="fm-hero-copy">
                <p class="fm-hello">{{ $garageTitle }}</p>
                <h1>Xe khỏe, cả nhà <em class="fm-squiggle">an tâm<svg viewBox="0 0 200 18" preserveAspectRatio="none" aria-hidden="true"><path d="M3 12c22-7 40-7 58-2s36 6 56 0 44-7 80-1"/></svg></em> lên đường.</h1>
                <p class="fm-lead">Bạn chọn giờ thuận tiện, gara gọi lại xác nhận. Gara gửi báo giá qua điện thoại và chỉ sửa khi bạn đồng ý.</p>
                <div class="fm-actions">
                    <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch cho xe <span class="arrow" aria-hidden="true">→</span></a>
                    <a class="btn btn-ghost btn-lg" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }}</a>
                </div>
                <ul class="fm-assure" aria-label="Cam kết">
                    <li>Không cần tài khoản</li>
                    <li>Duyệt báo giá trên điện thoại</li>
                    @isset($site['stats']['Bảo hành'])<li>Bảo hành {{ $site['stats']['Bảo hành'] }}</li>@endisset
                </ul>
                @if ($tel)
                    <p class="fm-call">Cần gấp? <a href="{{ $tel }}">Gọi {{ $site['phone'] }}</a></p>
                @endif
            </div>

            <figure class="fm-hero-media">
                <div class="fm-arch">
                    <img src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
                </div>
                @if ($site['hours'])
                    <p class="fm-hours"><small>Giờ mở cửa</small>{{ $site['hours'] }}</p>
                @endif
                <figcaption class="fm-note">
                    <span class="fm-note-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h3.2l1.6 4-2 1.3a10.5 10.5 0 0 0 6.9 6.9l1.3-2 4 1.6V19a1.6 1.6 0 0 1-1.7 1.6A16.2 16.2 0 0 1 3.4 5.7 1.6 1.6 0 0 1 5 4Z"/></svg>
                    </span>
                    <span><b>Gara gọi lại xác nhận trước khi bạn đến</b><small>Giờ hẹn chỉ chốt khi hai bên đã nói chuyện.</small></span>
                </figcaption>
            </figure>
        </div>
    </section>

    {{-- ============ Số liệu ============ --}}
    @if ($site['stats'])
    <div class="fm-stats">
        <dl class="wrap">
            @foreach ($site['stats'] as $label => $value)
                <div class="reveal{{ mb_strlen($value) > 14 ? ' is-long' : '' }}"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </div>
    @endif

    {{-- ============ Dịch vụ: hàng hai cột so le ============ --}}
    <section class="fm-section" id="dich-vu">
        <div class="wrap">
            <header class="fm-head">
                <p class="fm-eyebrow">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
                <h2>Hôm nay xe nhà bạn <em>cần gì?</em></h2>
                <p>Chọn nhóm dịch vụ khi đặt lịch. Chi phí cụ thể được báo trước, bạn đồng ý thì gara mới bắt tay vào làm.</p>
            </header>

            <ol class="fm-services">
                @foreach ($garage['public_services'] as $key => $name)
                    @php($item = $site['services'][$key])
                    <li class="fm-svc reveal">
                        <div class="fm-svc-art" aria-hidden="true">
                            <span class="fm-svc-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $serviceIcons[$key] ?? $fallbackIcon !!}</svg>
                        </div>
                        <div class="fm-svc-body">
                            <h3>{{ $name }}</h3>
                            <p>{{ $serviceDetails[$key] ?? '' }}</p>
                            <ul class="fm-svc-tasks">@foreach ($item['items'] as $task)<li>{{ $task }}</li>@endforeach</ul>
                            <div class="fm-svc-foot">
                                @if (filled($item['price']) || filled($item['duration']))
                                    <div class="fm-svc-meta">
                                        @if (filled($item['price']))<p class="fm-price">Từ {{ $item['price'] }}</p>@endif
                                        @if (filled($item['duration']))<p class="fm-time">Dự kiến · {{ $item['duration'] }}</p>@endif
                                    </div>
                                @endif
                                <a class="btn btn-primary" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span class="arrow" aria-hidden="true">→</span></a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- ============ Vì sao yên tâm: thẻ trấn an nhiều kích cỡ ============ --}}
    <section class="fm-section fm-why" id="vi-sao">
        <div class="wrap">
            <header class="fm-head">
                <p class="fm-eyebrow">Yên tâm từ lúc gửi đến lúc nhận</p>
                <h2>Vì sao bạn có thể <em>yên tâm</em> giao xe cho {{ $garage['name'] }}?</h2>
                <p>Mọi việc trên xe đều có lệnh sửa chữa riêng: bạn biết xe đang ở bước nào và trả tiền cho khoản nào.</p>
            </header>

            <div class="fm-cards">
                <article class="fm-card fm-card-lg reveal">
                    <div class="fm-card-text">
                        <span class="fm-tag">Minh bạch</span>
                        <h3>Biết trước từng khoản, rồi mới sửa</h3>
                        <p>Gara gửi liên kết báo giá: tiền công và phụ tùng tách riêng. Bạn đồng ý hoặc từ chối ngay trên điện thoại, không ai hối thúc.</p>
                    </div>
                    {{-- Minh họa màn hình duyệt báo giá (không phải số liệu thật) --}}
                    <{{ isset($demoLinks['quote']) ? 'a' : 'div' }} class="fm-mock" @if (isset($demoLinks['quote'])) href="{{ $demoLinks['quote'] }}" target="_blank" rel="noopener" @else aria-hidden="true" @endif>
                        <div class="fm-mock-top"><span>Báo giá sửa chữa</span><i>Minh họa</i></div>
                        <ul>
                            @foreach ($site['services']['maintenance']['items'] ?? [] as $task)
                                <li><span>{{ $task }}</span><b></b></li>
                            @endforeach
                        </ul>
                        <div class="fm-mock-actions"><span>Đồng ý sửa</span><span>Xem lại sau</span></div>
                        @if (isset($demoLinks['quote']))
                            <span class="mock-link-label">Bấm để mở báo giá thật ↗</span>
                        @endif
                    </{{ isset($demoLinks['quote']) ? 'a' : 'div' }}>
                </article>

                <article class="fm-card fm-card-photo reveal">
                    <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
                </article>

                <article class="fm-card fm-card-soft reveal">
                    <span class="fm-tag">Đúng hẹn</span>
                    <h3>Hẹn trước, đỡ phải chờ</h3>
                    <p>Gửi khung giờ thuận tiện, gara gọi lại chốt lịch và chuẩn bị trước khi bạn đến.</p>
                </article>

                <article class="fm-card fm-card-line reveal">
                    <span class="fm-tag">Nhớ giùm bạn</span>
                    <h3>Lịch sử xe lưu theo biển số</h3>
                    <p>Lần sau ghé, gara biết xe đã làm gì và sắp đến hạn gì — bạn không cần giữ giấy tờ.</p>
                </article>

                @isset($site['stats']['Bảo hành'])
                    <article class="fm-card fm-card-accent reveal">
                        <span class="fm-tag">Cam kết</span>
                        <h3>Bảo hành {{ $site['stats']['Bảo hành'] }}</h3>
                        <p>Phiếu bảo hành ghi rõ từng hạng mục và điều kiện; mất phiếu, gara vẫn tra lại theo biển số.</p>
                    </article>
                @endisset
            </div>
        </div>
    </section>

    {{-- ============ Quy trình: ba hòn đá bước nối bằng nét đứt ============ --}}
    @include('public.partials.demo-flow')

    <section class="fm-section fm-steps" aria-labelledby="quy-trinh-title">
        <div class="wrap">
            <header class="fm-head fm-head-center">
                <p class="fm-eyebrow">Quy trình</p>
                <h2 id="quy-trinh-title">Đặt lịch chỉ <em>ba bước nhỏ</em></h2>
                <p>Lịch bạn gửi chỉ là yêu cầu. Giờ hẹn chính thức được chốt khi gara gọi lại.</p>
            </header>
            <div class="fm-path">
                <svg class="fm-path-line" viewBox="0 0 600 80" preserveAspectRatio="none" aria-hidden="true"><path d="M0 40C60 4 120 4 150 30S240 78 300 46 390 2 450 30 560 76 600 40"/></svg>
                <ol class="fm-stones">
                    <li class="reveal">
                        <span class="fm-stone" aria-hidden="true">1</span>
                        <h3>Gửi yêu cầu</h3>
                        <p>Điền họ tên, số điện thoại, biển số và giờ bạn muốn mang xe đến.</p>
                    </li>
                    <li class="reveal">
                        <span class="fm-stone" aria-hidden="true">2</span>
                        <h3>Gara gọi xác nhận</h3>
                        <p>Gara gọi lại để chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</p>
                    </li>
                    <li class="reveal">
                        <span class="fm-stone" aria-hidden="true">3</span>
                        <h3>Mang xe đến</h3>
                        <p>Đến đúng giờ đã hẹn, xe được tiếp nhận và kiểm tra theo yêu cầu.</p>
                    </li>
                </ol>
            </div>
            <div class="fm-steps-cta">
                <a class="btn btn-primary btn-lg" href="{{ $book }}">Bắt đầu đặt lịch <span class="arrow" aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>

    {{-- ============ Đánh giá: trích dẫn lớn + vòng tròn chữ cái đầu ============ --}}
    @if ($site['reviews'])
    <section class="fm-section fm-reviews-wrap" id="danh-gia">
        <div class="wrap">
            <header class="fm-head fm-head-split">
                <div>
                    <p class="fm-eyebrow">Khách hàng kể lại</p>
                    <h2>{{ $site['reviews_title'] }}</h2>
                </div>
                @isset($site['stats']['Điểm đánh giá'])<p class="fm-score"><b>{{ $site['stats']['Điểm đánh giá'] }}</b> điểm trung bình</p>@endisset
            </header>
            <div @class(['fm-reviews', 'is-single' => count($site['reviews']) === 1])>
                @foreach ($site['reviews'] as $review)
                    @php($nameParts = preg_split('/\s+/u', trim($review['name'])))
                    <figure @class(['fm-review', 'reveal', 'is-main' => $loop->first])>
                        <blockquote><p>{{ $review['quote'] }}</p></blockquote>
                        <figcaption>
                            <span class="fm-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) end($nameParts), 0, 1)) }}</span>
                            <span><b>{{ $review['name'] }}</b><small>{{ $review['car'] }} · {{ $review['service'] }}</small></span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- ============ Liên hệ: tấm bưu thiếp ============ --}}
    @if ($site['has_contact'])
    <section class="fm-section fm-contact" id="lien-he">
        <div class="wrap">
            <div class="fm-postcard reveal">
                <div class="fm-postcard-msg">
                    <p class="fm-eyebrow">Liên hệ</p>
                    <h2>Hẹn gặp bạn ở <em>{{ $garage['name'] }}</em> nhé!</h2>
                    <p>Đặt lịch trước để gara chuẩn bị chỗ và gọi lại xác nhận giờ cho bạn. Có gì thắc mắc, cứ hỏi gara.</p>
                    <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                </div>
                <div class="fm-postcard-addr">
                    <svg class="fm-stamp" viewBox="0 0 190 120" aria-hidden="true">
                        <g fill="none" stroke-linecap="round">
                            <circle cx="62" cy="58" r="34" stroke="#9aa59e" stroke-width="1.5" stroke-dasharray="3 4"/>
                            <path d="M4 44c14-8 28 8 42 0s28-8 42 0 28 8 42 0M4 58c14-8 28 8 42 0s28-8 42 0 28 8 42 0M4 72c14-8 28 8 42 0s28-8 42 0 28 8 42 0" stroke="#b7bfb9" stroke-width="1.5"/>
                        </g>
                        <rect x="104" y="6" width="80" height="104" rx="6" fill="#fffaf2" stroke="#1e6b4f" stroke-width="2" stroke-dasharray="3 3"/>
                        <rect x="112" y="14" width="64" height="88" rx="4" fill="#e3efe8"/>
                        <g fill="none" stroke="#1e6b4f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M120 72v-6l6-9c1.3-2 2.6-2.6 5-2.6h26c2.4 0 3.7.6 5 2.6l6 9v6"/>
                            <path d="M118 72h52"/>
                            <circle cx="131" cy="74" r="4.5"/><circle cx="157" cy="74" r="4.5"/>
                            <path d="M124 40c6-8 14-12 20-12s14 4 20 12"/>
                        </g>
                    </svg>
                    @include('public.partials.contact-info')
                </div>
            </div>
        </div>
    </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Trượt nhẹ khi cuộn tới (không làm nội dung tàng hình; tắt khi người dùng chọn giảm chuyển động).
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
