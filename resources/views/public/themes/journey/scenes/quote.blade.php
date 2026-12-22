{{-- Hiên uống trà: khách ngồi đợi, duyệt báo giá trên điện thoại --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -3">
    <rect x="-300" width="2200" height="900" fill="url(#hv-noon)"/>
    <path d="M-300 560Q0 470 340 540T900 450 1360 520 1900 450V900H-300Z" fill="#d3cdb4"/>
    <path d="M-300 620Q160 540 560 600T1240 560 1900 600V900H-300Z" fill="#a8b084"/>
    <path d="M-300 670Q260 620 760 660T1900 640V900H-300Z" fill="#c4b160"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -10">
    {{-- Cột hiên, lan can --}}
    <rect x="1500" y="-20" width="46" height="800" fill="#7a5638"/><rect x="1500" y="-20" width="12" height="800" fill="#946b48"/>
    <rect x="830" y="-20" width="34" height="760" fill="#7a5638"/><rect x="830" y="-20" width="9" height="760" fill="#946b48"/>
    <path d="M786-20h1200v52H786Z" fill="#5f4129"/>
    <g fill="#8c6443"><rect x="830" y="612" width="1070" height="16"/><rect x="830" y="726" width="1070" height="16"/>@for ($i = 0; $i < 20; $i++)<rect x="{{ 886 + $i * 54 }}" y="626" width="11" height="102"/>@endfor</g>
    {{-- Đèn lồng --}}
    @foreach ([[990, 116], [1392, 86]] as [$x, $y])
        <path d="M{{ $x }} 30V{{ $y }}" stroke="#3b2a1e" stroke-width="3"/>
        <ellipse cx="{{ $x }}" cy="{{ $y + 44 }}" rx="42" ry="46" fill="#b8392a"/><path d="M{{ $x }} {{ $y - 2 }}q-28 46 0 92M{{ $x }} {{ $y - 2 }}q28 46 0 92M{{ $x }} {{ $y - 2 }}v92" stroke="#8c2217" stroke-width="3" fill="none"/>
        <path d="M{{ $x - 17 }} {{ $y - 5 }}h34v10h-34ZM{{ $x - 17 }} {{ $y + 84 }}h34v10h-34Z" fill="#d59a3f"/><path d="M{{ $x }} {{ $y + 94 }}v42" stroke="#d59a3f" stroke-width="6"/>
    @endforeach
</svg>
{{-- Bàn gỗ, ấm trà, chìa khóa xe --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -24">
    <path d="M-400 772H2100V920H-400Z" fill="#8a5a38"/><path d="M-400 772H2100v20H-400Z" fill="#b07a4e"/>
    <path d="M-400 826q600-14 1200 0t1300-4M-400 866q700 12 1400-2t1100 4" stroke="#6f4528" stroke-width="4" fill="none" opacity=".7"/>
    <g transform="translate(1450 672)">
        <ellipse cx="60" cy="112" rx="96" ry="9" fill="#4a2d1a" opacity=".5"/>
        <path d="M8 58q0-38 54-38t54 38q0 50-30 52H38Q8 108 8 58Z" fill="#e9dcc0"/><path d="M112 50q36-8 40-34l10 4q-4 44-44 58Z" fill="#e9dcc0"/>
        <path d="M12 48q-42-4-36 28 6 24 42 22" fill="none" stroke="#7a5638" stroke-width="8"/><path d="M30 24q32-14 64 0" stroke="#a52a1c" stroke-width="7" fill="none"/><circle cx="62" cy="10" r="8" fill="#a52a1c"/>
        <path d="M44 62q10-16 20 0t20 0M44 76q10-16 20 0t20 0" stroke="#4e6f86" stroke-width="4" fill="none"/>
    </g>
    <g transform="translate(1290 736)"><path d="M0 8h66q-2 42-22 42H22Q2 50 0 8Z" fill="#e9dcc0"/><ellipse cx="33" cy="8" rx="33" ry="8" fill="#a8672c"/><path d="M12 28q10-10 20 0t20 0" stroke="#4e6f86" stroke-width="3" fill="none"/></g>
    <g class="hv-steam" stroke="#fffaf0" stroke-width="7" fill="none" stroke-linecap="round" opacity=".65"><path d="M1312 722q-16-22 0-42t0-42"/><path d="M1334 716q-14-20 0-38t0-38"/></g>
    <g transform="translate(880 806)"><circle cx="20" cy="14" r="18" fill="none" stroke="#c9a24c" stroke-width="6"/><path d="M36 18l66 14-3 14-14-4-3 10-12-3 2-10-40-9Z" fill="#d9cdb8"/><rect x="-46" y="4" width="50" height="30" rx="9" fill="#2a211d"/><circle cx="-32" cy="19" r="5" fill="#a52a1c"/></g>
</svg>
