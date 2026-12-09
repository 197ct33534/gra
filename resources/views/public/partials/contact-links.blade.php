@if ($site['phone'])
    <a href="tel:{{ preg_replace('/[^+0-9]/', '', $site['phone']) }}">{{ ($mobile ?? false) ? 'Gọi ngay' : $site['phone'] }}</a>
@else
    <span aria-disabled="true">{{ ($mobile ?? false) ? 'Gọi · chưa có' : 'Hotline · chờ cập nhật' }}</span>
@endif
@if ($site['zalo'])
    <a href="{{ $site['zalo'] }}">Zalo</a>
@else
    <span aria-disabled="true">Zalo · chưa có</span>
@endif
