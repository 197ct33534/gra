@if ($site['phone'])
    <a href="tel:{{ preg_replace('/[^+0-9]/', '', $site['phone']) }}">{{ ($mobile ?? false) ? 'Gọi ngay' : $site['phone'] }}</a>
@endif
@if ($site['zalo'])
    <a href="{{ $site['zalo'] }}">Zalo</a>
@endif
@if ($site['facebook'] && ! ($mobile ?? false))
    <a href="{{ $site['facebook'] }}" target="_blank" rel="noopener">Facebook</a>
@endif
