{{-- Hoàng hôn: xe về đến ngõ nhà --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -3">
    <rect x="-300" width="2200" height="900" fill="url(#hv-dusk)"/>
    <circle cx="1230" cy="190" r="190" fill="url(#hv-moon)"/><circle cx="1230" cy="190" r="50" fill="#fbeccb"/>
    <g fill="#f8e6bd">@foreach ([[120, 90], [310, 180], [520, 70], [690, 150], [840, 60], [980, 210], [1080, 80], [1420, 110], [1530, 230], [610, 260], [230, 300]] as $i => [$x, $y])<circle class="hv-star" style="--d: {{ $i * .4 }}s" cx="{{ $x }}" cy="{{ $y }}" r="{{ 2 + $i % 3 }}"/>@endforeach</g>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -7">
    <path d="M-300 570Q-60 450 200 530T640 440 980 520 1340 430 1900 520V900H-300Z" fill="#6d4a4c"/>
    <path d="M-300 640Q100 550 480 610T1160 560 1900 610V900H-300Z" fill="#4c383b"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -13">
    <path d="M-300 690Q200 640 760 680T1900 660V900H-300Z" fill="#34302a"/>
    {{-- Xóm nhỏ sáng đèn --}}
    @foreach ([[640, 640, .6], [770, 626, .72]] as [$x, $y, $s])
        <g transform="translate({{ $x }} {{ $y }}) scale({{ $s }})"><rect x="14" y="40" width="132" height="70" fill="#6a4a38"/><path d="M0 44L28 0h104l28 44Z" fill="#40241c"/><rect x="34" y="58" width="28" height="30" fill="#f7c566"/><rect x="92" y="58" width="28" height="52" fill="#f2b34c"/></g>
    @endforeach
    <circle cx="1330" cy="640" r="230" fill="url(#hv-home)"/>
    <rect x="1180" y="566" width="330" height="202" fill="#8a5f45"/>
    <path d="M1136 574l66-104h286l66 104Z" fill="#5a2a1e"/><g stroke="#41190f" stroke-width="4">@for ($i = 0; $i < 11; $i++)<path d="M{{ 1212 + $i * 27 }} 472L{{ 1160 + $i * 37 }} 572"/>@endfor</g><path d="M1198 470h294" stroke="#41190f" stroke-width="11" stroke-linecap="round"/>
    <rect x="1290" y="622" width="96" height="146" fill="#f7c566"/><path d="M1338 622v146" stroke="#6b3d22" stroke-width="7"/><path d="M1290 622h96v146h-96Z" fill="none" stroke="#6b3d22" stroke-width="8"/>
    <g fill="#f7c566" stroke="#6b3d22" stroke-width="7"><rect x="1206" y="636" width="56" height="60"/><rect x="1416" y="636" width="56" height="60"/></g><path d="M1234 636v60M1444 636v60M1206 666h56M1416 666h56" stroke="#6b3d22" stroke-width="5"/>
    {{-- Mẹ con đứng cửa --}}
    <g fill="#3a211a"><circle cx="1322" cy="672" r="10"/><path d="M1308 768l4-74q10-10 20 0l6 74Z"/><circle cx="1358" cy="710" r="8"/><path d="M1348 768l2-42q8-8 16 0l3 42Z"/></g>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -20">
    <rect x="-300" y="764" width="2300" height="110" fill="#4b3d3a"/><path d="M-300 764H2000" stroke="#85675a" stroke-width="6"/><path d="M-300 801H2000" stroke="#b89a7c" stroke-width="5" stroke-dasharray="58 46"/>
</svg>
<div class="hv-car" style="--x: 32; --dx: 20">@include('public.themes.journey.car', ['lights' => true])</div>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -38">
    <rect x="-400" y="846" width="2500" height="80" fill="#1f1d17"/>
    @include('public.themes.journey.grass', ['seed' => 44, 'n' => 58, 'y' => 876, 'h' => 66, 'fill' => '#33352a'])
    @include('public.themes.journey.grass', ['seed' => 170, 'n' => 50, 'y' => 908, 'h' => 84, 'fill' => '#1b1a15'])
</svg>
