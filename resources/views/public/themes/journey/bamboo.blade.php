{{-- Bụi tre: các thân [x, y ngọn, nghiêng], gốc ở y=$base. --}}
@foreach ($stems as $s => [$x, $top, $lean])
    <path d="M{{ $x }} {{ $base }}Q{{ $x + $lean * .2 }} {{ ($base + $top) / 2 }} {{ $x + $lean }} {{ $top }}" stroke="{{ $s % 2 ? '#7c8a4c' : '#5f7040' }}" stroke-width="{{ 13 - $s % 3 * 2 }}" fill="none"/>
    <path d="M{{ $x }} {{ $base }}Q{{ $x + $lean * .2 }} {{ ($base + $top) / 2 }} {{ $x + $lean }} {{ $top }}" stroke="#3f4d2c" stroke-width="{{ 14 - $s % 3 * 2 }}" stroke-dasharray="3 52" fill="none"/>
    @for ($i = 0; $i < 11; $i++)
        @php
            $t = .42 + $i * .056;
            $lx = $x + $lean * $t * $t;
            $ly = $base + ($top - $base) * $t;
            $side = $i % 2 ? 1 : -1;
            $len = 74 + ($i * 37 + $s * 19) % 46;
        @endphp
        <g fill="{{ ['#566b38', '#6f8245', '#465a30'][($i + $s) % 3] }}" transform="translate({{ round($lx) }} {{ round($ly) }}) scale({{ $side }} 1)">
            <path d="M0 0q{{ round($len * .6) }}-16 {{ $len }} 22q-{{ round($len * .5) }}-8-{{ $len }}-22Z"/>
            <path d="M0 0q{{ round($len * .5) }} 6 {{ round($len * .7) }} 52q-{{ round($len * .45) }}-20-{{ round($len * .7) }}-52Z"/>
            <path d="M0 0q{{ round($len * .4) }}-34 {{ round($len * .85) }}-24q-{{ round($len * .4) }} 14-{{ round($len * .85) }} 24Z"/>
        </g>
    @endfor
@endforeach
