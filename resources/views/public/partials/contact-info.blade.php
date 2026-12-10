@if ($site['has_contact'])
<div class="details">
    @if ($site['address'])<strong>{{ $site['address'] }}</strong>@endif
    @if ($site['hours'])<span>Giờ mở cửa · {{ $site['hours'] }}</span>@endif
    @include('public.partials.contact-links')
    @if ($site['maps'])
        <a href="{{ $site['maps'] }}">Chỉ đường trên Google Maps ↗</a>
    @endif
</div>
@endif
