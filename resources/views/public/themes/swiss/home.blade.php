@php
    $serviceDetails = [
        'maintenance' => 'Thay dầu máy, lọc và kiểm tra các hạng mục theo mốc km hoặc thời gian sử dụng của xe.',
        'repair' => 'Kiểm tra, chẩn đoán và khắc phục hư hỏng ở hệ thống treo, phanh, động cơ và điện trên xe.',
        'bodywork' => 'Gò, hàn và sơn lại những vị trí trầy xước, móp méo trên thân vỏ xe.',
    ];
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
    $site = \App\Support\Showroom::data();
    $book = route('public.booking.create');
    $tel = $site['phone'] ? 'tel:'.preg_replace('/[^+0-9]/', '', $site['phone']) : null;
@endphp
<!doctype html>
<html lang="vi">
<head>
    @include('public.partials.head')
    <title>{{ $garageTitle }} | Bảo dưỡng và sửa chữa ô tô</title>
    <meta name="description" content="{{ $garageTitle }} nhận bảo dưỡng định kỳ, sửa chữa gầm, máy, điện và đồng sơn. Gửi yêu cầu đặt lịch trực tuyến để gara gọi lại xác nhận.">
    <link rel="canonical" href="{{ url('/') }}">
</head>
<body class="swiss-home">
@include('public.partials.header')
<main class="wrap swiss-main">
    <section class="swiss-hero swiss-grid" aria-labelledby="swiss-title">
        <p class="swiss-label swiss-brand">{{ $garageTitle }}</p>
        <h1 id="swiss-title">Bảo dưỡng, sửa chữa ô tô</h1>
        <p class="swiss-intro">Chọn dịch vụ và giờ mang xe đến. Gara gọi xác nhận lịch, gửi báo giá để bạn duyệt và cập nhật tiến độ đến khi bàn giao.</p>
        <div class="swiss-actions">
            <a class="btn btn-primary" href="{{ $book }}">Đặt lịch ngay <span aria-hidden="true">↗</span></a>
            <a class="btn btn-ghost" href="#dich-vu">{{ $site['has_prices'] ? 'Xem bảng giá' : 'Xem dịch vụ' }} <span aria-hidden="true">↓</span></a>
        </div>
        @if (filled($site['hero'] ?? null))
            <figure class="swiss-hero-photo">
                <img src="{{ asset($site['hero']) }}" alt="Kỹ thuật viên kiểm tra khoang máy ô tô" fetchpriority="high" width="1300" height="866">
                <figcaption>
                    <span class="swiss-label">Minh họa · Kiểm tra khoang máy</span>
                    @if ($site['hours'])
                        <span>{{ $site['hours'] }}</span>
                    @endif
                </figcaption>
            </figure>
        @endif
    </section>

    @if ($site['stats'])
        <dl class="swiss-stats swiss-grid" aria-label="Thông tin gara">
            @foreach ($site['stats'] as $label => $value)
                <div @class(['swiss-stat-long' => mb_strlen((string) $value) > 14])>
                    <dt class="swiss-label">{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <section class="swiss-section" id="dich-vu" aria-labelledby="swiss-services-title">
        <div class="swiss-section-head swiss-grid">
            <h2 id="swiss-services-title">{{ $site['has_prices'] ? 'Dịch vụ và giá tham khảo' : 'Danh mục dịch vụ' }}</h2>
            <p>Gara báo chi phí theo tình trạng xe và bắt đầu công việc sau khi bạn duyệt.</p>
        </div>
        <ol class="swiss-services" role="list">
            @foreach ($garage['public_services'] as $key => $name)
                @php($item = $site['services'][$key] ?? [])
                <li class="swiss-service swiss-grid">
                    <span class="swiss-index" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <div class="swiss-service-summary">
                        <h3>{{ $name }}</h3>
                        @isset($serviceDetails[$key])
                            <p>{{ $serviceDetails[$key] }}</p>
                        @endisset
                    </div>
                    @if (! empty($item['items']))
                        <ul class="swiss-tasks">
                            @foreach ($item['items'] as $task)
                                @if (filled($task))
                                    <li>{{ $task }}</li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                    <div class="swiss-service-book">
                        @if (filled($item['price'] ?? null))
                            <p class="swiss-price">Từ {{ $item['price'] }}</p>
                        @endif
                        @if (filled($item['duration'] ?? null))
                            <p>Dự kiến · {{ $item['duration'] }}</p>
                        @endif
                        <a class="btn btn-ghost" href="{{ route('public.booking.create', ['dich-vu' => $key]) }}">Đặt lịch <span class="sr-only">{{ $name }}</span><span aria-hidden="true">↗</span></a>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="swiss-section" id="vi-sao" aria-labelledby="swiss-why-title">
        <div class="swiss-section-head swiss-grid">
            <h2 id="swiss-why-title">Vì sao chọn {{ $garage['name'] }}?</h2>
        </div>
        <div class="swiss-benefits swiss-grid">
            <article>
                <h3>Hẹn giờ trước</h3>
                <p>Chọn khung giờ thuận tiện để gara gọi lại và sắp xếp tiếp nhận xe.</p>
            </article>
            <article>
                <h3>Duyệt từng khoản</h3>
                <p>Báo giá tách riêng tiền công và phụ tùng để bạn xem và duyệt trên điện thoại.</p>
            </article>
            <article>
                <h3>Theo dõi tiến độ</h3>
                <p>Xem xe đang ở bước nào qua liên kết theo dõi gara gửi cho bạn.</p>
            </article>
            <article>
                <h3>Lưu lịch sử xe</h3>
                <p>Gara tra cứu các hạng mục đã làm theo biển số khi xe quay lại.</p>
                @isset($site['stats']['Bảo hành'])
                    <p class="swiss-warranty">Bảo hành {{ $site['stats']['Bảo hành'] }}</p>
                @endisset
            </article>
        </div>
    </section>

    @include('public.partials.demo-flow')

    <section class="swiss-section swiss-process" aria-labelledby="swiss-process-title">
        <div class="swiss-section-head swiss-grid">
            <h2 id="swiss-process-title">Quy trình đặt lịch</h2>
        </div>
        <ol class="swiss-steps swiss-grid" role="list">
            <li>
                <span class="swiss-index" aria-hidden="true">01</span>
                <h3>Gửi yêu cầu</h3>
                <p>Điền thông tin liên hệ, biển số và thời gian bạn muốn mang xe đến.</p>
            </li>
            <li>
                <span class="swiss-index" aria-hidden="true">02</span>
                <h3>Xác nhận giờ hẹn</h3>
                <p>Gara gọi lại để chốt lịch và hỏi thêm về tình trạng xe nếu cần.</p>
            </li>
            <li>
                <span class="swiss-index" aria-hidden="true">03</span>
                <h3>Mang xe đến gara</h3>
                <p>Đến theo giờ đã hẹn để gara tiếp nhận và kiểm tra xe.</p>
            </li>
        </ol>
        <a class="btn btn-primary" href="{{ $book }}">Bắt đầu đặt lịch <span aria-hidden="true">↗</span></a>
    </section>

    @if ($site['reviews'])
        <section class="swiss-section" id="danh-gia" aria-labelledby="swiss-reviews-title">
            <div class="swiss-section-head swiss-grid">
                <h2 id="swiss-reviews-title">{{ $site['reviews_title'] }}</h2>
            </div>
            <div class="swiss-reviews">
                @foreach ($site['reviews'] as $review)
                    <figure class="swiss-review swiss-grid">
                        <blockquote><p>“{{ $review['quote'] }}”</p></blockquote>
                        <figcaption><strong>{{ $review['name'] }}</strong><span>{{ $review['car'] }} · {{ $review['service'] }}</span></figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if ($site['has_contact'])
        <section class="swiss-section swiss-contact swiss-grid" id="lien-he" aria-labelledby="swiss-contact-title">
            <div class="swiss-contact-intro">
                <h2 id="swiss-contact-title">Liên hệ gara</h2>
                <div class="swiss-actions">
                    <a class="btn btn-primary" href="{{ $book }}">Đặt lịch ngay <span aria-hidden="true">↗</span></a>
                    @if ($tel)
                        <a class="btn btn-ghost" href="{{ $tel }}">Gọi gara</a>
                    @endif
                </div>
            </div>
            @include('public.partials.contact-info')
        </section>
    @endif
</main>
@include('public.partials.footer')
</body>
</html>
