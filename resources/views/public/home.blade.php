@php
    $serviceDetails = [
        'maintenance' => [
            'desc' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        ],
        'repair' => [
            'desc' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        ],
        'bodywork' => [
            'desc' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
        ],
    ];
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
    $site = \App\Support\Showroom::data();
    $book = route('public.booking.create');
    $icons = [
        'maintenance' => 'M12 2C10 6 5 11 5 15a7 7 0 0 0 14 0c0-4-5-9-7-13ZM9 15q0 3 3 3',
        'repair' => 'M21 3l-5 5-3-3 3-4A6 6 0 0 0 9 9L2 16a3 3 0 0 0 4 4l8-8a6 6 0 0 0 7-9Z',
        'bodywork' => 'M3 4h14v7H3zM17 7h4v7h-9v7H9v-7h3',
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
<body>
@include('public.partials.header')
<main>
    <section class="wrap cover">
        <div>
            <p class="eyebrow">{{ $garageTitle }}</p>
            <h1>Chăm xe theo<br><em>lịch của bạn.</em></h1>
            <p class="hero-lead">Chọn giờ bảo dưỡng, sửa chữa hoặc đồng sơn. Gara gọi lại để chốt lịch trước khi bạn đến.</p>
            <div class="actions">
                <a class="btn btn-primary" href="{{ $book }}">Đặt lịch ngay →</a>
                <a class="btn btn-ghost" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }}</a>
                @if ($site['phone'])
                    <a class="btn btn-ghost" href="tel:{{ preg_replace('/[^+0-9]/', '', $site['phone']) }}">Gọi {{ $site['phone'] }}</a>
                @endif
            </div>
            <p class="assure">Không cần tài khoản · Duyệt báo giá trực tuyến
                @isset($site['stats']['Bảo hành'])<br>Bảo hành · {{ $site['stats']['Bảo hành'] }}@endisset
            </p>
            @if ($site['address'])<strong>{{ $site['address'] }}</strong>@endif
        </div>
        <figure>
            <img src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
            @if ($site['hours'] || isset($site['stats']['Điểm đánh giá']))
                <figcaption>
                    @if ($site['hours'])Giờ mở cửa <b>{{ $site['hours'] }}</b>@endif
                    @isset($site['stats']['Điểm đánh giá'])<span>Đánh giá · {{ $site['stats']['Điểm đánh giá'] }}</span>@endisset
                </figcaption>
            @endif
        </figure>
    </section>
    @if ($site['stats'])
    <div class="proof">
        <dl class="wrap">
            @foreach ($site['stats'] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </div>
    @endif
    <section class="wrap section" id="dich-vu">
        <p class="eyebrow">{{ $site['has_prices'] ? 'Dịch vụ & giá tham khảo' : 'Dịch vụ' }}</p>
        <h2>Xe của bạn cần gì?</h2>
        <div class="cards">
            @foreach ($garage['public_services'] as $key => $name)
                @php($item = $site['services'][$key])
                <article>
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="{{ $icons[$key] }}"/></svg>
                    <h3>{{ $name }}</h3>
                    <p>{{ $serviceDetails[$key]['desc'] }}</p>
                    <ul>@foreach ($item['items'] as $task)<li>{{ $task }}</li>@endforeach</ul>
                    @if (filled($item['duration']))<small>Dự kiến · {{ $item['duration'] }}</small>@endif
                    @if (filled($item['price']))<b>Từ {{ $item['price'] }}</b>@endif
                    <a class="btn btn-primary" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span>→</a>
                </article>
            @endforeach
        </div>
    </section>
    <section class="wrap reasons" id="vi-sao">
        <img loading="lazy" src="{{ asset($site['team']) }}" alt="Cận cảnh thao tác bảo dưỡng động cơ" width="900" height="600">
        <div>
            <h2>Vì sao chọn {{ $garage['name'] }}?</h2>
            <h3>Chủ động giờ đến</h3><p>Gửi khung giờ thuận tiện và chốt lại với gara qua điện thoại.</p>
            <h3>Xem từng khoản trước khi duyệt</h3><p>Qua liên kết báo giá, bạn có thể xem tiền công và phụ tùng, đồng ý hoặc từ chối.</p>
            <h3>Theo dõi sau sửa chữa</h3><p>Gara có thể tra cứu lịch sử theo biển số.</p>
            @isset($site['stats']['Bảo hành'])
                <h3>Bảo hành</h3><p>{{ $site['stats']['Bảo hành'] }}</p>
            @endisset
        </div>
    </section>
        {{-- Quy trình đặt lịch --}}
        <section class="section steps" aria-labelledby="quy-trinh-title">
            <div class="wrap">
                <div class="section-head">
                    <h2 id="quy-trinh-title">Ba bước đặt lịch</h2>
                    <p>Lịch bạn gửi chỉ là yêu cầu. Giờ hẹn chính thức được chốt khi gara gọi lại.</p>
                </div>
                <ol class="step-list">
                    <li class="step"><svg width="28" height="28" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.6"><path d="M2 4h20v16H2zM2 5l10 8L22 5"/></svg>
                        <h3>Gửi yêu cầu</h3>
                        <p>Điền họ tên, số điện thoại, biển số và giờ bạn muốn mang xe đến.</p>
                    </li>
                    <li class="step"><svg width="28" height="28" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.6"><path d="M3 3h5l2 5-3 2q2 5 7 7l2-3 5 2v5Q3 21 3 3Z"/></svg>
                        <h3>Gara gọi xác nhận</h3>
                        <p>Gara gọi lại để chốt giờ hẹn và hỏi thêm về tình trạng xe nếu cần.</p>
                    </li>
                    <li class="step"><svg width="28" height="28" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.6"><path d="M3 18v-6l3-7h12l3 7v6zM4 11h16M6 15h3m6 0h3M5 18v3m14-3v3"/></svg>
                        <h3>Mang xe đến</h3>
                        <p>Đến đúng giờ đã hẹn, xe được tiếp nhận và kiểm tra theo yêu cầu.</p>
                    </li>
                </ol>
            </div>
        </section>
    @if ($site['reviews'])
    <section class="wrap section" id="danh-gia">
        <h2>{{ $site['sample'] ? 'Đánh giá mẫu' : 'Đánh giá của khách hàng' }}</h2>
        <div class="cards reviews">
            @foreach ($site['reviews'] as $review)
                <article>
                    <p>{{ $review['quote'] }}</p>
                    <b>{{ $review['name'] }}</b>
                    <small>{{ $review['car'] }} · {{ $review['service'] }}</small>
                </article>
            @endforeach
        </div>
    </section>
    @endif
    @if ($site['has_contact'])
    <section class="reach" id="lien-he">
        <div class="wrap"><div><h2>Liên hệ {{ $garage['name'] }}</h2><a class="btn" href="{{ $book }}">Đặt lịch ngay →</a></div>
            @include('public.partials.contact-info')
        </div>
    </section>
    @endif
</main>
@include('public.partials.footer')
</body>
</html>
