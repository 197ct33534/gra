{{--
    Bản demo: cho khách bấm thử luồng thật thay vì chỉ xem minh họa (PublicTheme::demoLinks).
    Dùng biến màu của mẫu đang chọn nên tự hợp với mọi mẫu. Website thật của gara không hiện khối này.
--}}
@if ($demo = $demoLinks ?? \App\Support\PublicTheme::demoLinks())
    <section class="demo-flow" aria-labelledby="demo-flow-title">
        <div class="demo-flow-in">
            <div class="demo-flow-head">
                @if (!isset($demo['admin']))
                    <p class="demo-flow-kicker">Toyota Vios · DEMO-01</p>
                    <h2>Thay dầu và kiểm tra phanh</h2>
                    <p>Xem báo giá đã duyệt và tiến độ của cùng một xe. Hai màn hình minh họa chỉ cho phép xem.</p>
                @else
                <p class="demo-flow-kicker">Bấm thử như khách của gara</p>
                <h2 id="demo-flow-title">Không chỉ là hình minh họa: đây là các màn hình thật.</h2>
                <p>Khách nhận các link này qua tin nhắn. Mọi thao tác ghi thẳng vào phần mềm quản lý xưởng.</p>
                @endif
            </div>
            <div class="demo-flow-links">
                @if ($demo['quote'])
                    <a href="{{ $demo['quote'] }}" target="_blank" rel="noopener"><small>01 · Khách nhận</small><b>{{ isset($demo['admin']) ? 'Báo giá từng khoản, duyệt trên điện thoại' : 'Xem tiền công và phụ tùng' }}</b><span aria-hidden="true">↗</span></a>
                @endif
                @if ($demo['status'])
                    <a href="{{ $demo['status'] }}" target="_blank" rel="noopener"><small>02 · Khách theo dõi</small><b>Tiến độ sửa xe theo từng bước</b><span aria-hidden="true">↗</span></a>
                @endif
                @isset($demo['admin'])
                <a href="{{ $demo['admin'] }}" target="_blank" rel="noopener"><small>03 · Gara quản lý</small><b>Tiếp nhận, điều phối thợ, kho, thu tiền</b><span aria-hidden="true">↗</span></a>
                @endisset
            </div>
        </div>
    </section>
    <style>
        .demo-flow { padding: clamp(3rem, 6vw, 4.5rem) 0; }
        .demo-flow-in { width: min(100% - 2.5rem, 76rem); margin-inline: auto; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 1.5rem 3rem; align-items: center; padding: clamp(1.5rem, 3.5vw, 2.5rem); border: 1px dashed var(--red); border-radius: var(--radius-lg, 20px); background: var(--paper, #fff); }
        .demo-flow-kicker { margin: 0 0 .6rem; font-size: .76rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--red); }
        .demo-flow h2 { margin: 0; font-size: clamp(1.4rem, 2.4vw, 1.9rem); line-height: 1.2; letter-spacing: -.03em; color: var(--charcoal); text-wrap: balance; }
        .demo-flow-head > p:last-child { margin: .75rem 0 0; color: var(--muted); font-size: .95rem; }
        .demo-flow-links { display: grid; gap: .6rem; }
        .demo-flow-links a { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .1rem 1rem; align-items: center; min-height: 44px; padding: .9rem 1.1rem; border: 1px solid var(--line); border-radius: 14px; background: var(--ivory); color: var(--charcoal); text-decoration: none; transition: border-color .18s ease-out, transform .18s ease-out; }
        .demo-flow-links a:hover { border-color: var(--red); transform: translateX(3px); }
        .demo-flow-links small { grid-column: 1; font-size: .74rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .demo-flow-links b { grid-column: 1; font-weight: 700; line-height: 1.35; }
        .demo-flow-links span { grid-column: 2; grid-row: 1 / span 2; font-size: 1.25rem; color: var(--red); }
        @media (max-width: 860px) { .demo-flow-in { grid-template-columns: minmax(0, 1fr); } }
        @media (prefers-reduced-motion: reduce) { .demo-flow-links a { transition: none; } .demo-flow-links a:hover { transform: none; } }
    </style>
@endif
