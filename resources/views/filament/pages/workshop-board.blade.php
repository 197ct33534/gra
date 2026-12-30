<x-filament-panels::page>
    @php
        $board = $this->getBoard();
        $totals = $this->getTotals($board);
        $lifts = \App\Services\WorkshopBoardService::liftMap(array_map(fn (array $column) => $column['orders'], $board));
        $busyLifts = collect($lifts)->filter->isNotEmpty()->count();
        $columnLabels = \App\Services\WorkshopBoardService::columns();
        $liftBays = config('garage.lift_bays', []);
        $timezone = (string) config('garage.timezone');
        $viewer = \App\Models\User::current();
        $showMoney = \App\Models\User::currentCanSeeMoney();
        $showPhone = \App\Models\User::currentCanSeeCustomerPhone();
        // Điện thoại chỉ hiện 1 cột: mở trang là thấy ngay cột đầu tiên có xe.
        $defaultColumn = collect($board)->filter(fn (array $column): bool => $column['orders']->isNotEmpty())->keys()->first()
            ?? array_key_first($board);
    @endphp

    <style>
        .wb { --st: var(--gv-muted); display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
        .wb *, .wb *::before, .wb *::after { box-sizing: border-box; }
        .wb [data-stage=diagnosing] { --st: #64748b; }
        .wb [data-stage=quoted] { --st: #0e7490; }
        .wb [data-stage=in_progress] { --st: var(--gv-pick); }
        .wb [data-stage=waiting_parts] { --st: #c2570c; }
        .wb [data-stage=qc] { --st: #15803d; }
        .dark .wb [data-stage=diagnosing] { --st: #94a3b8; }
        .dark .wb [data-stage=quoted] { --st: #22d3ee; }
        .dark .wb [data-stage=in_progress] { --st: var(--primary-400); }
        .dark .wb [data-stage=waiting_parts] { --st: #fb923c; }
        .dark .wb [data-stage=qc] { --st: #4ade80; }

        /* ---------- Dải số liệu ---------- */
        .wb-band { display: flex; align-items: stretch; flex-wrap: wrap; background: var(--garage-banner, #102e59); color: #fff; border-radius: 16px; padding: 16px 6px; row-gap: 12px; }
        .wb-kpi { padding: 2px 15px; border-left: 1px solid rgb(255 255 255 / .18); display: grid; align-content: center; gap: 2px; }
        .wb-kpi:first-child { border-left: 0; }
        .wb-kpi dt { font-size: 12.5px; color: #cfe0f8; white-space: nowrap; }
        .wb-kpi dd { margin: 0; font-size: 24px; line-height: 1.15; font-weight: 750; letter-spacing: -.02em; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .wb-kpi:first-child dd { font-size: 40px; line-height: 1; }
        .wb-kpi.is-alert dd { color: #fecaca; }
        .wb-kpi.is-alert dd::before { content: ""; display: inline-block; width: 9px; height: 9px; margin-right: 8px; border-radius: 50%; background: #f87171; vertical-align: middle; animation: wb-pulse 1.8s infinite; }
        .wb-screen { margin: auto 10px auto auto; white-space: nowrap; display: inline-flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 14px; border: 1px solid rgb(255 255 255 / .4); border-radius: 10px; color: #fff; font-size: 13.5px; font-weight: 650; transition: background-color .16s ease-out; }
        .wb-screen:hover { background: rgb(255 255 255 / .12); }
        .wb-screen:focus-visible, .wb-lift:focus-visible { outline: 3px solid var(--primary-400); outline-offset: 2px; }
        .wb-screen svg { width: 17px; height: 17px; }
        .wb-clock { display: none; }

        /* ---------- Sơ đồ cầu nâng ---------- */
        .wb-title { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 0 2px 8px; font-size: 15px; font-weight: 700; color: var(--gv-ink); }
        .wb-title small { font-size: 13px; font-weight: 500; color: var(--gv-muted); }
        .wb-lifts { display: grid; grid-template-columns: repeat(auto-fit, minmax(126px, 1fr)); gap: 1px; background: var(--gv-line); border: 1px solid var(--gv-line); border-radius: 16px; overflow: hidden; }
        .wb-lift { position: relative; display: grid; grid-template-rows: 20px 86px auto; align-content: start; gap: 4px; width: 100%; text-align: left; background: var(--gv-panel); padding: 10px 12px 12px; transition: background-color .16s ease-out; }
        button.wb-lift:hover { background: var(--gv-pick-soft); }
        .wb-lift.wb-over { background: var(--gv-pick-soft); box-shadow: inset 0 0 0 2px var(--gv-pick); }
        .wb-lift-no { display: flex; justify-content: space-between; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 700; color: var(--gv-ink-2); }
        .wb-lift-no span { flex: none; white-space: nowrap; }
        .wb-lift-no em { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-style: normal; font-size: 11.5px; font-weight: 650; color: var(--st); }
        .wb-lift-no em.is-clash { color: var(--gv-danger); }
        .wb-bay { position: relative; border-bottom: 3px solid var(--gv-line-strong); }
        .wb-bay::before, .wb-bay::after { content: ""; position: absolute; bottom: 0; width: 5px; height: 72px; background: var(--gv-line-strong); border-radius: 2px 2px 0 0; }
        .wb-bay::before { left: 4%; } .wb-bay::after { right: 4%; }
        .wb-hoist { position: absolute; left: 7%; right: 7%; bottom: 0; color: var(--st); transition: bottom .5s cubic-bezier(.3,.8,.3,1); }
        .wb-hoist::after { content: ""; position: absolute; left: -4%; right: -4%; bottom: -3px; height: 4px; border-radius: 2px; background: var(--gv-ink-2); }
        .wb-lift.is-up .wb-hoist { bottom: 26px; }
        .wb-lift.is-empty .wb-hoist { height: 3px; }
        .wb-lift.is-empty .wb-hoist::after { background: var(--gv-line-strong); }
        .wb-car { display: block; width: 100%; max-width: 128px; margin: 0 auto; }
        .wb-glass { fill: color-mix(in srgb, var(--gv-panel) 78%, var(--st)); }
        .wb-tyre { fill: var(--gv-ink); stroke: var(--gv-panel); stroke-width: 2; }
        .wb-rim { fill: var(--gv-line-strong); }
        .dark .wb-tyre { fill: #05080f; stroke: var(--gv-line-strong); stroke-width: 1.5; }
        .wb-lift-info { min-height: 58px; margin-top: 6px; font-size: 12.5px; line-height: 1.4; color: var(--gv-muted); }
        .wb-lift-info b { display: block; color: var(--gv-ink); font: 750 15px/1.3 ui-monospace, "Cascadia Mono", Consolas, monospace; letter-spacing: .02em; }
        .wb-lift-info b.wb-lift-also { color: var(--gv-danger); }
        .wb-who { display: inline-flex; align-items: center; gap: 6px; color: var(--gv-ok); font-weight: 650; }
        .wb-who::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; animation: wb-pulse 1.8s infinite; }

        /* ---------- Cột ---------- */
        .wb-board { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; align-items: stretch; }
        .wb-board * { min-width: 0; overflow-wrap: anywhere; }
        .wb-col { background: var(--gv-sunken); border-top: 3px solid var(--st); border-radius: 12px; padding: 10px; min-height: 220px; display: flex; flex-direction: column; gap: 10px; transition: background-color .15s, outline-color .15s; outline: 2px dashed transparent; }
        .wb-col.wb-over { background: var(--gv-pick-soft); outline-color: var(--gv-pick); }
        .wb-col-head { padding: 0 2px; }
        .wb-col-head > div { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; font-weight: 700; font-size: 14px; line-height: 1.35; color: var(--gv-ink); }
        .wb-col-head small { font-size: 12px; color: var(--gv-muted); font-variant-numeric: tabular-nums; }
        .wb-count { flex: none; min-width: 24px; text-align: center; background: var(--gv-panel); border-radius: 999px; padding: 1px 8px; font-size: 12.5px; font-weight: 750; color: var(--st); border: 1px solid var(--gv-line); }

        /* ---------- Thẻ xe ---------- */
        .wb-card { background: var(--gv-panel); border: 1px solid var(--gv-line); border-radius: 12px; padding: 11px 12px 10px; cursor: grab; user-select: none; transition: border-color .16s ease-out, transform .16s ease-out; }
        .wb-card:hover { border-color: var(--st); transform: translateY(-1px); }
        .wb-card:active { cursor: grabbing; }
        .wb-card.wb-late { border-color: color-mix(in srgb, var(--gv-danger) 60%, var(--gv-line)); }
        .wb-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px; }
        .wb-plate { display: inline-block; background: #f8fafc; color: #111827; font: 800 16px/1.25 ui-monospace, "Cascadia Mono", Consolas, monospace; letter-spacing: .02em; padding: 3px 8px; border-radius: 5px; white-space: nowrap; border: 2px solid #111827; box-shadow: 0 0 0 1px var(--gv-line-strong); }
        .wb-model { font-weight: 700; font-size: 14px; margin-top: 7px; color: var(--gv-ink); }
        .wb-sub { font-size: 12.5px; color: var(--gv-muted); }
        .wb-phone { white-space: nowrap; margin-left: 4px; font-variant-numeric: tabular-nums; }
        .wb-work { margin-top: 7px; font-size: 13px; line-height: 1.45; color: var(--gv-ink-2); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .wb-due { margin-top: 9px; display: flex; justify-content: space-between; align-items: baseline; gap: 8px; font-size: 12.5px; color: var(--gv-muted); }
        .wb-due b { font-size: 13px; color: var(--gv-ink); font-variant-numeric: tabular-nums; }
        .wb-due span { flex: none; white-space: nowrap; }
        .is-late > .wb-due b, .is-late.wb-lift-due { color: var(--gv-danger); }
        .is-soon > .wb-due b, .is-soon.wb-lift-due { color: var(--gv-warn); }
        .wb-bar { height: 4px; margin-top: 5px; border-radius: 2px; background: var(--gv-line); overflow: hidden; }
        .wb-bar i { display: block; height: 100%; border-radius: 2px; background: var(--st); }
        .is-late > .wb-bar i { background: var(--gv-danger); }
        .is-soon > .wb-bar i { background: var(--gv-warn); }
        .wb-tags { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; }
        .wb-foot { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 9px; padding-top: 8px; border-top: 1px solid var(--gv-line); font-size: 12.5px; color: var(--gv-muted); }
        .wb-total { display: block; font-size: 14px; font-weight: 750; color: var(--gv-ink); font-variant-numeric: tabular-nums; }
        .wb-crew { display: flex; flex: none; }
        .wb-crew span { display: grid; place-items: center; width: 28px; height: 28px; margin-left: -6px; border-radius: 50%; border: 2px solid var(--gv-panel); background: var(--gv-line); color: var(--gv-ink-2); font-size: 10.5px; font-weight: 750; }
        .wb-crew span.is-on { background: #15803d; color: #fff; }
        .wb-move { width: 100%; margin-top: 8px; font-size: 12.5px; border: 1px solid var(--gv-line-strong); border-radius: 7px; padding: 5px 22px 5px 8px; background-color: var(--gv-panel); color: var(--gv-ink-2); }
        .wb-empty { color: var(--gv-muted); font-size: 13px; text-align: center; padding: 28px 0; }
        .wb-hint { font-size: 13px; color: var(--gv-muted); margin: 0 2px; }
        .wb-hint-phone { display: none; }
        .wb-tabs { display: none; }
        @keyframes wb-pulse { 0% { box-shadow: 0 0 0 0 color-mix(in srgb, currentColor 45%, transparent); } 70%, 100% { box-shadow: 0 0 0 7px transparent; } }
        @media (prefers-reduced-motion: reduce) { .wb *, .wb *::before { animation: none !important; transition: none !important; } }

        @media (min-width: 768px) and (max-width: 1350px) { html:not(.wb-tv) .wb-board { grid-template-columns: repeat(3, minmax(0, 1fr)); } html:not(.wb-tv) .wb-kpi.is-money { border-left: 0; } }

        /* ---------- Màn hình xưởng (TV): ẩn menu, chữ to, bỏ ô thao tác ---------- */
        .wb-tv :is(.fi-sidebar, .fi-topbar-ctn, .fi-topbar, .fi-header, .fi-sidebar-close-overlay) { display: none !important; }
        .wb-tv .fi-main { padding: 18px 22px !important; max-width: none !important; }
        .wb-tv .fi-page-header-main-ctn { padding-block: 0 !important; }
        .wb-tv .wb-hint, .wb-tv .wb-move, .wb-tv .wb-title small { display: none; }
        .wb-tv .wb-clock { display: block; margin: auto 8px auto auto; font-size: 34px; font-weight: 750; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
        .wb-tv .wb-screen { margin-left: 8px; }
        .wb-tv .wb-plate { font-size: 19px; }

        /* ---------- Điện thoại: một cột chiếm hết bề ngang, đổi cột bằng thanh chọn ---------- */
        @media (max-width: 767px) {
            .wb { gap: 14px; }
            .wb-band { display: grid; grid-template-columns: repeat(3, 1fr); padding: 14px 4px; row-gap: 12px; }
            .wb-kpi { padding: 0 12px; }
            .wb-kpi:nth-of-type(3n+1) { border-left: 0; }
            .wb-kpi dt { white-space: normal; font-size: 12px; }
            .wb-kpi dd, .wb-kpi:first-child dd { font-size: 23px; line-height: 1.15; }
            .wb-kpi.is-money { grid-column: 1 / -1; border-left: 0; border-top: 1px solid rgb(255 255 255 / .18); padding-top: 10px; }
            .wb-screen { display: none; }
            .wb-lifts { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; }
            .wb-lift { flex: 0 0 158px; scroll-snap-align: start; }
            .wb-tabs { display: flex; gap: 6px; overflow-x: auto; padding: 2px 0; scrollbar-width: none; }
            .wb-tabs::-webkit-scrollbar { display: none; }
            .wb-tab { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--gv-line-strong); background: var(--gv-panel); color: var(--gv-ink-2); border-radius: 999px; padding: 8px 12px; font-size: 14px; font-weight: 600; white-space: nowrap; min-height: 44px; }
            .wb-tab .wb-count { border: 0; background: var(--gv-sunken); }
            .wb-tab.wb-tab-on { background: var(--gv-pick); border-color: var(--gv-pick); color: var(--gv-on-pick); }
            .wb-tab.wb-tab-on .wb-count { background: #fff; color: #1e293b; }
            .wb-board { display: block; }
            .wb-col { display: none; min-height: 0; padding: 8px; }
            .wb-col.wb-active { display: flex; }
            .wb-col-head > div { display: none; }
            .wb-card { cursor: default; padding: 13px; }
            .wb-card:hover { transform: none; }
            .wb-plate { font-size: 21px; }
            .wb-work, .wb-model { font-size: 15px; }
            .wb-sub, .wb-due, .wb-foot { font-size: 13.5px; }
            .wb-move { font-size: 15px; min-height: 44px; }
            .wb-hint-desktop, .wb-title small { display: none; }
            .wb-hint-phone { display: block; }
        }
    </style>

    @include('filament.partials.workshop-realtime')

    <div
        class="wb"
        wire:poll.30s
        x-data="{
            over: null,
            col: '{{ $defaultColumn }}',
            clock: '',
            {{-- Chỉ nhận thẻ xe của bảng này: chữ, ảnh hay tệp kéo từ nơi khác không có dấu riêng nên bị bỏ qua. --}}
            dropped(event) { this.over = null; return parseInt(event.dataTransfer.getData('application/x-gara-order')) || null },
            tick() { this.clock = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit', timeZone: '{{ $timezone }}' }) },
            tv(on) { document.documentElement.classList.toggle('wb-tv', on) },
            screen() {
                const on = ! document.documentElement.classList.contains('wb-tv');
                this.tv(on);
                on ? document.documentElement.requestFullscreen?.().catch(() => {}) : (document.fullscreenElement && document.exitFullscreen());
            },
        }"
        x-init="tick(); setInterval(() => tick(), 10000)"
        x-on:fullscreenchange.document="if (! document.fullscreenElement) tv(false)"
        x-on:livewire:navigating.document="tv(false)"
    >
        <div class="wb-band">
            <dl class="wb-kpi"><dt>Xe trong xưởng</dt><dd>{{ $totals['cars'] }}</dd></dl>
            <dl class="wb-kpi"><dt>Đang sửa</dt><dd>{{ $totals['working'] }}</dd></dl>
            <dl class="wb-kpi"><dt>Hẹn giao hôm nay</dt><dd>{{ $totals['today'] }}</dd></dl>
            <dl class="wb-kpi {{ $totals['late'] > 0 ? 'is-alert' : '' }}"><dt>Quá giờ hẹn</dt><dd>{{ $totals['late'] }}</dd></dl>
            <dl class="wb-kpi"><dt>Chờ phụ tùng</dt><dd>{{ $totals['waiting'] }}</dd></dl>
            <dl class="wb-kpi"><dt>Cầu đang dùng</dt><dd>{{ $busyLifts }}/{{ count($lifts) }}</dd></dl>
            @if ($showMoney)
                <dl class="wb-kpi is-money"><dt>Giá trị đang làm</dt><dd>{{ \App\Filament\Pages\WorkshopBoard::money($totals['value']) }}</dd></dl>
            @endif
            <span class="wb-clock" x-text="clock" aria-hidden="true"></span>
            <button type="button" class="wb-screen" x-on:click="screen()">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3H3v4M13 3h4v4M7 17H3v-4M13 17h4v-4"/></svg>
                Màn hình xưởng
            </button>
        </div>

        <section aria-label="Sơ đồ cầu nâng">
            <h2 class="wb-title">Cầu nâng <small>Kéo thẻ xe thả vào cầu để xếp cầu</small></h2>
            <div class="wb-lifts">
                @foreach ($lifts as $bay => $cars)
                    @php
                        $order = $cars->first();
                        $card = $order ? new \App\Support\WorkshopCard($order) : null;
                        $stage = $order ? \App\Services\WorkshopBoardService::columnFor($order) : null;
                    @endphp
                    <button
                        type="button"
                        wire:key="lift-{{ $bay }}"
                        class="wb-lift {{ $card ? '' : 'is-empty' }} {{ $stage === 'in_progress' ? 'is-up' : '' }}"
                        @if ($stage) data-stage="{{ $stage }}" @endif
                        x-bind:class="{ 'wb-over': over === 'lift-{{ $loop->index }}' }"
                        x-on:dragover.prevent="over = 'lift-{{ $loop->index }}'"
                        x-on:dragleave="if (! $el.contains($event.relatedTarget)) over = null"
                        x-on:drop.prevent="const id = dropped($event); if (id) $wire.assignLift(id, @js($bay))"
                        @if ($order)
                            wire:click="mountAction('viewOrder', { order: {{ $order->id }} })"
                            aria-label="{{ $bay }}: {{ $cars->map(fn ($car): string => (new \App\Support\WorkshopCard($car))->plate())->implode(' và ') }}, {{ $columnLabels[$stage] }}. Xem chi tiết"
                        @else
                            aria-label="{{ $bay }}: trống"
                        @endif
                    >
                        <span class="wb-lift-no">
                            <span>{{ $bay }}</span>
                            @if ($cars->count() > 1)
                                <em class="is-clash">Trùng cầu</em>
                            @elseif ($card)
                                <em>{{ $order->needs_restock ? 'Chờ đồ' : $order->status->getLabel() }}</em>
                            @endif
                        </span>
                        <span class="wb-bay"><span class="wb-hoist">
                            @if ($card) @include('filament.partials.car-silhouette', ['shape' => $card->shape()]) @endif
                        </span></span>
                        <span class="wb-lift-info">
                            @if ($card)
                                <b>{{ $card->plate() }}</b>
                                @if ($cars->count() > 1)
                                    <b class="wb-lift-also">+ {{ $cars->skip(1)->map(fn ($other): string => (new \App\Support\WorkshopCard($other))->plate())->implode(', ') }}</b>
                                @endif
                                <span class="wb-lift-due is-{{ $card->tone() }}">{{ $card->dueLabel() }}</span><br>
                                @if ($card->workingNames() !== [])
                                    <span class="wb-who">{{ collect($card->workingNames())->map(fn (string $name): string => \App\Support\WorkshopCard::shortName($name))->implode(', ') }} đang làm</span>
                                @else
                                    {{ $card->name() }}
                                @endif
                            @else
                                Trống, nhận xe được ngay
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
        </section>

        <div class="wb-hint wb-hint-desktop">Kéo thẻ xe sang cột khác để đổi bước. Bấm đúp vào thẻ để xem nhanh lệnh.</div>
        <div class="wb-hint wb-hint-phone">Chạm tên cột để xem xe ở bước đó. Đổi bước bằng ô "Điều phối xe…" dưới mỗi thẻ.</div>

        <nav class="wb-tabs" role="tablist" aria-label="Chọn cột">
            @foreach ($board as $key => $column)
                <button
                    type="button"
                    role="tab"
                    class="wb-tab"
                    data-stage="{{ $key }}"
                    data-wb-tab="{{ $key }}"
                    x-bind:class="{ 'wb-tab-on': col === '{{ $key }}' }"
                    x-bind:aria-selected="col === '{{ $key }}'"
                    x-on:click="col = '{{ $key }}'"
                >
                    {{ $column['label'] }}
                    <span class="wb-count">{{ $column['orders']->count() }}</span>
                </button>
            @endforeach
        </nav>

        <div class="wb-board">
            @foreach ($board as $key => $column)
                <section
                    wire:key="col-{{ $key }}"
                    class="wb-col"
                    data-stage="{{ $key }}"
                    x-bind:class="{ 'wb-over': over === '{{ $key }}', 'wb-active': col === '{{ $key }}' }"
                    x-on:dragover.prevent="over = '{{ $key }}'"
                    x-on:dragleave="if (! $el.contains($event.relatedTarget)) over = null"
                    x-on:drop.prevent="const id = dropped($event); if (id) $wire.moveOrder(id, '{{ $key }}')"
                    data-column="{{ $key }}"
                >
                    <header class="wb-col-head">
                        <div><span>{{ $column['label'] }}</span><span class="wb-count">{{ $column['orders']->count() }}</span></div>
                        @if ($showMoney && $column['orders']->isNotEmpty())
                            <small>{{ \App\Filament\Pages\WorkshopBoard::money($column['orders']->sum(fn ($order): float => (float) $order->final_amount)) }}</small>
                        @endif
                    </header>

                    @forelse ($column['orders'] as $order)
                        @php
                            $card = new \App\Support\WorkshopCard($order);
                            $vehicle = $order->vehicle;
                        @endphp
                        <article
                            wire:key="order-{{ $order->id }}"
                            class="wb-card is-{{ $card->tone() }} {{ $card->isLate() ? 'wb-late' : '' }}"
                            draggable="true"
                            x-on:dragstart="$event.dataTransfer.setData('application/x-gara-order', '{{ $order->id }}'); $event.dataTransfer.effectAllowed = 'move'"
                            x-on:dblclick="$wire.mountAction('viewOrder', { order: {{ $order->id }} })"
                            data-order="{{ $order->code }}"
                        >
                            <div class="wb-top">
                                <span class="wb-plate">{{ $card->plate() }}</span>
                                <x-filament::icon-button
                                    icon="heroicon-o-eye"
                                    label="Xem chi tiết"
                                    color="gray"
                                    wire:click="mountAction('viewOrder', { order: {{ $order->id }} })"
                                />
                            </div>
                            <div class="wb-model">{{ $card->name() }}</div>
                            <div class="wb-sub">{{ $order->customer?->name ?? '—' }} @if ($showPhone)<span class="wb-phone">{{ $order->customer?->phone }}</span>@endif</div>

                            @if ($card->work() !== '')
                                <div class="wb-work" title="{{ $order->customer_request }}">{{ $card->work() }}</div>
                            @endif

                            <div class="wb-due" @if ($card->dueAt()) title="Hẹn giao {{ $card->dueAt() }}" @endif>
                                <b>{{ $card->dueLabel() }}</b>
                                @if (str_starts_with($card->dueLabel(), 'Còn'))
                                    <span>{{ $order->promised_at->copy()->timezone($timezone)->format('H:i') }}</span>
                                @endif
                            </div>
                            @if ($order->promised_at)
                                <div class="wb-bar"><i style="width: {{ $card->timeUsed() }}%"></i></div>
                            @endif

                            @if ($order->lift_bay || $order->needs_restock || $order->isInsuranceClaim())
                                <div class="wb-tags">
                                    @if ($order->lift_bay)
                                        <x-filament::badge color="gray" size="sm">{{ $order->lift_bay }}</x-filament::badge>
                                    @endif
                                    @if ($order->needs_restock)
                                        <x-filament::badge color="warning" size="sm">Chờ đồ</x-filament::badge>
                                    @endif
                                    @if ($order->isInsuranceClaim())
                                        <x-filament::badge color="info" size="sm">Bảo hiểm</x-filament::badge>
                                    @endif
                                </div>
                            @endif

                            <div class="wb-foot">
                                <span>
                                    <span class="wb-total">{{ $showMoney ? \App\Filament\Pages\WorkshopBoard::money($order->final_amount) : $order->code }}</span>
                                    {{ $order->approved_items_count }} hạng mục
                                </span>
                                <span class="wb-crew">
                                    @foreach (array_slice($card->technicians(), 0, 3) as $technician)
                                        <span class="{{ $technician['working'] ? 'is-on' : '' }}" title="{{ $technician['name'] }}{{ $technician['working'] ? ' (đang làm)' : '' }}">{{ $technician['initials'] }}</span>
                                    @endforeach
                                </span>
                            </div>

                            <select
                                class="wb-move"
                                aria-label="Điều phối xe {{ $card->plate() }}: xếp cầu hoặc chuyển bước"
                                x-on:change="
                                    const [kind, value] = $event.target.value.split('|');
                                    $event.target.value = '';
                                    if (kind === 'lift') $wire.assignLift({{ $order->id }}, value);
                                    if (kind === 'column') $wire.moveOrder({{ $order->id }}, value);
                                "
                            >
                                <option value="">Điều phối xe…</option>
                                <optgroup label="Chuyển sang">
                                    @foreach ($columnLabels as $targetKey => $targetLabel)
                                        @continue($targetKey === $key || ! \App\Services\WorkshopBoardService::canMoveTo($viewer, $order, $targetKey))
                                        <option value="column|{{ $targetKey }}">{{ $targetLabel }}</option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="Xếp cầu nâng">
                                    @foreach ($liftBays as $bay)
                                        @continue($order->lift_bay === $bay)
                                        <option value="lift|{{ $bay }}">{{ $bay }}{{ $lifts[$bay]->isNotEmpty() ? ' (đang có xe)' : ' (trống)' }}</option>
                                    @endforeach
                                    @if ($order->lift_bay)
                                        <option value="lift|">Hạ khỏi {{ $order->lift_bay }}</option>
                                    @endif
                                </optgroup>
                            </select>
                        </article>
                    @empty
                        <div class="wb-empty">Không có xe</div>
                    @endforelse
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
