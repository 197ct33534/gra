@php
    $garage = config('garage');
    $site = \App\Support\Showroom::data();
    $phone = $site['phone'] ?: $garage['hotline'];
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#faf6ef">
    <meta name="robots" content="noindex">
    <title>Không mở được link — {{ $garage['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;0,700;0,800;1,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/customer-portal.css') }}?v={{ @filemtime(public_path('css/customer-portal.css')) }}">
</head>
<body>
<header class="cp-top">
    <div class="cp-col">
        @include('public.partials.wordmark')
    </div>
</header>
<main class="cp-col">
    <section class="cp-head">
        <h1>{{ $message }}</h1>
    </section>
    <section class="sheet">
        <p>Có thể link bị chép thiếu. Quý khách mở lại link trong tin nhắn của gara, hoặc gọi gara để nhận link mới.</p>
        @if ($phone)
            <a class="btn btn-primary btn-block" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">Gọi gara {{ $phone }}</a>
        @endif
    </section>
</main>
</body>
</html>
