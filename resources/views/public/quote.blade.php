@php
    $site = \App\Support\Showroom::data();
    if ($journeyDemo ?? false) {
        $site['address'] = '';
    }
    $tz = $garage['timezone'] ?? 'Asia/Ho_Chi_Minh';
    $vehicle = $order->vehicle;
    $vehicleName = trim(implode(' ', array_filter([$vehicle?->brand, $vehicle?->model, $vehicle?->year])));
    $approved = $order->items->where('is_approved', true);
    $groups = [
        'Phụ tùng' => $approved->filter(fn ($item) => $item->item_type === \App\Enums\WorkOrderItemType::Part),
        'Tiền công & dịch vụ' => $approved->reject(fn ($item) => $item->item_type === \App\Enums\WorkOrderItemType::Part),
    ];
    $qty = fn ($q) => str_contains((string) $q, '.') ? rtrim(rtrim((string) $q, '0'), '.') : (string) $q;
    $canDecide = empty($journeyDemo) && $order->status->value === 'quoted' && ! $order->quote_rejected_at;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#faf6ef">
    <meta name="robots" content="noindex">
    <title>Báo giá {{ $order->code }} — {{ $garage['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;0,700;0,800;1,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/customer-portal.css') }}?v={{ @filemtime(public_path('css/customer-portal.css')) }}">
</head>
<body>
@php($presenting = \App\Support\PublicTheme::presenting())
@if ($journeyDemo ?? false)
    <div class="sample-notice">Toyota Vios · Bản minh họa chỉ xem · <a href="{{ route('journey.demo', 'status') }}">Theo dõi xe</a></div>
@elseif ($site['sample'] && ! $presenting)
    <div class="sample-notice">Bản demo · Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</div>
@endif
<header class="cp-top">
    <div class="cp-col">
        <span class="wordmark-box">{{ $garage['name'] }}</span>
        <span class="cp-doc">Báo giá<br>điện tử</span>
    </div>
</header>

<main class="cp-col">
    <section class="cp-head reveal" aria-labelledby="quote-title">
        <p class="eyebrow">Báo giá sửa chữa</p>
        <h1 id="quote-title">Xin chào{{ $vehicle?->customer?->name ? ' '.$vehicle->customer->name : '' }},
            <span class="num">{{ $order->code }}</span>
        </h1>
        <div class="cp-vehicle">
            @if ($vehicle?->license_plate)
                <span class="plate" aria-label="Biển số {{ $vehicle->license_plate }}">{{ $vehicle->license_plate }}</span>
            @endif
            <p>
                @if ($vehicleName){{ $vehicleName }}@endif
                <small>Trạng thái · {{ $order->status->getLabel() }}</small>
            </p>
        </div>
        @if ($site['address'] || $site['phone'])
            <p class="cp-contact">{{ implode(' · ', array_filter([$site['address'], $site['phone']])) }}</p>
        @endif
    </section>

    @if (session('success'))
        <p class="flash flash-ok reveal" role="status">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('success') }}</span>
        </p>
    @endif
    @if (session('error'))
        <p class="flash flash-err reveal" role="alert">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 17h.01"/></svg>
            <span>{{ session('error') }}</span>
        </p>
    @endif

    <section class="sheet receipt reveal" aria-label="Chi tiết báo giá">
        @foreach ($groups as $label => $items)
            @continue($items->isEmpty())
            <div class="receipt-group">
                <h2><span>{{ $label }}</span><span class="num">{{ $money($items->sum(fn ($i) => (float) $i->subtotal)) }}</span></h2>
                <ul class="lines">
                    @foreach ($items as $item)
                        <li>
                            <span class="name">{{ $item->demoName ?? $item->catalogName() }}</span>
                            <span class="qty num">SL {{ $qty($item->quantity) }}@if ((float) $item->unit_price > 0) × {{ $money($item->unit_price) }}@endif</span>
                            <span class="amt">{{ $money($item->subtotal) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
        @if ($approved->isEmpty())
            <div class="receipt-group"><p class="empty">Báo giá chưa có hạng mục nào.</p></div>
        @endif
        <div class="total">
            <span class="label">Tổng thanh toán</span>
            <span class="vat">Đã gồm VAT {{ $order->vat_rate }}%</span>
            <span class="value">{{ $money($order->final_amount) }}</span>
        </div>
        <div class="receipt-meta">
            <span>Lập lúc {{ $order->created_at?->timezone($tz)->format('H:i · d/m/Y') }}</span>
            @if ($order->promised_at)
                <span>Hẹn trả xe {{ $order->promised_at->timezone($tz)->format('H:i · d/m/Y') }}</span>
            @endif
        </div>
    </section>

    @if ($canDecide)
        <section class="decide reveal" aria-label="Quyết định của quý khách">
            <p class="decide-note">Bấm đồng ý, gara sẽ bắt đầu sửa theo đúng các hạng mục ở trên. Phát sinh thêm sẽ được báo lại để quý khách duyệt.</p>
            <details class="reject">
                <summary>Chưa đồng ý? Từ chối hoặc yêu cầu chỉnh sửa</summary>
                <form method="post" action="{{ route('public.quote.reject', $token) }}">
                    @csrf
                    <label class="field-label" for="reason">Lý do (không bắt buộc)</label>
                    <textarea id="reason" name="reason" placeholder="Ví dụ: chỉ làm phần phanh trước, phần còn lại để lần sau"></textarea>
                    <button class="btn btn-ghost" type="submit">Từ chối báo giá</button>
                </form>
            </details>
        </section>
        <div class="approve-bar">
            <form method="post" action="{{ route('public.quote.approve', $token) }}">
                @csrf
                <span class="sum"><small>Tổng thanh toán</small><strong>{{ $money($order->final_amount) }}</strong></span>
                <button class="btn btn-primary" type="submit">Đồng ý sửa chữa <span class="arrow" aria-hidden="true">→</span></button>
            </form>
        </div>
    @endif
</main>

<footer class="cp-foot">
    <div class="cp-col">
        <span>{{ $garage['name'] }} · Báo giá {{ $order->code }}</span>
        <span>Đường link này chỉ dành cho chủ xe.</span>
    </div>
    @if ($presenting)
        <p class="cp-col sample-footnote">Dữ liệu minh họa của bản giới thiệu.</p>
    @endif
</footer>
</body>
</html>
