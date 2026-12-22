{{-- Trong xưởng: xe lên cầu nâng theo tay cuộn --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -4">
    <rect x="-300" width="2200" height="900" fill="#241b17"/>
    <rect x="-300" y="640" width="2200" height="130" fill="#33251e"/>
    <g stroke="#1b1411" stroke-width="3" opacity=".7">@for ($i = 0; $i < 8; $i++)<path d="M-300 {{ 90 + $i * 78 }}H1900"/>@endfor</g>
    {{-- Cửa sổ trăng --}}
    <g transform="translate(790 150)"><rect width="170" height="200" fill="#4a5a63"/><circle cx="116" cy="62" r="25" fill="#f3dfa9"/><path d="M0 160q50-40 90-14t80-20v74H0Z" fill="#2f3b40"/><path d="M0 0h170v200H0ZM85 0v200M0 100h170" fill="none" stroke="#5f4129" stroke-width="11"/></g>
    {{-- Bảng đồ nghề --}}
    <g transform="translate(1330 236)">
        <rect width="236" height="190" rx="5" fill="#6b4a30"/><rect x="8" y="8" width="220" height="174" fill="#7f5a3b"/>
        <g fill="#d9cdb8"><path d="M34 34a14 14 0 1 1 22 0l-5 9v76h-12V43Z"/><path d="M84 28h10v90H84ZM76 28h26v15H76Z"/><path d="M168 28h9v56h-9ZM162 84h21v38h-21Z" fill="#c4452f"/><path d="M200 28h12v24l-3 68h-6l-3-68Z"/></g>
        <path d="M122 30v44M136 30v44" stroke="#d9cdb8" stroke-width="7"/><path d="M118 74h22v44q-11 10-22 0Z" fill="#d59a3f"/>
        <path d="M24 148h188" stroke="#3b2a1e" stroke-width="5"/><g fill="#d9cdb8">@foreach ([34, 62, 88, 112, 134, 154, 172, 188] as $i => $x)<circle cx="{{ $x }}" cy="158" r="{{ 11 - $i }}"/>@endforeach</g>
    </g>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -8">
    <path d="M1020 0v96M1290 0v70" stroke="#0f0b09" stroke-width="5"/>
    <path d="M1020 118L700 770H1340Z" fill="url(#hv-lamp)"/><path d="M1290 92L1060 770H1580Z" fill="url(#hv-lamp)"/>
    <path d="M972 128q6-38 48-38t48 38Z" fill="#a52a1c"/><path d="M1242 102q6-38 48-38t48 38Z" fill="#a52a1c"/>
    <ellipse cx="1020" cy="128" rx="40" ry="8" fill="#ffe9b0"/><ellipse cx="1290" cy="102" rx="40" ry="8" fill="#ffe9b0"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -14">
    <rect x="-300" y="766" width="2300" height="160" fill="#4a3930"/><path d="M-300 768H2000" stroke="#7a6048" stroke-width="6"/>
    <path d="M300 900L520 768M860 900l60-132M1180 900l-20-132M1560 900l-150-132" stroke="#3a2c25" stroke-width="4"/>
    <ellipse cx="1130" cy="800" rx="360" ry="22" fill="#d59a3f" opacity=".16"/>
    {{-- Hai trụ cầu nâng --}}
    <g fill="#8b7a69"><rect x="888" y="360" width="34" height="414"/><rect x="1352" y="360" width="34" height="414"/></g>
    <g fill="#a8967f"><rect x="888" y="360" width="10" height="414"/><rect x="1352" y="360" width="10" height="414"/></g>
    <path d="M866 766h78v14h-78ZM1330 766h78v14h-78ZM888 348h498v16H888Z" fill="#5f5145"/>
    {{-- Tủ đồ nghề, chồng lốp --}}
    <g transform="translate(1448 640)"><rect width="104" height="122" rx="6" fill="#a52a1c"/><g fill="#7d1c12"><rect x="9" y="12" width="86" height="28"/><rect x="9" y="47" width="86" height="28"/><rect x="9" y="82" width="86" height="28"/></g><path d="M38 24h28M38 59h28M38 94h28" stroke="#f3ead8" stroke-width="6" stroke-linecap="round"/><circle cx="16" cy="128" r="8" fill="#161210"/><circle cx="88" cy="128" r="8" fill="#161210"/></g>
    <g fill="#161210"><rect x="736" y="738" width="96" height="30" rx="15"/><rect x="740" y="708" width="88" height="30" rx="15"/><rect x="736" y="678" width="96" height="30" rx="15"/></g><path d="M752 753h64M756 723h56M752 693h64" stroke="#54463c" stroke-width="4"/>
</svg>
{{-- Thợ đứng dưới gầm --}}
<svg class="hv-mech" viewBox="0 0 130 240" aria-hidden="true">
    <path d="M42 126h44l6 102H72l-7-72-10 72H36Z" fill="#33414a"/><path d="M28 232q0-10 14-10h14v10ZM70 232v-10h12q14 0 14 10Z" fill="#161210"/>
    <path d="M40 62q22-10 46 0l4 70H38Z" fill="#4e6470"/><path d="M50 64v34h26V64" fill="none" stroke="#33414a" stroke-width="7"/>
    <path d="M80 66q22-18 20-58l13-2q8 52-24 84Z" fill="#3f525d"/><path d="M42 66Q26 40 40 12l12 5q-8 24 8 44Z" fill="#3f525d"/>
    <circle cx="106" cy="5" r="8" fill="#d9a172"/><circle cx="46" cy="12" r="8" fill="#d9a172"/>
    <circle cx="66" cy="40" r="19" fill="#d9a172"/><path d="M46 36q0-24 21-24t20 22l-10-3Z" fill="#a52a1c"/><path d="M84 32q14-4 18-10-12-4-22 2Z" fill="#a52a1c"/>
</svg>
<div class="hv-lift">
    <svg viewBox="0 0 420 26" aria-hidden="true"><path d="M-10 4h108v12H-10ZM322 4h108v12H322Z" fill="#d59a3f"/><path d="M80 0h26v6H80ZM314 0h26v6h-26Z" fill="#2a211d"/></svg>
    <div class="hv-lift-car">@include('public.themes.journey.car')</div>
</div>
