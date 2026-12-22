{{-- Bình minh trên đường làng --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -3">
    <rect x="-300" width="2200" height="900" fill="url(#hv-dawn)"/>
    <circle cx="1060" cy="392" r="300" fill="url(#hv-glow)"/>
    <circle cx="1060" cy="392" r="74" fill="#fbe7b8"/>
    <g fill="#fff6e2" opacity=".6">
        <path d="M640 236q60-34 128-10 40-30 98-4 46-6 66 22H610q8-10 30-8Z"/>
        <path d="M1210 176q44-26 96-8 36-22 76 2 34 0 44 16h-240q4-10 24-10Z"/>
    </g>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -6">
    <path d="M-300 560Q-120 430 60 490T380 420 640 486 900 380 1130 470 1390 372 1900 500V900H-300Z" fill="#cdbfb2"/>
    <path d="M-300 600Q-60 500 160 560T560 500 860 566 1180 470 1480 540 1900 470V900H-300Z" fill="#a9a797"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -11">
    <path d="M-300 640Q0 560 300 620T860 600 1300 570 1900 620V900H-300Z" fill="#7f8f6c"/>
    <g fill="#667a52"><path d="M930 610q10-54 40-54t42 54Z"/><path d="M990 612q12-72 46-72t48 72Z"/><path d="M1230 596q16-66 50-66t52 66Z"/><path d="M360 622q12-44 38-44t40 44Z"/></g>
    {{-- Nhà nhỏ xa xa --}}
    <path d="M1096 604v-34h84v34Z" fill="#f0dfbd"/><path d="M1082 574l24-34h64l24 34Z" fill="#a9492f"/><path d="M1128 604v-22h18v22Z" fill="#6b4630"/>
</svg>
{{-- Ruộng bậc thang --}}
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -17">
    <path d="M-300 660Q100 606 480 644T1180 628 1900 648V900H-300Z" fill="#c9b35c"/>
    <path d="M-300 690Q60 650 420 684T1120 664 1900 690V900H-300Z" fill="#9aa04c"/>
    <path d="M-300 690Q60 650 420 684T1120 664 1900 690" stroke="#e9d791" stroke-width="5" fill="none"/>
    <path d="M-300 726Q160 690 600 722T1300 706 1900 734V900H-300Z" fill="#7b8c42"/>
    <path d="M-300 726Q160 690 600 722T1300 706 1900 734" stroke="#cfc878" stroke-width="5" fill="none"/>
</svg>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -22">
    @include('public.themes.journey.bamboo', ['base' => 780, 'stems' => [[1500, 60, -90], [1546, 20, -40], [1590, 90, 30], [1450, 200, -130]]])
    <rect x="-300" y="762" width="2300" height="110" fill="#8c7a68"/>
    <path d="M-300 762H2000" stroke="#d9c9a8" stroke-width="7"/>
    <path d="M-300 799H2000" stroke="#f0e2c2" stroke-width="5" stroke-dasharray="58 46"/>
</svg>
<div class="hv-car" style="--x: 42; --dx: 34">@include('public.themes.journey.car')</div>
<svg class="hv-ly" viewBox="0 0 1600 900" style="--k: -40">
    <rect x="-400" y="838" width="2500" height="80" fill="#4d5f2f"/>
    @include('public.themes.journey.grass', ['seed' => 3, 'n' => 62, 'y' => 868, 'h' => 74, 'fill' => '#6d8038'])
    @include('public.themes.journey.grass', ['seed' => 90, 'n' => 54, 'y' => 906, 'h' => 92, 'fill' => '#3f5128'])
</svg>
<svg class="hv-birds" viewBox="0 0 200 60" aria-hidden="true"><path d="M10 30q14-14 24 0 10-14 24 0M80 14q11-11 19 0 8-11 19 0M130 40q10-10 17 0 7-10 17 0" fill="none" stroke="#5b4a40" stroke-width="3" stroke-linecap="round"/></svg>
