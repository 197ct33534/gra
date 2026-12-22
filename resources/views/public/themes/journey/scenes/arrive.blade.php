{{-- Cổng gara buổi sáng --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -3">
    <rect x="-300" width="2200" height="900" fill="url(#hv-morning)"/>
    <g fill="#fffaf0" opacity=".75"><path d="M720 170q56-36 122-10 44-30 100 0 44-4 60 22H690q8-14 30-12Z"/><path d="M1300 120q40-24 86-6 30-20 70 2 28 0 40 16h-216q4-12 20-12Z"/></g>
    <path d="M-300 610Q0 500 330 570T900 500 1400 540 1900 480V900H-300Z" fill="#c3c6ae"/>
    <path d="M-300 660Q100 580 520 640T1200 600 1900 640V900H-300Z" fill="#97a57c"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -10">
    {{-- Hàng cau --}}
    @foreach ([[770, 300], [1540, 250]] as [$x, $y])
        <path d="M{{ $x }} 770Q{{ $x + 8 }} {{ $y + 220 }} {{ $x }} {{ $y }}" stroke="#a08a6c" stroke-width="13" fill="none"/>
        <path d="M{{ $x }} 770Q{{ $x + 8 }} {{ $y + 220 }} {{ $x }} {{ $y }}" stroke="#7d684e" stroke-width="13" stroke-dasharray="3 24" fill="none"/>
        <g fill="#5f7a42" transform="translate({{ $x }} {{ $y }})">
            @foreach ([-160, -125, -90, -55, -20, 15, 165] as $a)
                <path transform="rotate({{ $a }})" d="M0 0Q50-26 112 18 56 10 0 0Z" fill="{{ $a % 2 ? '#4d6636' : '#6c8848' }}"/>
            @endforeach
        </g>
    @endforeach
    <path d="M-300 740Q200 700 760 742T1900 730V900H-300Z" fill="#7f8f4c"/>
</svg>
{{-- Nhà xưởng --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -14">
    <rect x="850" y="424" width="640" height="344" fill="#f2e3c4"/>
    <rect x="850" y="700" width="640" height="68" fill="#b86a45"/>
    <path d="M796 432L884 318h572l88 114Z" fill="#a9452c"/>
    <path d="M796 432h748v14H796Z" fill="#6f2718"/>
    <g stroke="#8a3321" stroke-width="4">@for ($i = 0; $i < 19; $i++)<path d="M{{ 900 + $i * 30 }} 320L{{ 826 + $i * 38 }} 430"/>@endfor</g>
    <path d="M880 316h580" stroke="#6f2718" stroke-width="12" stroke-linecap="round"/>
    {{-- Khoang sửa xe, cửa cuốn --}}
    <rect x="930" y="528" width="330" height="240" fill="#3a2c25"/>
    <rect x="930" y="528" width="330" height="240" fill="url(#hv-bay)"/>
    <g fill="#5a463a"><rect x="956" y="590" width="14" height="178"/><rect x="1220" y="590" width="14" height="178"/><rect x="956" y="584" width="278" height="10"/></g>
    <g fill="#c98a3c"><rect x="990" y="632" width="70" height="8"/><rect x="1130" y="632" width="70" height="8"/></g>
    <rect x="922" y="508" width="346" height="42" fill="#d8c8a6"/>
    <path d="M922 519h346M922 530h346M922 541h346" stroke="#b7a480" stroke-width="2"/>
    {{-- Phòng tiếp khách --}}
    <rect x="1312" y="560" width="132" height="126" fill="#6b4630"/><rect x="1322" y="570" width="52" height="106" fill="#f7d99a"/><rect x="1382" y="570" width="52" height="106" fill="#f7d99a"/>
    <path d="M1296 548h164l12 22h-188Z" fill="#a52a1c"/><path d="M1318 548l-6 22h26l4-22M1366 548l-2 22h26l-2-22M1414 548l4 22h26l-8-22" fill="#f3ead8"/>
    {{-- Bảng hiệu --}}
    <rect x="944" y="452" width="302" height="48" rx="4" fill="#a52a1c"/>
    <text x="1095" y="485" text-anchor="middle" font-family="Be Vietnam Pro, sans-serif" font-weight="800" font-size="27" fill="#fff6e4" @if (mb_strlen($garage['name']) > 14) textLength="276" lengthAdjust="spacingAndGlyphs" @endif>{{ mb_strtoupper($garage['name']) }}</text>
    {{-- Chồng lốp, chậu cây --}}
    <g fill="#2a211d"><rect x="1462" y="738" width="84" height="26" rx="13"/><rect x="1466" y="712" width="76" height="26" rx="13"/><rect x="1462" y="686" width="84" height="26" rx="13"/></g>
    <g stroke="#57483f" stroke-width="3"><path d="M1476 751h56M1480 725h48M1476 699h56"/></g>
    <path d="M868 768l-8-46h50l-8 46Z" fill="#8a4a30"/><path d="M885 724q-40-20-38-62 32 14 38 48-6-50 14-74 18 38-4 74 14-30 40-34-6 40-50 48Z" fill="#5f7a42"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -22">
    <rect x="-300" y="764" width="2300" height="110" fill="#a08c76"/>
    <path d="M-300 764H2000" stroke="#e0cfae" stroke-width="7"/>
    <path d="M-300 804H2000" stroke="#f0e2c2" stroke-width="5" stroke-dasharray="58 46"/>
</svg>
<div class="hv-car" style="--x: 22; --dx: 21">@include('public.themes.journey.car')</div>
{{-- Cố vấn dịch vụ cầm phiếu tiếp nhận --}}
<svg class="hv-person" viewBox="0 0 120 260" aria-hidden="true">
    <ellipse cx="60" cy="252" rx="44" ry="6" fill="#1d1512" opacity=".25"/>
    <path d="M40 146h42l2 100H66l-5-74-7 74H36Z" fill="#33414a"/>
    <path d="M32 248q0-10 12-10h12v10ZM64 248v-10h14q12 0 12 10Z" fill="#221c19"/>
    <path d="M36 74q24-12 50 0l4 78H34Z" fill="#a52a1c"/>
    <path d="M54 68h14l-7 18Z" fill="#e9b98c"/>
    <path d="M84 78q20 26 8 50l-34 6-2-12 24-6-8-28Z" fill="#8c2217"/>
    <path d="M38 78q-22 26-8 54l22 4 2-12-12-6 6-26Z" fill="#8c2217"/>
    <rect x="34" y="104" width="34" height="44" rx="3" fill="#7a5638" transform="rotate(-8 50 126)"/><path d="M40 114l22-3M41 122l22-3M42 130l14-2" stroke="#f3ead8" stroke-width="3"/>
    <circle cx="61" cy="46" r="21" fill="#e9b98c"/>
    <path d="M38 44q0-28 24-28t24 26l-12-4H38Z" fill="#2a211d"/><path d="M36 38q26-10 52 0l-2-8q-6-20-25-20T38 30ZM36 38q-16 2-20 7 14 1 24-3Z" fill="#a52a1c"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -36">
    <rect x="-400" y="852" width="2500" height="70" fill="#5b6d37"/>
    @include('public.themes.journey.grass', ['seed' => 21, 'n' => 48, 'y' => 886, 'h' => 56, 'fill' => '#76893f'])
    @include('public.themes.journey.grass', ['seed' => 140, 'n' => 46, 'y' => 910, 'h' => 66, 'fill' => '#46582c'])
</svg>
