{{--
    Mẫu "Hành trình" (journey): kể chuyện theo cuộn trang. Năm hồi toàn màn hình (bình minh → nhận xe → báo giá →
    trong xưởng → về nhà), xen giữa là bảng dịch vụ, cam kết, đánh giá, liên hệ.
    Tranh là SVG tự vẽ trong scenes/. Script cuối trang chỉ ghi biến --p (0 → 1) cho từng hồi, chuyển động nằm ở CSS.
    Tắt JavaScript hoặc bật "giảm chuyển động": các hồi thành trang tĩnh, vẫn đọc đủ nội dung.
--}}
@php
    $demoLinks = config('garage.preview') ? [
        'quote' => route('journey.demo', 'quote'),
        'status' => route('journey.demo', 'status'),
    ] : null;
    $serviceDetails = [
        'maintenance' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        'repair' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        'bodywork' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
    ];
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
    $site = \App\Support\Showroom::data();
    if ($site['sample']) {
        $site['address'] = $site['hours'] = '';
        $site['has_contact'] = $site['phone'] || $site['zalo'] || $site['maps'];
        $site['stats'] = array_intersect_key($site['stats'], ['Hãng xe phục vụ' => true]);
    }
    $book = route('public.booking.create');

    $before = [
        ['id' => 'binh-minh', 'no' => '00', 'act' => 'Lên đường', 'rail' => 'Lên đường', 'scene' => 'dawn', 'focus' => .64,
            'title' => 'Đưa xe đến,<br>an tâm về',
            'desc' => 'Chiếc xe nào vào '.$garage['name'].' cũng đi đủ một hành trình: hẹn giờ, nhận xe, báo giá, sửa chữa, rồi mới trở lại con đường quen.',
            'bridge' => 'Xe rẽ vào cổng gara…'],
        ['id' => 'nhan-xe', 'no' => '01', 'act' => 'Hồi I · Nhận xe', 'rail' => 'Nhận xe', 'scene' => 'arrive', 'focus' => .69,
            'title' => 'Hẹn trước,<br>đến có người đón',
            'desc' => 'Bạn gửi giờ muốn đến, gara gọi lại chốt lịch. Xe tới nơi, cố vấn đi một vòng cùng bạn, nghe xe đang gặp chuyện gì rồi ghi vào phiếu.',
            'bridge' => 'Kiểm tra xong, gara gửi báo giá…'],
        ['id' => 'bao-gia', 'no' => '02', 'act' => 'Hồi II · Báo giá', 'rail' => 'Báo giá', 'scene' => 'quote', 'focus' => .69,
            'title' => 'Xem từng khoản,<br>ưng mới làm',
            'desc' => 'Báo giá tới điện thoại, tiền công và phụ tùng ghi riêng. Bạn cứ uống hết chén trà rồi hãy bấm đồng ý, hoặc từ chối.',
            'bridge' => 'Xe của bạn cần làm gì?'],
    ];
    $workshop = ['id' => 'trong-xuong', 'no' => '03', 'act' => 'Hồi III · Trong xưởng', 'rail' => 'Trong xưởng', 'scene' => 'workshop', 'focus' => .71, 'dark' => true,
        'title' => 'Xe lên cầu,<br>bạn vẫn thấy',
        'desc' => 'Đường link theo dõi cho biết xe đang ở bước nào. Không phải gọi hỏi, cũng không phải ngồi chờ ở xưởng.',
        'bridge' => 'Những điều gara giữ khi làm nghề…'];
    $homeward = ['id' => 've-nha', 'no' => '04', 'act' => 'Hồi IV · Về nhà', 'rail' => 'Về nhà', 'scene' => 'dusk', 'focus' => .7, 'dark' => true,
        'title' => 'Xe khỏe,<br>về kịp bữa cơm',
        'desc' => 'Nhận lại xe cùng danh sách những việc đã làm. Lần sau ghé, gara tra theo biển số là biết xe từng sửa gì, sắp đến hạn hạng mục nào.',
        'bridge' => $site['reviews'] ? 'Nghe khách kể lại…' : 'Hẹn bạn một ngày gần…'];

    $rail = collect($before)->push(['id' => 'dich-vu', 'rail' => 'Dịch vụ', 'minor' => true], $workshop, ['id' => 'vi-sao', 'rail' => 'Cam kết', 'minor' => true], $homeward);
    if ($site['reviews']) {
        $rail->push(['id' => 'danh-gia', 'rail' => 'Đánh giá', 'minor' => true]);
    }
    if ($site['has_contact']) {
        $rail->push(['id' => 'lien-he', 'rail' => 'Liên hệ', 'minor' => true]);
    }

    $promises = [
        ['Báo trước, làm sau', 'Hạng mục nào bạn chưa duyệt thì chưa làm. Phát sinh thêm, gara hỏi lại.'],
        ['Tách công, tách phụ tùng', 'Từng dòng trong báo giá nói rõ tiền công bao nhiêu, phụ tùng bao nhiêu.'],
        ['Nhớ xe theo biển số', 'Lịch sử sửa chữa được lưu lại, bạn không phải kể từ đầu mỗi lần ghé.'],
    ];
    if (isset($site['stats']['Bảo hành'])) {
        $promises[] = ['Bảo hành '.$site['stats']['Bảo hành'], 'Phiếu ghi rõ từng hạng mục và điều kiện. Mất phiếu, gara vẫn tra lại được.'];
    }
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }}: bảo dưỡng định kỳ, sửa chữa gầm – máy – điện và đồng sơn. Đặt lịch trực tuyến, gara gọi lại xác nhận giờ hẹn.">
    <link rel="canonical" href="{{ url('/') }}">
    <script>if (!matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('hv-motion');</script>
</head>
<body class="home hv">
{{-- Màu chuyển dùng chung cho các cảnh --}}
<svg class="hv-defs" width="0" height="0" aria-hidden="true">
    <defs>
        <linearGradient id="hv-dawn" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3ead8"/><stop offset=".3" stop-color="#f6dfb9"/><stop offset=".6" stop-color="#eeb988"/></linearGradient>
        <linearGradient id="hv-morning" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e3e6d6"/><stop offset=".6" stop-color="#f6ead0"/></linearGradient>
        <linearGradient id="hv-noon" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f5e8cb"/><stop offset=".7" stop-color="#f0d9a6"/></linearGradient>
        <linearGradient id="hv-dusk" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2b2734"/><stop offset=".35" stop-color="#5a3f4b"/><stop offset=".6" stop-color="#c26f4c"/><stop offset=".72" stop-color="#e8a45c"/></linearGradient>
        <radialGradient id="hv-glow"><stop offset="0" stop-color="#fdeec4"/><stop offset="1" stop-color="#fdeec4" stop-opacity="0"/></radialGradient>
        <radialGradient id="hv-moon"><stop offset="0" stop-color="#fbeccb" stop-opacity=".5"/><stop offset="1" stop-color="#fbeccb" stop-opacity="0"/></radialGradient>
        <radialGradient id="hv-home"><stop offset="0" stop-color="#f7c566" stop-opacity=".5"/><stop offset="1" stop-color="#f7c566" stop-opacity="0"/></radialGradient>
        <linearGradient id="hv-bay" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3c97c" stop-opacity=".45"/><stop offset="1" stop-color="#f3c97c" stop-opacity="0"/></linearGradient>
        <linearGradient id="hv-lamp" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe2a0" stop-opacity=".34"/><stop offset="1" stop-color="#ffe2a0" stop-opacity="0"/></linearGradient>
        <linearGradient id="hv-beam" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffe9b0" stop-opacity=".75"/><stop offset="1" stop-color="#ffe9b0" stop-opacity="0"/></linearGradient>
    </defs>
</svg>
@include('public.partials.header')
<nav class="hv-rail" aria-label="Hành trình">
    <span class="hv-rail-fill" aria-hidden="true"></span>
    <ol>
        @foreach ($rail as $stop)
            <li @class(['is-minor' => $stop['minor'] ?? false])><a href="#{{ $stop['id'] }}"><span>{{ $stop['rail'] }}</span></a></li>
        @endforeach
    </ol>
</nav>
<main>
    @foreach ($before as $ch)
        @include('public.themes.journey.chapter')
    @endforeach

    {{-- ============ Dịch vụ ============ --}}
    <section class="hv-sec hv-services" id="dich-vu">
        @include('public.themes.journey.edge')
        <div class="wrap hv-services-in">
            <header class="hv-head">
                <p class="hv-kicker">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
                <h2>Mỗi chiếc xe,<br>một câu chuyện</h2>
                <p>@if ($site['sample'])Giá mẫu chưa gồm VAT. Gói Toyota Vios gồm dầu, lọc và công thay. Giá thay đổi theo dòng xe và phụ tùng. @endif Chi phí cụ thể được báo trước và chỉ làm khi bạn đồng ý. Chưa rõ xe bị gì, cứ chọn mục gần nhất, gara gọi lại hỏi thêm.</p>
            </header>
            <ol class="hv-list">
                @foreach ($garage['public_services'] as $key => $name)
                    @php($item = $site['services'][$key])
                    <li class="hv-item">
                        <div class="hv-item-main">
                            <h3>{{ $name }}</h3>
                            <p>{{ $serviceDetails[$key] ?? '' }}</p>
                            <p class="hv-tasks">{{ implode(' · ', $item['items']) }}</p>
                        </div>
                        <div class="hv-item-side">
                            @if (filled($item['price']))<p class="hv-price">Từ {{ $item['price'] }}</p>@endif
                            @if (filled($item['duration']))<p class="hv-time">Dự kiến {{ $item['duration'] }}</p>@endif
                            <a class="btn btn-light" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span class="arrow" aria-hidden="true">→</span></a>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @include('public.themes.journey.chapter', ['ch' => $workshop])

    {{-- ============ Cam kết ============ --}}
    <section class="hv-sec hv-why" id="vi-sao">
        @include('public.themes.journey.edge')
        <div class="wrap hv-why-in">
            <figure class="hv-photo">
                <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
            </figure>
            <div>
                <p class="hv-kicker">Vì sao chọn {{ $garage['name'] }}</p>
                <h2>Nghề sửa xe,<br>giữ chữ tín trước</h2>
                <dl class="hv-promises">
                    @foreach ($promises as [$title, $text])
                        <div><dt>{{ $title }}</dt><dd>{{ $text }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </div>
        @if ($site['stats'])
            <dl class="wrap hv-stats" aria-label="Số liệu">
                @foreach ($site['stats'] as $label => $value)
                    <div @class(['is-long' => mb_strlen($value) > 14])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
        @include('public.partials.demo-flow')
    </section>

    @include('public.themes.journey.chapter', ['ch' => $homeward])

    {{-- ============ Đánh giá ============ --}}
    @if ($site['reviews'])
        <section class="hv-sec hv-reviews" id="danh-gia">
            @include('public.themes.journey.edge')
            <div class="wrap">
                <p class="hv-kicker">Khách kể lại</p>
                <h2>{{ $site['reviews_title'] }}</h2>
                <div class="hv-quotes">
                    @foreach ($site['reviews'] as $review)
                        <figure>
                            <blockquote><p>“{{ $review['quote'] }}”</p></blockquote>
                            <figcaption><b>{{ $review['name'] }}</b><span>{{ $review['car'] }} · {{ $review['service'] }}</span></figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ============ Liên hệ ============ --}}
    @if ($site['has_contact'])
        <section class="hv-sec hv-reach" id="lien-he">
            @include('public.themes.journey.edge')
            <div class="wrap hv-reach-in">
                <div>
                    <p class="hv-kicker">Liên hệ</p>
                    <h2>Hành trình tới,<br>hẹn bạn hôm nào?</h2>
                    <a class="btn btn-light btn-lg" href="{{ $book }}">Đặt lịch ngay <span class="arrow" aria-hidden="true">→</span></a>
                </div>
                @include('public.partials.contact-info')
            </div>
        </section>
    @endif
</main>
@include('public.partials.footer')
<script>
    // Ghi tiến độ cuộn (--p từ 0 đến 1) cho từng hồi và cập nhật thanh mốc bên trái. Chỉ chạy khi có cuộn.
    (function () {
        const root = document.documentElement;
        const motion = root.classList.contains('hv-motion');
        const chapters = [...document.querySelectorAll('[data-hv-chapter]')].map((el) => ({
            el, p: null, steps: [...el.querySelectorAll('[data-hv-at]')],
        }));
        const rail = document.querySelector('.hv-rail');
        const stops = [...rail.querySelectorAll('a')].map((a) => ({ a, el: document.querySelector(a.getAttribute('href')) }));
        const clamp = (v) => Math.min(1, Math.max(0, v));
        let ticking = false;
        let active = null;

        function frame() {
            ticking = false;
            const vh = innerHeight;
            let again = false;
            if (motion) {
                chapters.forEach((c) => {
                    const r = c.el.getBoundingClientRect();
                    const near = r.bottom > -vh * .2 && r.top < vh * 1.2;
                    c.el.classList.toggle('is-live', near);
                    if (!near) return;
                    const lead = vh * .4; // bắt đầu chuyển động khi hồi vừa vào màn hình
                    const goal = clamp((lead - r.top) / (r.height - vh + lead));
                    c.p = c.p === null ? goal : c.p + (goal - c.p) * .16; // đuổi theo cho mượt
                    if (Math.abs(goal - c.p) < .0008) c.p = goal; else again = true;
                    c.el.style.setProperty('--p', c.p.toFixed(4));
                    c.steps.forEach((s) => s.classList.toggle('is-on', c.p >= +s.dataset.hvAt));
                });
            }
            let now = 0;
            stops.forEach((s, i) => { if (s.el.getBoundingClientRect().top <= vh * .5) now = i; });
            if (now !== active) {
                active = now;
                stops.forEach((s, i) => {
                    s.a.classList.toggle('is-past', i <= now);
                    if (i === now) s.a.setAttribute('aria-current', 'true'); else s.a.removeAttribute('aria-current');
                });
                rail.classList.toggle('on-dark', !!stops[now].el.closest('.is-dark, .hv-services, .hv-reach'));
                rail.classList.toggle('in-chapter', stops[now].el.hasAttribute('data-hv-chapter'));
            }
            root.style.setProperty('--trip', clamp(scrollY / Math.max(1, root.scrollHeight - vh)).toFixed(4));
            if (again) ask();
        }
        function ask() { if (!ticking) { ticking = true; requestAnimationFrame(frame); } }
        addEventListener('scroll', ask, { passive: true });
        addEventListener('resize', ask);
        frame();
    })();
</script>
</body>
</html>
