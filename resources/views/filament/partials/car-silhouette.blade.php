{{-- Dáng xe nhìn ngang, tô theo màu chữ (currentColor). $shape: sedan | suv | pickup. --}}
<svg viewBox="0 0 120 44" fill="none" aria-hidden="true" class="wb-car">
    @switch($shape)
        @case('pickup')
            <path fill="currentColor" d="M4 34V25c0-3 2-5 5-5.6l17-2.6L36.5 7.6C38 6.3 39.6 6 41.5 6H59c3 0 4.6 1.300 5.200 4L67 19h45c2 0 3.500 1.500 3.500 3.500V34z"/>
            <path class="wb-glass" d="M31 17.500 39 10c.8-.7 1.600-1 2.700-1H47v8.500zM50 9h8.300c1.300 0 2 .6 2.300 1.800l1.700 6.700H50z"/>
            @break
        @case('suv')
            <path fill="currentColor" d="M4 34V24.500c0-3 1.800-5 5-5.500l14-2.200L34 6.500C35.500 5 37 4.500 39 4.500h49c3 0 5 .8 7 3l8.500 9.500 7.500 1.500c3 .6 5 2.500 5 5.500v10z"/>
            <path class="wb-glass" d="M29 17 37.500 8.800c.8-.8 1.600-1.300 2.900-1.300H52V17zM55 7.500h18V17H55zM76 7.500h11.500c1.800 0 3 .5 4.200 1.900L98 17H76z"/>
            @break
        @default
            <path fill="currentColor" d="M4 34v-6.500c0-3.300 2-5.300 5.500-6l15.500-3L38 9.700C41 7.700 44 7 47.500 7H64c5 0 8.500 1.200 12 4l9.500 7.500 21 2.300c5.500.7 9 3.200 9 8V34z"/>
            <path class="wb-glass" d="M33 18.500 41.500 12c2-1.400 3.800-2 6.300-2H56v8.500zM59 10h5c3.500 0 6 .8 8.500 2.700l7 5.800H59z"/>
    @endswitch
    <circle class="wb-tyre" cx="28" cy="34" r="8.500"/><circle class="wb-rim" cx="28" cy="34" r="3.800"/>
    <circle class="wb-tyre" cx="93" cy="34" r="8.500"/><circle class="wb-rim" cx="93" cy="34" r="3.800"/>
</svg>
