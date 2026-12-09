<div class="details">
    <strong>{{ $site['address'] ?: 'Địa chỉ · chờ cập nhật' }}</strong>
    <span>{{ $site['hours'] ?: 'Giờ mở cửa · chờ cập nhật' }}</span>
    @include('public.partials.contact-links')
    @if ($site['maps'])
        <a href="{{ $site['maps'] }}">Chỉ đường trên Google Maps ↗</a>
    @else
        <span>Chỉ đường · chờ vị trí gara</span>
    @endif
</div>
