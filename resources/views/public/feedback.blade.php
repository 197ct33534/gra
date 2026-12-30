@php
    $site = \App\Support\Showroom::data();
    $vehicle = $order->vehicle;
    $vehicleName = \App\Models\Vehicle::nameOf($vehicle);
    $scoreLabels = [1 => 'Rất tệ', 2 => 'Chưa ổn', 3 => 'Tạm được', 4 => 'Hài lòng', 5 => 'Rất hài lòng'];
    $given = (int) $order->feedback_score;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#faf6ef">
    <meta name="robots" content="noindex">
    <title>Đánh giá {{ $order->code }} — {{ $garage['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;0,700;0,800;1,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/customer-portal.css') }}?v={{ @filemtime(public_path('css/customer-portal.css')) }}">
</head>
<body>
@php($presenting = \App\Support\PublicTheme::presenting())
@if ($site['sample'] && ! $presenting)
    <div class="sample-notice">Bản demo · Thông tin gara, giá và đánh giá đều là dữ liệu mẫu.</div>
@endif
<header class="cp-top">
    <div class="cp-col">
        @include('public.partials.wordmark')
        <span class="cp-doc">Đánh giá<br>dịch vụ</span>
    </div>
</header>

<main class="cp-col">
    <section class="cp-head reveal" aria-labelledby="feedback-title">
        <p class="eyebrow">Lần sửa {{ $order->code }}</p>
        <h1 id="feedback-title">Quý khách thấy lần sửa xe này thế nào?</h1>
        <div class="cp-vehicle">
            @if ($vehicle?->license_plate)
                <span class="plate" aria-label="Biển số {{ $vehicle->license_plate }}">{{ $vehicle->license_plate }}</span>
            @endif
            <p>
                {{ $order->customer?->name }}
                @if ($vehicleName)<small>{{ $vehicleName }}</small>@endif
            </p>
        </div>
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

    <section class="sheet reveal">
        @if ($order->feedback_at)
            <div class="thanks">
                <h2>Cảm ơn quý khách!</h2>
                <p class="muted">Bạn đã đánh giá</p>
                <p class="stars" aria-label="{{ $given }} trên 5 sao">
                    {{ str_repeat('★', $given) }}<span class="off">{{ str_repeat('☆', 5 - $given) }}</span>
                </p>
                @if ($order->feedback_comment)
                    <p class="quote-text">“{{ $order->feedback_comment }}”</p>
                @endif
            </div>
        @elseif (! $order->delivered_at)
            <div class="thanks">
                <h2>Xe chưa bàn giao</h2>
                <p class="muted">Quý khách đánh giá sau khi nhận xe nhé. Link này vẫn dùng được khi đó.</p>
            </div>
        @else
            <form class="feedback-form" method="post" action="{{ route('public.feedback.store', $token) }}">
                @csrf
                <fieldset class="scores">
                    <legend>Mức hài lòng (1–5)</legend>
                    <div class="score-list">
                        @for ($i = 1; $i <= 5; $i++)
                            <label class="score">
                                <input type="radio" name="score" value="{{ $i }}" @checked(old('score') == $i || (! old('score') && $i === 5)) required>
                                <span><b>{{ $i }}</b><small>{{ $scoreLabels[$i] }}</small></span>
                            </label>
                        @endfor
                    </div>
                </fieldset>
                @error('score')
                    <p class="flash flash-err">{{ $message }}</p>
                @enderror
                <div class="field">
                    <label class="field-label" for="comment">Góp ý thêm (không bắt buộc)</label>
                    <textarea id="comment" name="comment" maxlength="1000" placeholder="Thợ nhiệt tình, trả xe đúng hẹn…">{{ old('comment') }}</textarea>
                    @error('comment')
                        <p class="flash flash-err">{{ $message }}</p>
                    @enderror
                </div>
                <button class="btn btn-primary btn-block" type="submit">Gửi đánh giá <span class="arrow" aria-hidden="true">→</span></button>
            </form>
        @endif
    </section>
</main>

<footer class="cp-foot">
    <div class="cp-col">
        <span>{{ $garage['name'] }} · Lần sửa {{ $order->code }}</span>
        <span>Ý kiến của quý khách chỉ gửi tới gara.</span>
    </div>
    @if ($presenting)
        <p class="cp-col sample-footnote">Dữ liệu minh họa của bản giới thiệu.</p>
    @endif
</footer>
</body>
</html>
