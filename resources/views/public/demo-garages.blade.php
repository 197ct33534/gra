<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Bản xem thử theo gara</title>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/public-site.css') }}?v={{ @filemtime(public_path('css/public-site.css')) }}">
    <style>
        body { padding: 0 0 3rem; }
        .dg-head { padding: 2.25rem 0 1.25rem; }
        .dg-head h1 { font-size: clamp(1.7rem, 3vw, 2.3rem); letter-spacing: -.03em; line-height: 1.2; }
        .dg-head p { margin-top: .5rem; max-width: 70ch; color: var(--muted); }
        .dg-tools { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; gap: .75rem; padding: .75rem 0; background: var(--ivory); border-bottom: 1px solid var(--line); }
        .dg-tools > * { flex: 1 1 14rem; width: auto; min-height: 3rem; }
        .dg-count { flex: 1 1 100%; min-height: 0; font-size: .88rem; color: var(--muted); }
        .dg-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .5rem 2rem; align-items: center; padding: 1.1rem 0; border-bottom: 1px solid var(--line); }
        .dg-row[hidden] { display: none; }
        .dg-row h2 { font-size: 1.08rem; line-height: 1.35; letter-spacing: -.01em; }
        .dg-row p { font-size: .9rem; color: var(--muted); }
        .dg-row code { font-size: .8rem; overflow-wrap: anywhere; }
        .dg-open { display: flex; flex-wrap: wrap; gap: .5rem; }
        .dg-tag { display: inline-block; padding: .05rem .5rem; border: 1px solid var(--line); border-radius: 6px; font-size: .8rem; font-weight: 600; color: var(--charcoal-2); }
        @media (max-width: 760px) { .dg-row { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body>
<main class="wrap">
    <header class="dg-head">
        <h1>Bản xem thử theo gara</h1>
        <p>Mỗi gara có sẵn một website mang tên, địa chỉ và số điện thoại của họ. Có ảnh mặt tiền thì thả vào thư mục ghi dưới tên gara, đặt tên <b>mat-tien.jpg</b>; ảnh khác thả cùng chỗ sẽ vào mục Hình ảnh.</p>
        <p><a href="{{ url('/?gara=0') }}">Về bản mẫu {{ config('garage.name') }}</a></p>
    </header>
    @if (! $garages)
        <p>Chưa có gara nào. Chạy <code>php artisan garage:demo-import "đường dẫn file Excel"</code> để tạo.</p>
    @else
        <div class="dg-tools">
            <input class="input" id="dg-search" type="search" placeholder="Tìm tên, địa chỉ, số điện thoại" aria-label="Tìm gara">
            <select class="input" id="dg-province" aria-label="Tỉnh, thành">
                <option value="">Tất cả tỉnh, thành</option>
                @foreach (collect($garages)->pluck('province')->filter()->unique()->sort() as $province)<option>{{ $province }}</option>@endforeach
            </select>
            <select class="input" id="dg-web" aria-label="Tình trạng website">
                <option value="">Có hoặc chưa có website</option>
                <option value="0">Chưa có website</option>
                <option value="1">Đã có website hoặc mạng xã hội</option>
            </select>
            <p class="dg-count" id="dg-count" aria-live="polite">{{ count($garages) }} gara</p>
        </div>
        @foreach ($garages as $slug => $garage)
            <article class="dg-row" data-text="{{ Str::lower(Str::ascii($garage['full_name'].' '.$garage['address'])).' '.preg_replace('/\D/', '', $garage['phone']) }}" data-province="{{ $garage['province'] }}" data-web="{{ $garage['website'] ? 1 : 0 }}">
                <div>
                    <h2>{{ $garage['full_name'] }}</h2>
                    <p>{{ implode(' · ', array_filter([$garage['province'], $garage['address'], $garage['phone'], $garage['hours']])) }}</p>
                    <p>@if ($garage['website'])<span class="dg-tag">Đã có website</span> @endif<code>public/{{ \App\Support\DemoGarage::photoDir($slug) }}/</code></p>
                </div>
                <div class="dg-open">
                    @foreach (['classic', 'night', 'bento'] as $theme)
                        <a @class(['btn btn-sm', 'btn-primary' => $loop->first, 'btn-ghost' => ! $loop->first]) href="{{ url('/?gara='.$slug.'&theme='.$theme.'&trinh-chieu=1') }}" target="_blank" rel="noopener">{{ \App\Support\PublicTheme::info($theme)['name'] }}<span class="sr-only"> – {{ $garage['name'] }}</span></a>
                    @endforeach
                </div>
            </article>
        @endforeach
        <script>
            const rows = [...document.querySelectorAll('.dg-row')];
            const [search, province, web, count] = ['search', 'province', 'web', 'count'].map((id) => document.getElementById('dg-' + id));
            const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim();
            function filter() {
                const text = plain(search.value);
                const digits = /^[\d\s.+-]+$/.test(text) ? text.replace(/\D/g, '') : null;
                let shown = 0;
                rows.forEach((row) => {
                    const ok = row.dataset.text.includes(digits || text) && (!province.value || row.dataset.province === province.value) && (!web.value || row.dataset.web === web.value);
                    row.hidden = !ok;
                    shown += ok;
                });
                count.textContent = shown ? shown + ' gara' : 'Không có gara nào khớp. Thử bớt điều kiện lọc.';
            }
            [search, province, web].forEach((el) => el.addEventListener('input', filter));
        </script>
    @endif
</main>
</body>
</html>
