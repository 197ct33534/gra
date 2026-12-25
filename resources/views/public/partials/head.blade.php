{{-- Phần <head> dùng chung cho trang công khai (trang chủ, đặt lịch). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
@php($velocity = \App\Support\PublicTheme::current() === 'velocity')
<meta name="theme-color" content="{{ $velocity ? '#050e1c' : '#b3121f' }}">
@if (config('showroom.demo_garage'))
<meta name="robots" content="noindex, nofollow">
@endif
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
{{-- Be Vietnam Pro (nội dung) + Lora nghiêng (chữ nhấn): cả hai đều có bộ ký tự tiếng Việt. --}}
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800{{ $velocity ? ';900' : '' }}&family=Lora:ital,wght@1,500;1,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/public-site.css') }}?v={{ @filemtime(public_path('css/public-site.css')) }}">
{{-- Mẫu giao diện đang chọn (App\Support\PublicTheme): font riêng + CSS phủ lên public-site.css. --}}
@php($themeInfo = \App\Support\PublicTheme::info())
@if ($themeInfo['fonts'])
<link href="{{ $themeInfo['fonts'] }}" rel="stylesheet">
@endif
@if ($themeCss = \App\Support\PublicTheme::stylesheet())
<link rel="stylesheet" href="{{ $themeCss }}">
@endif
