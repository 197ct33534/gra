{{--
    Hình minh họa xưởng (SVG tự vẽ, không phải ảnh của gara). Khi có ảnh thật của xưởng, đặt file vào
    public/images/trung-nghia-xuong.jpg: trang chủ sẽ dùng ảnh đó thay cho hình này.
--}}
<svg viewBox="0 0 600 500" role="img" aria-labelledby="hero-illus-title" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
    <title id="hero-illus-title">Hình minh họa: ô tô được nâng trên cầu trong xưởng sửa chữa</title>
    <defs>
        <linearGradient id="hi-wall" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#2f2a27"/>
            <stop offset="1" stop-color="#23201e"/>
        </linearGradient>
        <linearGradient id="hi-floor" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#3a3532"/>
            <stop offset="1" stop-color="#1b1917"/>
        </linearGradient>
        <linearGradient id="hi-car" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#d7263a"/>
            <stop offset="1" stop-color="#9c0f1c"/>
        </linearGradient>
        <linearGradient id="hi-glass" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#cfe0ea"/>
            <stop offset="1" stop-color="#7f97a6"/>
        </linearGradient>
        <radialGradient id="hi-light" cx=".5" cy="0" r=".9">
            <stop offset="0" stop-color="#fff4dc" stop-opacity=".28"/>
            <stop offset="1" stop-color="#fff4dc" stop-opacity="0"/>
        </radialGradient>
    </defs>

    {{-- Tường, sàn --}}
    <rect width="600" height="500" fill="url(#hi-wall)"/>
    <rect y="372" width="600" height="128" fill="url(#hi-floor)"/>
    <g stroke="#4a443f" stroke-width="2" opacity=".7">
        <line x1="0" y1="372" x2="600" y2="372"/>
        <line x1="300" y1="372" x2="120" y2="500"/>
        <line x1="300" y1="372" x2="480" y2="500"/>
        <line x1="300" y1="372" x2="-60" y2="470"/>
        <line x1="300" y1="372" x2="660" y2="470"/>
    </g>
    <rect x="0" y="150" width="600" height="10" fill="#b3121f"/>

    {{-- Đèn trần --}}
    <g>
        <rect x="120" y="22" width="120" height="8" rx="4" fill="#efe6d8"/>
        <rect x="360" y="22" width="120" height="8" rx="4" fill="#efe6d8"/>
        <path d="M100 30 L260 30 L330 372 L30 372 Z" fill="url(#hi-light)"/>
        <path d="M340 30 L500 30 L570 372 L270 372 Z" fill="url(#hi-light)"/>
    </g>

    {{-- Bảng treo dụng cụ --}}
    <g transform="translate(36 58)">
        <rect width="150" height="78" rx="6" fill="#3d3733"/>
        <g fill="#56504a">
            @for ($r = 0; $r < 4; $r++)
                @for ($c = 0; $c < 8; $c++)
                    <circle cx="{{ 12 + $c * 18 }}" cy="{{ 12 + $r * 18 }}" r="2"/>
                @endfor
            @endfor
        </g>
        <g fill="#d9cfc2">
            <path d="M22 16 h8 v38 h-8 z M18 10 a8 8 0 1 1 16 0 l-4 6 h-8 z"/>
            <path d="M52 14 h6 v44 h-6 z M48 14 h14 v8 h-14 z"/>
            <path d="M82 18 h5 v40 h-5 z M79 12 h11 v9 h-11 z" fill="#b3121f"/>
            <path d="M108 16 h10 v12 l-3 26 h-4 l-3 -26 z"/>
            <path d="M130 14 h6 v42 h-6 z M126 50 h14 v8 h-14 z"/>
        </g>
    </g>

    {{-- Chồng lốp --}}
    <g transform="translate(486 262)">
        <ellipse cx="44" cy="100" rx="44" ry="12" fill="#161412"/>
        @foreach ([0, 30, 60] as $y)
            <rect x="0" y="{{ 80 - $y }}" width="88" height="26" rx="12" fill="#1c1a18"/>
            <rect x="8" y="{{ 86 - $y }}" width="72" height="4" rx="2" fill="#34302c"/>
        @endforeach
    </g>

    {{-- Tủ đồ nghề --}}
    <g transform="translate(400 300)">
        <rect width="70" height="64" rx="5" fill="#b3121f"/>
        <rect x="6" y="8" width="58" height="14" rx="2" fill="#8c0d18"/>
        <rect x="6" y="26" width="58" height="14" rx="2" fill="#8c0d18"/>
        <rect x="6" y="44" width="58" height="14" rx="2" fill="#8c0d18"/>
        <rect x="26" y="13" width="18" height="4" rx="2" fill="#efe6d8"/>
        <rect x="26" y="31" width="18" height="4" rx="2" fill="#efe6d8"/>
        <rect x="26" y="49" width="18" height="4" rx="2" fill="#efe6d8"/>
        <circle cx="10" cy="70" r="5" fill="#161412"/>
        <circle cx="60" cy="70" r="5" fill="#161412"/>
    </g>

    {{-- Cầu nâng 2 trụ --}}
    <g>
        <rect x="58" y="176" width="26" height="200" rx="3" fill="#57504a"/>
        <rect x="64" y="176" width="6" height="200" fill="#6b635c"/>
        <rect x="46" y="368" width="50" height="10" rx="2" fill="#3a3532"/>
        <rect x="374" y="176" width="26" height="200" rx="3" fill="#57504a"/>
        <rect x="380" y="176" width="6" height="200" fill="#6b635c"/>
        <rect x="362" y="368" width="50" height="10" rx="2" fill="#3a3532"/>
        <rect x="58" y="168" width="342" height="10" rx="3" fill="#4a443f"/>
        <rect x="80" y="296" width="96" height="8" rx="3" fill="#f0a33a"/>
        <rect x="290" y="296" width="90" height="8" rx="3" fill="#f0a33a"/>
    </g>

    {{-- Ô tô (nhìn ngang) đang được nâng --}}
    <g transform="translate(84 196)">
        <ellipse cx="148" cy="118" rx="150" ry="6" fill="#000" opacity=".25"/>
        <path d="M6 76 C 8 58 22 52 44 48 L 86 42 C 104 22 126 8 160 6 L 208 6 C 236 8 254 22 270 42 L 286 46 C 300 50 304 62 304 76 L 304 90 C 304 98 298 102 290 102 L 14 102 C 8 102 4 96 4 90 Z" fill="url(#hi-car)"/>
        <path d="M96 44 C 112 26 130 16 156 15 L 166 15 L 166 44 Z" fill="url(#hi-glass)"/>
        <path d="M176 15 L 206 15 C 228 17 244 28 258 44 L 176 44 Z" fill="url(#hi-glass)"/>
        <rect x="168" y="14" width="6" height="32" fill="#9c0f1c"/>
        <path d="M14 70 H 296" stroke="#ffffff" stroke-opacity=".18" stroke-width="2"/>
        <rect x="150" y="56" width="18" height="4" rx="2" fill="#efe6d8" opacity=".8"/>
        <rect x="232" y="56" width="18" height="4" rx="2" fill="#efe6d8" opacity=".8"/>
        <path d="M290 58 h12 v10 h-12 z" fill="#ffd9a0"/>
        <path d="M4 60 h10 v12 h-10 z" fill="#ff6b6b"/>
        @foreach ([70, 238] as $x)
            <g transform="translate({{ $x }} 102)">
                <circle r="30" fill="#161412"/>
                <circle r="19" fill="#4a443f"/>
                <circle r="19" fill="none" stroke="#8e857c" stroke-width="2"/>
                <circle r="5" fill="#b3aba2"/>
                <g stroke="#8e857c" stroke-width="3" stroke-linecap="round">
                    <line x1="0" y1="-14" x2="0" y2="14"/>
                    <line x1="-14" y1="0" x2="14" y2="0"/>
                </g>
            </g>
        @endforeach
    </g>

    {{-- Kích đứng dưới gầm xe --}}
    <g>
        <rect x="216" y="316" width="10" height="56" fill="#6b635c"/>
        <rect x="204" y="366" width="34" height="8" rx="2" fill="#3a3532"/>
        <rect x="208" y="308" width="26" height="8" rx="2" fill="#f0a33a"/>
    </g>
</svg>
