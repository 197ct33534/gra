{{-- Dải cỏ / lúa: $n khóm từ x=-200 đến 1800, gốc ở $y, cao khoảng $h. $seed cố định để hình không đổi giữa các lần tải. --}}
@php
    $d = '';
    for ($i = 0; $i < $n; $i++) {
        $r = fn (int $k) => (sin(($seed + $i) * 12.9898 + $k * 78.233) * 43758.5453) - floor(sin(($seed + $i) * 12.9898 + $k * 78.233) * 43758.5453);
        $x = round(-200 + 2000 * ($i + $r(1)) / $n);
        foreach ([-1, -.35, .3, .95] as $k => $lean) {
            $height = round($h * (.6 + .5 * $r($k + 2)));
            $tip = round($lean * $h * .42);
            $d .= 'M'.($x + $k * 4).' '.$y.'q'.round($tip * .2).' '.-round($height * .7).' '.$tip.' '.-$height.'q'.round(-$tip * .5 + 5).' '.round($height * .5).' '.(7 - $tip).' '.$height.'Z';
        }
    }
@endphp
<path d="{{ $d }}" fill="{{ $fill }}"/>
