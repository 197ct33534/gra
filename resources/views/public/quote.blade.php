@php
    $site = \App\Support\Showroom::data();
    $tz = $garage['timezone'] ?? 'Asia/Ho_Chi_Minh';
    $vehicle = $order->vehicle;
    $vehicleName = \App\Models\Vehicle::nameOf($vehicle);
    $approved = $order->items->where('is_approved', true);
    $groups = [
        'Phụ tùng' => $approved->filter(fn ($item) => $item->item_type === \App\Enums\WorkOrderItemType::Part),
        'Tiền công & dịch vụ' => $approved->reject(fn ($item) => $item->item_type === \App\Enums\WorkOrderItemType::Part),
    ];
    $qty = fn ($q) => str_contains((string) $q, '.') ? str_replace('.', ',', rtrim(rtrim((string) $q, '0'), '.')) : (string) $q;
    // Phát sinh gara vừa thêm khi đang sửa mà khách chưa chốt.
    $awaiting = fn ($item) => $order->status->stockIsCommitted() && ($item->revision_no ?? 1) > max(1, (int) ($order->approved_revision ?? 1));
    $presenting = \App\Support\PublicTheme::presenting();
    $pending = $order->status->value === 'quoted';
    $declined = !empty($order->quote_rejected_at) && in_array($order->status->value, ['diagnosing', 'quoted'], true);
    $canDecide = empty($journeyDemo) && $pending && !$declined && $approved->isNotEmpty();
    $confirmed = $order->status->value === 'customer_approved';
    $status = $declined ? 'Đã từ chối' : ($canDecide ? 'Chờ bạn xác nhận' : $order->status->getLabel());
    $sum = $money($order->final_amount);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#08182f">
    <meta name="robots" content="noindex">
    <title>Báo giá {{ $order->code }} — {{ $garage['name'] }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/garage-quote.css') }}?v={{ filemtime(public_path('css/garage-quote.css')) }}">
</head>
<body>
@if ($journeyDemo ?? false)
    <div class="sample-notice">Toyota Vios · Bản minh họa chỉ xem · <a href="{{ route('journey.demo', 'status') }}">Theo dõi xe</a></div>
@elseif ($site['sample'] && !$presenting)
    <div class="sample-notice">Bản demo · Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</div>
@endif
<header class="hero">
    <div class="wrap">
        <div class="brand-row">
            <div class="brand"><i aria-hidden="true"></i>{{ $garage['name'] }}</div>
            <span class="ref">{{ $order->code }}</span>
        </div>
        <div class="vehicle">
            <div class="vehicle-copy">
                <h1>Báo giá sửa chữa</h1>
                <p>{{ $vehicleName ?: 'Thông tin xe' }}</p>
                @if ($vehicle?->license_plate)
                    <span class="plate" aria-label="Biển số {{ $vehicle->license_plate }}">{{ $vehicle->license_plate }}</span>
                @endif
            </div>
            <img alt="" src="{{ asset('images/garage-sedan.webp') }}" width="980" height="480">
        </div>
    </div>
</header>
<main class="wrap">
    <section class="summary" aria-label="Thông tin báo giá">
        <div>
            <span>Xin chào{{ $order->customer?->name ? ' '.$order->customer->name : '' }}</span>
            <strong @class(['badge', 'waiting' => $canDecide, 'declined' => $declined, 'confirmed' => $confirmed])>{{ $status }}</strong>
        </div>
        <div class="summary-amount">
            <span>Tổng thanh toán</span>
            <strong>{{ $sum }}</strong>
        </div>
        @if ($split ?? null)
            <p>Trong đó bạn trả {{ $money($split['customer']) }}, bảo hiểm trả {{ $money($split['insurance']) }}</p>
        @endif
        @if ($confirmed && !empty($order->quote_approved_at))
            <p>Đã xác nhận lúc {{ $order->quote_approved_at->timezone($tz)->format('H:i · d/m/Y') }}</p>
        @endif
    </section>
    @if (session('success'))
        <p role="status" class="flash">{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p role="alert" class="flash">{{ session('error') }}</p>
    @endif
    @error('reason')
        <p role="alert" class="flash">{{ $message }}</p>
    @enderror
    <div class="content">
        <section aria-label="Chi tiết báo giá" class="receipt">
            @foreach ($groups as $label => $items)
                @continue($items->isEmpty())
                <div class="group">
                    <h2>
                        @if ($loop->first)
                            <x-heroicon-o-cube aria-hidden="true" />
                        @else
                            <x-heroicon-o-wrench-screwdriver aria-hidden="true" />
                        @endif
                        <span>{{ $label }}</span>
                        <strong>{{ $money($items->sum(fn ($i) => (float) $i->subtotal)) }}</strong>
                    </h2>
                    <ul>
                        @foreach ($items as $item)
                            <li>
                                <div>
                                    {{ $item->demoName ?? $item->catalogName() }}
                                    <small>SL {{ $qty($item->quantity) }}@if ((float) $item->unit_price > 0) × {{ $money($item->unit_price) }}@endif</small>
                                    @if ($awaiting($item))
                                        <small>{{ $item->revisionLabel() }} · chờ bạn đồng ý</small>
                                    @endif
                                    @if (($item->discount_amount ?? 0) > 0)
                                        <small>Đã giảm {{ $money($item->discount_amount) }}</small>
                                    @endif
                                </div>
                                <strong>{{ $money($item->subtotal) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            @if ($approved->isEmpty())
                <p class="empty">Báo giá chưa có hạng mục nào.</p>
            @endif
            @if (($order->discount_amount ?? 0) > 0)
                <div class="discount">Giảm giá <b>− {{ $money($order->discount_amount) }}</b></div>
            @endif
            <div class="total">
                <div>Tổng thanh toán<small>Đã gồm VAT {{ $order->vat_rate }}%</small></div>
                <strong>{{ $sum }}</strong>
            </div>
            @if ($split ?? null)
                <div class="discount">Bạn trả <b>{{ $money($split['customer']) }}</b></div>
                <div class="discount">Bảo hiểm trả (dự kiến) <b>{{ $money($split['insurance']) }}</b></div>
            @endif
        </section>
        <aside>
            <section class="timing">
                <div><x-heroicon-o-clock aria-hidden="true" /><span>Lập lúc</span><b>{{ $order->created_at?->timezone($tz)->format('H:i · d/m/Y') }}</b></div>
                @if ($order->promised_at)
                    <div><x-heroicon-o-calendar-days aria-hidden="true" /><span>Hẹn trả xe</span><b>{{ $order->promised_at->timezone($tz)->format('H:i · d/m/Y') }}</b></div>
                @endif
            </section>
            @if ($canDecide)
                <div class="assurance">
                    <x-heroicon-o-shield-check aria-hidden="true" />
                    <p><b>Bạn quyết định trước khi sửa</b>Gara chỉ làm các hạng mục bạn đã duyệt. Nếu có chi phí phát sinh, gara sẽ hỏi lại bạn.</p>
                </div>
                <div class="decisions">
                    <details class="reject">
                        <summary><span>Từ chối</span><span>Đóng</span></summary>
                        <form method="post" action="{{ route('public.quote.reject', $token) }}">
                            @csrf
                            <input type="hidden" name="seen" value="{{ $fingerprint }}">
                            <label for="reason">Lý do từ chối hoặc yêu cầu chỉnh sửa</label>
                            <textarea id="reason" name="reason" maxlength="1000" placeholder="Ví dụ, chỉ thay nhớt, chưa thay lọc gió (không bắt buộc)">{{ old('reason') }}</textarea>
                            <button type="submit">Từ chối báo giá</button>
                        </form>
                    </details>
                    <form class="approve" method="post" action="{{ route('public.quote.approve', $token) }}">
                        @csrf
                        <input type="hidden" name="seen" value="{{ $fingerprint }}">
                        <button type="submit"><x-heroicon-o-check-circle aria-hidden="true" /> Đồng ý sửa chữa</button>
                    </form>
                </div>
            @endif
        </aside>
    </div>
</main>
<footer class="wrap">
    @if (empty($journeyDemo) && ($site['address'] || $site['phone']))
        <p>{{ implode(' · ', array_filter([$site['address'], $site['phone']])) }}</p>
    @endif
    <span>Đường link này chỉ dành cho chủ xe.</span>
    @if ($presenting)
        <p>Dữ liệu minh họa của bản giới thiệu.</p>
    @endif
</footer>
</body>
</html>
