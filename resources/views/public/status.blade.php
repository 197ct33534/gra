@php
    $site = \App\Support\Showroom::data();
    if ($journeyDemo ?? false) {
        $site['address'] = '';
    }
    $tz = $garage['timezone'] ?? 'Asia/Ho_Chi_Minh';
    $vehicle = $order->vehicle;
    $vehicleName = \App\Models\Vehicle::nameOf($vehicle);
    $stepCount = count($timeline);
    $doneCount = collect($timeline)->where('done', true)->count();
    $onTrack = collect($timeline)->contains('current', true);
    $progress = $stepCount > 0 ? (int) round((($doneCount + 1) / $stepCount) * 100) : 0;
    $bodyLines = \App\Support\BodyInspection::summaryLines(is_array($order->body_inspection) ? $order->body_inspection : null);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#faf6ef">
    <meta name="robots" content="noindex">
    <title>Theo dõi {{ $order->code }} — {{ $garage['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;0,700;0,800;1,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/customer-portal.css') }}?v={{ @filemtime(public_path('css/customer-portal.css')) }}">
</head>
<body>
@php($presenting = \App\Support\PublicTheme::presenting())
@if ($journeyDemo ?? false)
    <div class="sample-notice">Toyota Vios · Bản minh họa chỉ xem · <a href="{{ route('journey.demo', 'quote') }}">Xem báo giá</a></div>
@elseif ($site['sample'] && ! $presenting)
    <div class="sample-notice">Bản demo · Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</div>
@endif
<header class="cp-top">
    <div class="cp-col">
        @include('public.partials.wordmark')
        <span class="cp-doc">Theo dõi<br>sửa chữa</span>
    </div>
</header>

<main class="cp-col">
    <section class="cp-head reveal" aria-labelledby="status-title">
        <p class="eyebrow">Theo dõi lệnh {{ $order->code }}</p>
        <h1 id="status-title" class="sr-only">Theo dõi lệnh {{ $order->code }}</h1>
        <div class="cp-vehicle">
            @if ($vehicle?->license_plate)
                <span class="plate" aria-label="Biển số {{ $vehicle->license_plate }}">{{ $vehicle->license_plate }}</span>
            @endif
            <p>
                {{ $order->customer?->name }}
                @if ($vehicleName)<small>{{ $vehicleName }}</small>@endif
            </p>
        </div>
        @if ($site['address'] || $site['phone'])
            <p class="cp-contact">{{ implode(' · ', array_filter([$site['address'], $site['phone']])) }}</p>
        @endif
    </section>

    <section class="status-hero reveal" aria-live="polite">
        <div>
            <p class="now">Xe của quý khách đang ở bước</p>
            <p class="state">{{ $order->status->getLabel() }}</p>
        </div>
        @if ($onTrack)
        <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}" aria-label="Tiến độ sửa chữa"><i style="width: {{ $progress }}%"></i></div>
        <p class="meter-label">Bước {{ min($doneCount + 1, $stepCount) }} / {{ $stepCount }}</p>
        @endif
        @if ($order->delivered_at)
            <div class="promise">
                <span>Đã giao xe lúc</span>
                <strong>{{ $order->delivered_at->timezone($tz)->format('H:i · d/m/Y') }}</strong>
            </div>
        @elseif ($order->promised_at)
            <div class="promise">
                <span>Hẹn trả xe</span>
                <strong>{{ $order->promised_at->timezone($tz)->format('H:i · d/m/Y') }}</strong>
            </div>
        @endif
    </section>

    @if ($order->status->value === 'quoted' && $order->quote_approval_token)
        <a class="btn btn-primary btn-block reveal" href="{{ url('/quote/'.$order->quote_approval_token) }}">Mở báo giá để duyệt <span class="arrow" aria-hidden="true">→</span></a>
    @endif

    <section class="sheet reveal" aria-labelledby="timeline-title">
        <h2 class="sheet-title" id="timeline-title">Tiến độ</h2>
        <ol class="timeline">
            @foreach ($timeline as $step)
                @php($state = $step['done'] || $order->delivered_at ? 'done' : ($step['current'] ? 'current' : 'todo'))
                <li class="{{ $state }}" @if ($step['current']) aria-current="step" @endif>
                    <span class="dot" aria-hidden="true">
                        @if ($state === 'done')
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        @endif
                    </span>
                    <span class="step">
                        <b>{{ $step['label'] }}</b>
                        <small>{{ ['done' => 'Đã xong', 'current' => $step['note'] ?? 'Đang thực hiện', 'todo' => 'Sắp tới'][$state] }}</small>
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    @if ($bodyLines !== [])
        <section class="sheet reveal" aria-labelledby="body-title">
            <h2 class="sheet-title" id="body-title">Hiện trạng thân vỏ đã ghi nhận</h2>
            <ul class="body-list">
                @foreach ($bodyLines as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($showMoney && $order->final_amount !== null)
        <section class="sheet money reveal">
            <span>{{ $order->delivered_at ? 'Tổng chi phí sửa chữa' : 'Tổng ước tính (tham khảo)' }}</span>
            <strong>{{ number_format((float) $order->final_amount, 0, ',', '.') }} đ</strong>
            @if ($split ?? null)
                <span>Bạn trả {{ number_format($split['customer'], 0, ',', '.') }} đ, bảo hiểm trả {{ number_format($split['insurance'], 0, ',', '.') }} đ</span>
            @endif
        </section>
    @endif

    @if ($order->delivered_at && $order->feedback_token && ! $order->feedback_at)
        <a class="btn btn-ghost btn-block reveal" href="{{ url('/feedback/'.$order->feedback_token) }}">Đánh giá trải nghiệm sửa chữa <span class="arrow" aria-hidden="true">→</span></a>
    @endif
</main>

<footer class="cp-foot">
    <div class="cp-col">
        <span>{{ $garage['name'] }} · Lệnh {{ $order->code }}</span>
        <span>Đường link này chỉ dành cho chủ xe.</span>
    </div>
    @if ($presenting)
        <p class="cp-col sample-footnote">Dữ liệu minh họa của bản giới thiệu.</p>
    @endif
</footer>
</body>
</html>
