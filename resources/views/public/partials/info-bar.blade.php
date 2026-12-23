{{-- Dải đầu trang: gara ở đâu, mở cửa lúc nào, liên hệ thế nào. Khách thấy ngay ở màn hình đầu của mọi mẫu. --}}
@if ($site['address'] || $site['hours'] || $site['maps'])
<div class="info-bar">
    <div class="wrap">
        @if ($site['address'])
            <p class="info-place"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/></svg><span><span class="sr-only">Địa chỉ: </span>{{ $site['address'] }}</span></p>
        @endif
        @if ($site['hours'])
            <p class="info-hours"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg><span><span class="sr-only">Giờ mở cửa: </span>{{ $site['hours'] }}</span></p>
        @endif
        <p class="info-links">
            @if ($site['zalo'])<a class="info-zalo" href="{{ $site['zalo'] }}">Nhắn Zalo</a>@endif
            @if ($site['maps'])<a href="{{ $site['maps'] }}" target="_blank" rel="noopener">Chỉ đường</a>@endif
        </p>
    </div>
</div>
@endif
