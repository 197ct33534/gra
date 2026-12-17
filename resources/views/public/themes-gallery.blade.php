@php
    use App\Support\PublicTheme;
    $themes = PublicTheme::all();
    $current = PublicTheme::current();
    $garageTitle = preg_match('/^gara\b/iu', $garage['name']) ? $garage['name'] : 'Gara ô tô '.$garage['name'];
@endphp
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <title>Mẫu giao diện website — {{ $garageTitle }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&family=Lora:ital,wght@1,500&display=swap" rel="stylesheet">
    <style>
        :root { --bg: #141210; --panel: #1c1916; --line: #34302c; --text: #f4efe8; --muted: #a89d92; --amber: #f0a33a; --red: #b3121f; }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 400 1rem/1.6 "Be Vietnam Pro", system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: inherit; }
        :focus-visible { outline: 3px solid var(--amber); outline-offset: 3px; border-radius: 6px; }
        .wrap { width: min(100% - 3rem, 84rem); margin-inline: auto; }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.25rem 0; border-bottom: 1px solid var(--line); }
        .mark { background: var(--red); color: #fff; font-weight: 800; font-style: italic; letter-spacing: -.045em; font-size: 1.2rem; padding: .4rem .75rem; border-radius: 4px; text-decoration: none; }
        .back { display: inline-flex; align-items: center; min-height: 44px; color: var(--muted); text-decoration: none; font-weight: 600; font-size: .92rem; }
        .back:hover { color: var(--text); }
        .intro { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 2rem 4rem; align-items: end; padding: clamp(3rem, 7vw, 5.5rem) 0 clamp(2.5rem, 5vw, 4rem); }
        .eyebrow { display: inline-flex; align-items: center; gap: .6rem; margin: 0 0 1rem; color: var(--amber); font-size: .76rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .eyebrow::before { content: ""; width: 1.75rem; height: 2px; background: currentColor; }
        h1 { margin: 0; font-size: clamp(2.4rem, 5vw, 4.4rem); line-height: 1.05; letter-spacing: -.045em; font-weight: 800; }
        h1 em { font-family: "Lora", Georgia, serif; font-weight: 500; letter-spacing: -.02em; color: var(--amber); }
        .intro p { margin: 0; color: var(--muted); max-width: 48ch; font-size: 1.05rem; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; padding-bottom: clamp(3rem, 7vw, 6rem); }
        .card { position: relative; display: grid; gap: 1.25rem; padding: 1rem 1rem 1.5rem; background: var(--panel); border: 1px solid var(--line); border-radius: 22px; transition: border-color .18s ease-out, transform .18s ease-out; }
        .card:hover { border-color: #5a524c; transform: translateY(-3px); }
        .card.is-on { border-color: var(--amber); }
        .stage { position: relative; aspect-ratio: 16 / 10; border-radius: 14px; overflow: hidden; background: #0b0a09; border: 1px solid var(--line); }
        .stage iframe { position: absolute; top: 0; left: 0; width: 1440px; height: 900px; border: 0; transform-origin: 0 0; pointer-events: none; }
        .phone { position: absolute; right: 1rem; bottom: -1px; width: 24%; aspect-ratio: 390 / 760; border-radius: 22px 22px 0 0; overflow: hidden; background: #0b0a09; border: 5px solid #0b0a09; border-bottom: 0; box-shadow: -18px 0 40px -18px rgb(0 0 0 / .7); }
        .phone iframe { position: absolute; top: 0; left: 0; width: 390px; height: 760px; border: 0; transform-origin: 0 0; pointer-events: none; }
        .badge { position: absolute; top: .9rem; left: .9rem; z-index: 2; padding: .25rem .65rem; border-radius: 999px; background: var(--amber); color: #1a1408; font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
        .meta { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .35rem 1.5rem; padding: 0 .5rem; align-items: start; }
        .meta h2 { margin: 0; font-size: 1.5rem; letter-spacing: -.03em; line-height: 1.2; display: flex; align-items: center; gap: .75rem; }
        .num { font: 600 .85rem/1 ui-monospace, Consolas, monospace; color: var(--muted); }
        .meta p { margin: 0; color: var(--muted); grid-column: 1; }
        .meta .aud { font-size: .88rem; color: #d8cfc5; }
        .meta .aud b { color: var(--muted); font-weight: 600; }
        .dots { display: flex; grid-column: 2; grid-row: 1; }
        .dots i { width: 22px; height: 22px; border-radius: 50%; border: 2px solid var(--panel); margin-left: -7px; }
        .actions { display: flex; flex-wrap: wrap; gap: .6rem; padding: 0 .5rem; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 44px; padding: .65rem 1.1rem; border-radius: 10px; font-weight: 700; font-size: .95rem; text-decoration: none; border: 1.5px solid var(--line); transition: background .15s ease-out, border-color .15s ease-out, color .15s ease-out; }
        .btn:hover { border-color: var(--text); }
        .btn-main { background: var(--text); color: #141210; border-color: var(--text); }
        .btn-main:hover { background: var(--amber); border-color: var(--amber); }
        .note { border-top: 1px solid var(--line); padding: 2rem 0 3rem; color: var(--muted); font-size: .92rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.5rem 3rem; }
        .note b { display: block; color: var(--text); margin-bottom: .2rem; }
        .meta .viewing { color: var(--amber); font-size: .82rem; font-weight: 700; }
        .frame-note { margin: -2.25rem 0 0; padding-bottom: clamp(3rem, 6vw, 5rem); color: var(--muted); font-size: .85rem; }
        .compare h2, .close h2 { margin: 0 0 1.25rem; font-size: clamp(1.6rem, 3vw, 2.4rem); letter-spacing: -.035em; line-height: 1.15; }
        .table-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 16px; }
        table { width: 100%; min-width: 44rem; border-collapse: collapse; font-size: .93rem; }
        th, td { padding: .95rem 1.1rem; text-align: left; vertical-align: top; border-bottom: 1px solid var(--line); }
        thead th { font-size: .74rem; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); background: var(--panel); }
        tbody tr:last-child > * { border-bottom: 0; }
        tbody th { white-space: nowrap; font-weight: 700; }
        tbody th small { display: block; margin-top: .25rem; color: var(--amber); font-size: .74rem; font-weight: 700; }
        td { color: #d8cfc5; }
        .dots-sm { display: inline-flex; vertical-align: -3px; margin-right: .6rem; }
        .dots-sm i { width: 16px; height: 16px; border-width: 2px; border-color: var(--bg); margin-left: -5px; }
        .close { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1.5rem 4rem; align-items: center; margin: clamp(3rem, 6vw, 5rem) 0; padding: clamp(1.5rem, 4vw, 2.75rem); border-radius: 22px; background: var(--amber); color: #1a1408; }
        .close .eyebrow { color: #1a1408; }
        .close h2 { margin: 0; color: #1a1408; }
        .close ul { margin: 0; padding: 0; list-style: none; display: grid; gap: .55rem; font-weight: 600; }
        .close li { display: flex; gap: .65rem; align-items: baseline; }
        .close li::before { content: "→"; font-weight: 800; }
        @media (max-width: 960px) { .grid, .intro, .note, .close { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 640px) { .wrap { width: min(100% - 2rem, 84rem); } .phone { width: 30%; } .meta { grid-template-columns: minmax(0, 1fr); } .dots { grid-column: 1; grid-row: auto; } .actions .btn { flex: 1 1 100%; } }
        @media (prefers-reduced-motion: reduce) { .card { transition: none; } .card:hover { transform: none; } }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <a class="mark" href="{{ url('/') }}">{{ $garage['name'] }}</a>
        <a class="back" href="{{ url('/') }}">← Về trang chủ đang xem</a>
    </header>

    <section class="intro">
        <div>
            <p class="eyebrow">Website cho gara</p>
            <h1>{{ count($themes) }} mẫu giao diện, <em>cùng một hệ thống.</em></h1>
        </div>
        <p>Mẫu nào cũng có đủ đặt lịch trực tuyến, bảng dịch vụ và giá, liên hệ, đánh giá, và nối thẳng vào phần mềm quản lý xưởng. Hai mẫu đầu là gợi ý của chúng tôi; đổi mẫu sau này không mất dữ liệu.</p>
    </section>

    <main class="grid">
        @foreach ($themes as $key => $theme)
            <article @class(['card', 'is-on' => $key === $current])>
                <div class="stage" data-scale>
                    @if ($theme['badge'])<span class="badge">{{ $theme['badge'] }}</span>@endif
                    <iframe src="{{ url('/') }}?theme={{ $key }}&amp;embed=1" title="Xem trước mẫu {{ $theme['name'] }} trên máy tính" loading="lazy" tabindex="-1" aria-hidden="true"></iframe>
                    <div class="phone" data-scale>
                        <iframe src="{{ url('/') }}?theme={{ $key }}&amp;embed=1" title="Xem trước mẫu {{ $theme['name'] }} trên điện thoại" loading="lazy" tabindex="-1" aria-hidden="true"></iframe>
                    </div>
                </div>
                <div class="meta">
                    <h2><span class="num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $theme['name'] }}</h2>
                    <span class="dots" aria-hidden="true">@foreach ($theme['swatches'] as $c)<i style="background: {{ $c }}"></i>@endforeach</span>
                    @if ($key === $current)<p class="viewing">Đang xem</p>@endif
                    <p>{{ $theme['tagline'] }}</p>
                    <p class="aud"><b>Hợp với:</b> {{ $theme['audience'] }}</p>
                    <p class="aud"><b>Điểm mạnh:</b> {{ $theme['strength'] }}</p>
                </div>
                <div class="actions">
                    <a class="btn btn-main" href="{{ url('/') }}?theme={{ $key }}&amp;trinh-chieu=1">Trình chiếu mẫu này →</a>
                    <a class="btn" href="{{ route('public.booking.create') }}?theme={{ $key }}&amp;trinh-chieu=1">Trang đặt lịch</a>
                </div>
            </article>
        @endforeach
    </main>
    <p class="frame-note">Khung điện thoại là trang thật thu nhỏ ở khổ 390px, không phải ảnh dựng.</p>

    <section class="compare" aria-labelledby="compare-title">
        <h2 id="compare-title">So sánh nhanh</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Mẫu</th><th scope="col">Hợp với</th><th scope="col">Điểm mạnh</th><th scope="col">Phong cách</th></tr></thead>
                <tbody>
                    @foreach ($themes as $key => $theme)
                        <tr>
                            <th scope="row"><span class="dots dots-sm" aria-hidden="true">@foreach ($theme['swatches'] as $c)<i style="background: {{ $c }}"></i>@endforeach</span>{{ $theme['name'] }}@if ($theme['badge'])<small>{{ $theme['badge'] }}</small>@endif</th>
                            <td>{{ $theme['audience'] }}</td>
                            <td>{{ $theme['strength'] }}</td>
                            <td>{{ $theme['tagline'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="close" aria-labelledby="close-title">
        <div>
            <p class="eyebrow">Chốt mẫu</p>
            <h2 id="close-title">Chọn một mẫu, gửi thông tin thật là lên website.</h2>
        </div>
        <ul>
            <li>Logo hoặc tên hiệu, màu nhận diện nếu có</li>
            <li>Ảnh thật của xưởng, đội thợ, thiết bị</li>
            <li>Hotline, Zalo, địa chỉ, giờ mở cửa (có làm Chủ nhật không)</li>
            <li>Danh sách dịch vụ và giá tham khảo, điều kiện bảo hành</li>
        </ul>
    </section>

    <footer class="note">
        <p><b>Chức năng giống nhau</b>Đặt lịch, chọn dịch vụ, gọi điện / Zalo, chỉ đường và các trang khách nhận qua link (báo giá, theo dõi xe, đánh giá) chạy như nhau ở mọi mẫu.</p>
        <p><b>Đổi mẫu không mất dữ liệu</b>Nội dung, giá và đánh giá dùng chung cho mọi mẫu; đổi mẫu là đổi cách trình bày.</p>
        <p><b>Dữ liệu minh họa</b>Thông tin gara, giá và nhận xét trong bản giới thiệu là dữ liệu minh họa.</p>
    </footer>
</div>
<script>
    // Thu nhỏ khung xem trước cho vừa ô (trang thật 1440px / điện thoại 390px).
    function fitFrames() {
        document.querySelectorAll('[data-scale]').forEach(function (box) {
            const frame = box.querySelector(':scope > iframe');
            if (frame) frame.style.transform = 'scale(' + box.clientWidth / parseFloat(getComputedStyle(frame).width) + ')';
        });
    }
    fitFrames();
    addEventListener('resize', fitFrames);
</script>
</body>
</html>
