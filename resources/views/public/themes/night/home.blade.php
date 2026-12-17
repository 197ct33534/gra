@php
    // Mẫu "Xưởng đêm": nền tối công nghiệp, số liệu dạng bảng đo, một điểm nhấn hổ phách.
    $serviceDetails = [
        'maintenance' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        'repair' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        'bodywork' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
    ];
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
    $site = \App\Support\Showroom::data();
    $book = route('public.booking.create');
    $tel = $site['phone'] ? 'tel:'.preg_replace('/[^+0-9]/', '', $site['phone']) : null;
    $pad = fn (int $n): string => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    // Hệ thống trên máy đọc lỗi minh họa (không phải kết quả kiểm tra thật).
    $scanRows = [['Động cơ', 'OK'], ['Hộp số', 'OK'], ['Phanh / ABS', 'OK'], ['Điện thân xe', 'KIỂM TRA'], ['Điều hòa', 'OK']];
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }}: bảo dưỡng định kỳ, sửa chữa gầm – máy – điện và đồng sơn. Đặt lịch trực tuyến, gara gọi lại xác nhận giờ hẹn.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="home nx">
@include('public.partials.header')
<main class="nx-main">
    {{-- ============ Mở đầu: ảnh xưởng tối toàn khung, tiêu đề cỡ lớn ============ --}}
    <section class="nx-hero">
        <img class="nx-hero-img" src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
        <div class="wrap nx-hero-inner">
            <p class="nx-tag"><span class="nx-led" aria-hidden="true"></span>{{ $garageTitle }}<span class="nx-tag-sep" aria-hidden="true">/</span><span>Xưởng dịch vụ</span></p>
            <h1>Bắt đúng bệnh.<br><span>Sửa đúng chỗ.</span></h1>
            <div class="nx-hero-foot">
                <p class="nx-lead">Bảo dưỡng, sửa chữa gầm – máy – điện và đồng sơn. Bạn chọn giờ, gara gọi lại chốt lịch, gửi báo giá từng khoản và báo tiến độ đến lúc giao xe.</p>
                <div class="nx-actions">
                    <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                    <a class="btn btn-ghost btn-lg" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }}</a>
                </div>
            </div>
            <div class="nx-hero-base">
                <ul class="nx-assure" aria-label="Cam kết">
                    <li>Không cần tài khoản</li>
                    <li>Duyệt báo giá trực tuyến</li>
                    @isset($site['stats']['Bảo hành'])<li>Bảo hành {{ $site['stats']['Bảo hành'] }}</li>@endisset
                </ul>
                @if ($tel || $site['hours'] || isset($site['stats']['Điểm đánh giá']))
                    <dl class="nx-readout">
                        @if ($site['hours'])<div><dt>Giờ mở cửa</dt><dd>{{ $site['hours'] }}</dd></div>@endif
                        @isset($site['stats']['Điểm đánh giá'])<div><dt>Đánh giá</dt><dd>{{ $site['stats']['Điểm đánh giá'] }}</dd></div>@endisset
                        @if ($tel)<div><dt>Cần gấp</dt><dd><a href="{{ $tel }}">Gọi {{ $site['phone'] }}</a></dd></div>@endif
                    </dl>
                @endif
            </div>
        </div>
    </section>

    {{-- ============ Số liệu: dải đồng hồ đo ============ --}}
    @if ($site['stats'])
    <section class="nx-cluster" aria-label="Số liệu của gara">
        <dl class="wrap nx-gauges">
            @foreach ($site['stats'] as $label => $value)
                <div class="nx-gauge reveal{{ mb_strlen($value) > 14 ? ' is-long' : '' }}">
                    <dt><span class="nx-ch" aria-hidden="true">CH.{{ $pad($loop->iteration) }}</span>{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                    <i class="nx-ticks" aria-hidden="true"></i>
                </div>
            @endforeach
        </dl>
    </section>
    @endif

    {{-- ============ Dịch vụ: bảng thông số kỹ thuật ============ --}}
    <section class="nx-section" id="dich-vu">
        <div class="wrap">
            <header class="nx-head">
                <p class="nx-kicker">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
                <h2>Bảng thông số dịch vụ</h2>
                <p>Chọn nhóm dịch vụ khi đặt lịch. Chi phí cụ thể được báo trước và chỉ làm khi bạn đồng ý.</p>
            </header>

            <div class="nx-spec">
                <div class="nx-spec-cols" aria-hidden="true">
                    <span>Mã</span><span>Dịch vụ</span><span>Hạng mục kiểm tra</span><span>Thời gian</span><span>Chi phí</span><span></span>
                </div>
                <ol class="nx-spec-list">
                    @foreach ($garage['public_services'] as $key => $name)
                        @php($item = $site['services'][$key])
                        <li class="nx-row reveal">
                            <span class="nx-code" aria-hidden="true">SV-{{ $pad($loop->iteration) }}</span>
                            <div class="nx-svc">
                                <h3>{{ $name }}</h3>
                                <p>{{ $serviceDetails[$key] ?? '' }}</p>
                            </div>
                            <ul class="nx-items" aria-label="Hạng mục">
                                @foreach ($item['items'] as $task)<li>{{ $task }}</li>@endforeach
                            </ul>
                            <div class="nx-cell nx-time">
                                <span class="nx-cell-label">Thời gian</span>
                                @if (filled($item['duration']))
                                    <span class="nx-val">Dự kiến · {{ $item['duration'] }}</span>
                                @else
                                    <span class="nx-val is-soft">Theo tình trạng xe</span>
                                @endif
                            </div>
                            <div class="nx-cell nx-price">
                                <span class="nx-cell-label">Chi phí</span>
                                @if (filled($item['price']))
                                    <span class="nx-val nx-price-val">Từ {{ $item['price'] }}</span>
                                @else
                                    <span class="nx-val is-soft">Báo trước khi làm</span>
                                @endif
                            </div>
                            <a class="btn nx-row-cta" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span class="arrow" aria-hidden="true">→</span></a>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    {{-- ============ Vì sao chọn: danh sách chẩn đoán + máy đọc lỗi minh họa ============ --}}
    <section class="nx-section nx-why" id="vi-sao">
        <div class="wrap nx-why-grid">
            <div class="nx-why-copy">
                <header class="nx-head nx-head-stack">
                    <p class="nx-kicker">Minh bạch từng bước</p>
                    <h2>Vì sao chọn {{ $garage['name'] }}?</h2>
                    <p>Mọi việc trên xe đều có lệnh sửa chữa riêng: bạn biết xe đang ở bước nào và trả tiền cho khoản nào.</p>
                </header>

                <ol class="nx-checklist">
                    <li class="reveal">
                        <span class="nx-chk" aria-hidden="true">01</span>
                        <div>
                            <h3>Xem từng khoản trước khi duyệt</h3>
                            <p>Gara gửi liên kết báo giá: tiền công và phụ tùng tách riêng. Bạn đồng ý hoặc từ chối ngay trên điện thoại.</p>
                        </div>
                        <span class="nx-pass" aria-hidden="true">OK</span>
                    </li>
                    <li class="reveal">
                        <span class="nx-chk" aria-hidden="true">02</span>
                        <div>
                            <h3>Chủ động giờ đến</h3>
                            <p>Gửi khung giờ thuận tiện, gara gọi lại chốt lịch và chuẩn bị trước khi bạn đến.</p>
                        </div>
                        <span class="nx-pass" aria-hidden="true">OK</span>
                    </li>
                    <li class="reveal">
                        <span class="nx-chk" aria-hidden="true">03</span>
                        <div>
                            <h3>Theo dõi sau sửa chữa</h3>
                            <p>Lịch sử sửa chữa lưu theo biển số. Lần sau đến, gara biết xe đã làm gì và đến hạn gì.</p>
                        </div>
                        <span class="nx-pass" aria-hidden="true">OK</span>
                    </li>
                    @isset($site['stats']['Bảo hành'])
                        <li class="reveal is-key">
                            <span class="nx-chk" aria-hidden="true">04</span>
                            <div>
                                <h3>Bảo hành {{ $site['stats']['Bảo hành'] }}</h3>
                                <p>Phiếu bảo hành ghi rõ từng hạng mục và điều kiện; mất phiếu, gara vẫn tra lại theo biển số.</p>
                            </div>
                            <span class="nx-pass" aria-hidden="true">OK</span>
                        </li>
                    @endisset
                </ol>
            </div>

            {{-- Minh họa máy đọc lỗi OBD (tự vẽ, không phải kết quả kiểm tra thật) --}}
            <figure class="nx-scanner reveal">
                <svg viewBox="0 0 360 540" role="img" aria-labelledby="nx-scan-title">
                    <title id="nx-scan-title">Minh họa máy đọc lỗi khi kiểm tra xe</title>
                    <defs>
                        <pattern id="nx-dots" width="8" height="8" patternUnits="userSpaceOnUse"><circle cx="1" cy="1" r=".8" fill="#2a2d30"/></pattern>
                        <clipPath id="nx-screen"><rect x="38" y="58" width="284" height="300" rx="6"/></clipPath>
                    </defs>
                    {{-- dây cáp + giắc OBD --}}
                    <path d="M180 470 C180 505 250 500 262 530" fill="none" stroke="#2a2d30" stroke-width="10" stroke-linecap="round"/>
                    <path d="M180 470 C180 505 250 500 262 530" fill="none" stroke="#3a3e42" stroke-width="2" stroke-dasharray="2 8"/>
                    {{-- thân máy --}}
                    <rect x="14" y="14" width="332" height="460" rx="22" fill="#16181a" stroke="#2a2d30" stroke-width="2"/>
                    <rect x="22" y="22" width="316" height="444" rx="16" fill="url(#nx-dots)"/>
                    <rect x="150" y="30" width="60" height="6" rx="3" fill="#2a2d30"/>
                    {{-- màn hình --}}
                    <rect x="34" y="54" width="292" height="308" rx="9" fill="#0a0b0c" stroke="#2a2d30" stroke-width="2"/>
                    <g clip-path="url(#nx-screen)" font-family="'JetBrains Mono', ui-monospace, monospace">
                        <rect x="38" y="58" width="284" height="34" fill="#16181a"/>
                        <text x="52" y="80" fill="#e9e6df" font-size="12" font-weight="700" letter-spacing="1.2">MÁY ĐỌC LỖI XE</text>
                        <rect x="244" y="67" width="66" height="17" rx="3" fill="none" stroke="#f2a516"/>
                        <text x="277" y="79.5" fill="#f2a516" font-size="9.5" font-weight="700" text-anchor="middle" letter-spacing=".6">MINH HỌA</text>
                        <text x="52" y="118" fill="#9a978f" font-size="10" letter-spacing="1">BIỂN SỐ</text>
                        <rect x="118" y="104" width="94" height="21" rx="3" fill="#e9e6df"/>
                        <text x="165" y="119" fill="#121212" font-size="11.5" font-weight="700" text-anchor="middle" letter-spacing=".8">51K-123.45</text>
                        <line x1="52" y1="138" x2="308" y2="138" stroke="#2a2d30"/>
                        @foreach ($scanRows as $i => [$label, $state])
                            @php($y = 162 + $i * 26)
                            <text x="52" y="{{ $y }}" fill="#e9e6df" font-size="11.5" font-family="'Space Grotesk', 'Be Vietnam Pro', sans-serif">{{ $label }}</text>
                            <rect x="170" y="{{ $y - 8 }}" width="80" height="6" rx="1" fill="#1f2225"/>
                            <rect x="170" y="{{ $y - 8 }}" width="{{ $state === 'OK' ? 80 : 46 }}" height="6" rx="1" fill="{{ $state === 'OK' ? '#5f5d58' : '#f2a516' }}"/>
                            <text x="308" y="{{ $y }}" fill="{{ $state === 'OK' ? '#9a978f' : '#f2a516' }}" font-size="9.5" font-weight="700" text-anchor="end">{{ $state }}</text>
                        @endforeach
                        <line x1="52" y1="290" x2="308" y2="290" stroke="#2a2d30"/>
                        <polyline points="52,330 72,330 80,312 88,344 96,322 104,330 140,330 148,306 156,348 164,318 172,330 214,330 222,314 230,342 238,326 246,330 308,330" fill="none" stroke="#5f5d58" stroke-width="1.5" stroke-linejoin="round"/>
                        <text x="52" y="306" fill="#9a978f" font-size="9" letter-spacing="1">TÍN HIỆU CẢM BIẾN</text>
                        <rect class="nx-scan-beam" x="38" y="58" width="3" height="300" fill="#f2a516" opacity=".55"/>
                    </g>
                    {{-- phím bấm --}}
                    <g fill="none" stroke="#2a2d30" stroke-width="2">
                        <circle cx="180" cy="414" r="34" fill="#121416"/>
                        <circle cx="180" cy="414" r="13" fill="#1d2023"/>
                        <rect x="56" y="398" width="58" height="32" rx="8" fill="#121416"/>
                        <rect x="246" y="398" width="58" height="32" rx="8" fill="#121416"/>
                    </g>
                    <path d="M180 386 l5 7 h-10z M180 442 l5 -7 h-10z M152 414 l7 5 v-10z M208 414 l-7 5 v-10z" fill="#5f5d58"/>
                    <circle cx="180" cy="414" r="4" fill="#f2a516"/>
                    <text x="85" y="418.5" fill="#9a978f" font-size="10" font-weight="700" text-anchor="middle" font-family="'JetBrains Mono', ui-monospace, monospace" letter-spacing="1">QUÉT</text>
                    <text x="275" y="418.5" fill="#9a978f" font-size="10" font-weight="700" text-anchor="middle" font-family="'JetBrains Mono', ui-monospace, monospace" letter-spacing="1">LƯU</text>
                    {{-- giắc OBD --}}
                    <path d="M240 522 h46 l-6 16 h-34z" fill="#1d2023" stroke="#2a2d30" stroke-width="2"/>
                </svg>
                <figcaption><span class="nx-tag-mini">Minh họa</span> Kiểm tra bằng máy đọc lỗi trước khi báo giá: hạng mục cần sửa được ghi rõ, phần còn tốt được giữ nguyên.</figcaption>
            </figure>
        </div>
    </section>

    {{-- ============ Dải ảnh xưởng ============ --}}
    <div class="nx-band">
        <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
        <div class="wrap"><p class="nx-band-text"><span aria-hidden="true">//</span> Mỗi xe một lệnh sửa chữa. Mỗi khoản tiền một dòng rõ ràng.</p></div>
    </div>

    {{-- ============ Quy trình: đường thời gian ngang ============ --}}
    @include('public.partials.demo-flow')

    <section class="nx-section nx-process" aria-labelledby="nx-process-title">
        <div class="wrap">
            <header class="nx-head">
                <p class="nx-kicker">Quy trình</p>
                <h2 id="nx-process-title">Ba bước đặt lịch</h2>
                <p>Lịch bạn gửi chỉ là yêu cầu. Giờ hẹn chính thức được chốt khi gara gọi lại.</p>
            </header>
            <ol class="nx-timeline">
                <li class="reveal">
                    <span class="nx-node" aria-hidden="true"></span>
                    <span class="nx-step">Bước 01</span>
                    <h3>Gửi yêu cầu</h3>
                    <p>Điền họ tên, số điện thoại, biển số và giờ bạn muốn mang xe đến.</p>
                </li>
                <li class="reveal">
                    <span class="nx-node" aria-hidden="true"></span>
                    <span class="nx-step">Bước 02</span>
                    <h3>Gara gọi xác nhận</h3>
                    <p>Gara gọi lại để chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</p>
                </li>
                <li class="reveal">
                    <span class="nx-node" aria-hidden="true"></span>
                    <span class="nx-step">Bước 03</span>
                    <h3>Mang xe đến</h3>
                    <p>Đến đúng giờ đã hẹn, xe được tiếp nhận và kiểm tra theo yêu cầu.</p>
                </li>
            </ol>
            <a class="btn btn-primary btn-lg nx-process-cta" href="{{ $book }}">Bắt đầu đặt lịch <span class="arrow" aria-hidden="true">→</span></a>
        </div>
    </section>

    {{-- ============ Đánh giá: thẻ dạng nhật ký ============ --}}
    @if ($site['reviews'])
    <section class="nx-section nx-reviews" id="danh-gia">
        <div class="wrap">
            <header class="nx-head">
                <p class="nx-kicker">Khách hàng nói</p>
                <h2>{{ $site['reviews_title'] }}</h2>
                @isset($site['stats']['Điểm đánh giá'])<p class="nx-score"><b>{{ $site['stats']['Điểm đánh giá'] }}</b> điểm trung bình</p>@endisset
            </header>
            <div class="nx-logs">
                @foreach ($site['reviews'] as $review)
                    <figure class="nx-log reveal">
                        <div class="nx-log-head" aria-hidden="true">
                            <span>Nhận xét {{ $pad($loop->iteration) }}</span>
                            <span class="nx-log-svc">{{ $review['service'] }}</span>
                        </div>
                        <blockquote><p>{{ $review['quote'] }}</p></blockquote>
                        <figcaption><b>{{ $review['name'] }}</b><span>{{ $review['car'] }} · {{ $review['service'] }}</span></figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- ============ Liên hệ: bảng tối viền hổ phách ============ --}}
    @if ($site['has_contact'])
    <section class="nx-section nx-reach" id="lien-he">
        <div class="wrap">
            <div class="nx-reach-panel">
                <div class="nx-reach-copy">
                    <p class="nx-kicker">Liên hệ</p>
                    <h2>Ghé {{ $garage['name'] }} hoặc đặt lịch trước</h2>
                    <a class="btn btn-primary btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                </div>
                @include('public.partials.contact-info')
            </div>
        </div>
    </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Trượt nhẹ khi cuộn tới (nội dung luôn hiện; tắt khi người dùng chọn giảm chuyển động).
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
