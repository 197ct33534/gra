{{-- Xe hơi nhìn ngang, đầu xe hướng sang phải. $lights: bật đèn pha (cảnh hoàng hôn). --}}
<svg class="hv-car-svg" viewBox="0 0 420 152" aria-hidden="true">
    @if ($lights ?? false)
        <path d="M398 84 L760 44 L760 150 L398 100 Z" fill="url(#hv-beam)"/>
    @endif
    <ellipse cx="212" cy="145" rx="200" ry="7" fill="#1d1512" opacity=".28"/>
    <path d="M14 106C9 86 18 73 40 69l58-9c26-26 56-40 102-41h34c36 1 62 17 88 41l54 10c24 5 34 18 32 36l-4 10H18Z" fill="#a52a1c"/>
    <path d="M14 106c-1-6-1-11 0-15 120 8 270 8 393-1 1 5 1 10 1 16l-4 10H18Z" fill="#7d1c12"/>
    <path d="M40 69l58-9c26-26 56-40 102-41h34c36 1 62 17 88 41l-6 2c-27-22-50-34-84-35h-32c-42 1-70 13-96 36Z" fill="#c4452f"/>
    <path d="M114 61c22-19 47-29 84-30l2 31-86 3Z" fill="{{ ($lights ?? false) ? '#f3c97c' : '#dfe6dc' }}"/>
    <path d="M210 31h22c28 2 49 13 70 31l-90 1Z" fill="{{ ($lights ?? false) ? '#e9b765' : '#c9d6cf' }}"/>
    <path d="M150 42l-22 20M250 37l-14 25" stroke="#fff" stroke-width="5" opacity=".35"/>
    <path d="M205 64v46M118 66c-6 16-6 30 0 44" stroke="#6b170f" stroke-width="2" fill="none" opacity=".7"/>
    <path d="M176 77h16M282 76h16" stroke="#f3ead8" stroke-width="4" stroke-linecap="round" opacity=".85"/>
    <path d="M384 78c12 2 19 6 22 13l-22 1Z" fill="#ffe3a3"/>
    <path d="M14 82h16v11H13Z" fill="#f0a33a"/>
    <path d="M8 108h40M366 110h44" stroke="#3b302a" stroke-width="8" stroke-linecap="round"/>
    @foreach ([96, 322] as $x)
        <path d="M{{ $x - 37 }} 116a37 37 0 0 1 74 0Z" fill="#2a1410"/>
        <g class="hv-wheel">
            <circle cx="{{ $x }}" cy="116" r="29" fill="#221c19"/>
            <circle cx="{{ $x }}" cy="116" r="18" fill="#d9cdb8"/>
            <path d="M{{ $x }} 99v34M{{ $x - 17 }} 116h34M{{ $x - 12 }} 104l24 24M{{ $x + 12 }} 104l-24 24" stroke="#7a6c5e" stroke-width="3"/>
            <circle cx="{{ $x }}" cy="116" r="5" fill="#a52a1c"/>
        </g>
    @endforeach
</svg>
