@if ($site['phone'])
    <a href="tel:{{ preg_replace('/[^+0-9]/', '', $site['phone']) }}">{{ ($mobile ?? false) ? 'Gọi ngay' : $site['phone'] }}</a>
@endif
@if ($site['zalo'])
    <a href="{{ $site['zalo'] }}">Zalo</a>
@endif
