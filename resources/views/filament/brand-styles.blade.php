{{-- Nhận diện Trung Nghĩa cho panel quản trị: trang đăng nhập 2 cột + vài điểm nhấn chung. --}}
<style>
    /* ---------- Chung ---------- */
    .fi-body { -webkit-font-smoothing: antialiased; }
    .fi-header-heading { letter-spacing: -.035em; }
    .fi-header-subheading { font-variant-numeric: tabular-nums; }
    .fi-sidebar-item.fi-active > a { box-shadow: inset 3px 0 0 #b3121f; }
    .fi-wi-stats-overview-stat { transition: transform .18s ease-out, box-shadow .18s ease-out; }
    .fi-wi-stats-overview-stat:hover { transform: translateY(-2px); box-shadow: 0 18px 30px -24px rgb(35 25 15 / .45); }
    .fi-wi-stats-overview-stat-label { letter-spacing: .02em; }
    .dark .fi-body { background: #141210; }
    .dark .fi-sidebar, .dark .fi-topbar > nav { background: #1a1816; }
    @media (prefers-reduced-motion: reduce) { .fi-wi-stats-overview-stat { transition: none; } .fi-wi-stats-overview-stat:hover { transform: none; } }

    /* ---------- Trang đăng nhập ---------- */
    .vt-auth-aside { --red: #b3121f; --night: #1a1816; --line: #3d3733; --muted: #b9aea3; position: relative; overflow: hidden; display: flex; flex-direction: column; gap: 2.25rem; padding: clamp(1.5rem, 4vw, 3.5rem); background: var(--night); color: #efe8df; }
    .vt-auth-aside::before { content: ""; position: absolute; right: -9rem; top: -9rem; width: 28rem; height: 28rem; border-radius: 50%; border: 1px solid var(--line); box-shadow: 0 0 0 4.5rem rgb(255 255 255 / .015), 0 0 0 9rem rgb(255 255 255 / .012); pointer-events: none; }
    .vt-auth-aside::after { content: ""; position: absolute; left: 0; bottom: 0; width: 100%; height: 6px; background: linear-gradient(90deg, var(--red) 0 32%, transparent 32%); }
    .vt-auth-top { display: flex; align-items: center; gap: .9rem; }
    .vt-auth-mark { background: var(--red); color: #fff; font-weight: 800; font-style: italic; letter-spacing: -.045em; font-size: 1.35rem; line-height: 1.15; padding: .42rem .8rem .46rem; border-radius: 4px; box-shadow: inset 0 -3px 0 rgb(0 0 0 / .2); }
    .vt-auth-kicker { font-size: .72rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); padding-left: .9rem; border-left: 1px solid var(--line); }
    .vt-auth-copy { position: relative; margin-top: auto; }
    .vt-auth-copy h2 { margin: 0; font-size: clamp(2.2rem, 3.6vw, 3.6rem); line-height: 1.06; letter-spacing: -.04em; font-weight: 800; color: #fff; max-width: 12ch; }
    .vt-auth-copy em { font-family: "Lora", Georgia, serif; font-style: italic; font-weight: 500; letter-spacing: -.02em; color: #f08a92; }
    .vt-auth-copy p { margin: 1.25rem 0 0; max-width: 46ch; color: var(--muted); font-size: 1.02rem; line-height: 1.65; }
    .vt-auth-copy ul { list-style: none; margin: 1.5rem 0 0; padding: 0; display: grid; gap: .6rem; }
    .vt-auth-copy li { display: flex; gap: .7rem; align-items: center; font-size: .95rem; color: #efe8df; }
    .vt-auth-copy li::before { content: ""; flex: none; width: 1.1rem; height: 2px; background: var(--red); }
    .vt-board { position: relative; border: 1px solid var(--line); border-radius: 18px; background: #211e1b; padding: 1rem; box-shadow: 0 40px 60px -40px #000; }
    .vt-board-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: .85rem; font-size: .82rem; font-weight: 700; color: #fff; }
    .vt-board-head span { display: inline-flex; align-items: center; gap: .5rem; }
    .vt-board-head i { width: .5rem; height: .5rem; border-radius: 50%; background: #3fb36b; animation: vt-pulse 1.8s infinite; }
    .vt-board-head small { font-size: .62rem; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); border: 1px solid var(--line); border-radius: 999px; padding: .12rem .55rem; }
    .vt-board-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
    .vt-col { display: grid; align-content: start; gap: .45rem; background: #1a1816; border-radius: 12px; padding: .6rem; }
    .vt-col p { margin: 0 0 .15rem; display: flex; justify-content: space-between; font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
    .vt-col b { color: #fff; }
    .vt-card { display: grid; gap: .1rem; background: #2b2724; border: 1px solid #38322e; border-radius: 9px; padding: .5rem .55rem; }
    .vt-card span { font: 700 .78rem/1.2 ui-monospace, "Cascadia Mono", Consolas, monospace; color: #fff; letter-spacing: .04em; }
    .vt-card small { font-size: .7rem; color: var(--muted); }
    .vt-card.is-hot { border-color: var(--red); box-shadow: inset 3px 0 0 var(--red); }
    @keyframes vt-pulse { 0% { box-shadow: 0 0 0 0 rgb(63 179 107 / .5); } 70% { box-shadow: 0 0 0 7px rgb(63 179 107 / 0); } 100% { box-shadow: 0 0 0 0 rgb(63 179 107 / 0); } }

    .fi-simple-layout:has(.vt-auth-aside) .fi-simple-main { box-shadow: 0 40px 80px -50px rgb(35 25 15 / .45); }
    .fi-simple-layout:has(.vt-auth-aside) .fi-simple-header-heading { letter-spacing: -.03em; }
    :root:not(.dark) .fi-simple-layout:has(.vt-auth-aside) { background: #faf6ef; }

    @media (min-width: 1024px) {
        .fi-simple-layout:has(.vt-auth-aside) { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); align-items: stretch; min-height: 100dvh; }
        .fi-simple-layout:has(.vt-auth-aside) > .vt-auth-aside { grid-column: 1; grid-row: 1 / span 4; min-height: 100dvh; }
        .fi-simple-layout:has(.vt-auth-aside) > .fi-simple-main-ctn { grid-column: 2; grid-row: 1 / span 4; display: flex; align-items: center; justify-content: center; padding: 2rem; }
    }
    @media (max-width: 1023px) {
        .vt-auth-aside { gap: 1.25rem; padding: 1.5rem 1.25rem 1.75rem; }
        .vt-auth-aside::before { display: none; }
        .vt-auth-copy h2 { font-size: clamp(1.8rem, 8vw, 2.4rem); }
        .vt-auth-copy p { font-size: .95rem; }
        .vt-auth-copy ul, .vt-board { display: none; }
        .fi-simple-layout:has(.vt-auth-aside) { justify-content: flex-start; }
        .fi-simple-layout:has(.vt-auth-aside) > .vt-auth-aside { align-self: stretch; width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) { .vt-board-head i { animation: none; } }
</style>
