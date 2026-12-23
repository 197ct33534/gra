@if ($site['has_contact'])
<div class="details">
    @if ($site['address'])
        <p class="detail"><small>Địa chỉ</small><strong>{{ $site['address'] }}</strong></p>
    @endif
    @if ($site['hours'])
        <p class="detail"><small>Giờ mở cửa</small><span>{{ $site['hours'] }}</span></p>
    @endif
    @if ($site['phone'] || $site['zalo'] || $site['facebook'] || $site['maps'])
        <p class="detail detail-links">
            <small>Kết nối</small>
            <span class="detail-row">
                @include('public.partials.contact-links')
                @if ($site['maps'])
                    <a href="{{ $site['maps'] }}" target="_blank" rel="noopener">Chỉ đường ↗</a>
                @endif
            </span>
        </p>
    @endif
</div>
@endif
