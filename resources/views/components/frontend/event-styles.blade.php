{{-- Styles shared by the events list and the event page --}}
@once
<style>
    .ev-page { width: 100%; max-width: 860px; text-align: start; }
    .ev-page > * { width: 100%; }
    .ev-page [hidden] { display: none !important; }
    .ev-page h2 { text-align: start; font-size: 1.05rem; font-weight: 700; color: #1f2937; margin: 0; }
    .ev-page :is(a, button, input, summary):focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }

    /* One colour per kind of event, with a light tint; the same three are in EventsCalendar.vue */
    .ev-page { --kind: #00698f; --kind-tint: #f0f9ff; }
    .ev-page .is-activities { --kind: #b93a09; --kind-tint: #fff4ea; }
    .ev-page .is-meetings { --kind: #1d4ed8; --kind-tint: #eff6ff; }
    .ev-page .is-online { --kind: #047857; --kind-tint: #ecfdf5; }

    .ev-top { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 12px; }
    .ev-views { display: flex; flex: 1 1 320px; gap: 4px; padding: 4px; border-radius: 14px; background: #e8eef2; }
    .ev-views a { flex: 1 1 auto; display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; padding: 4px 8px; border-radius: 11px; color: #334155; font-weight: 600; font-size: .95rem; text-decoration: none; text-align: center; line-height: 1.2; }
    .ev-views a:hover { background: #f8fafc; }
    .ev-views a[aria-current] { background: #00698f; color: #fff; }
    .ev-views a[data-view="activities"][aria-current] { background: #b93a09; }
    .ev-views a[data-view="meetings"][aria-current] { background: #1d4ed8; }
    .ev-count { font-size: .8rem; padding: 0 7px; border-radius: 999px; background: rgba(15, 23, 42, .1); }
    .ev-views a[aria-current] .ev-count { background: rgba(0, 0, 0, .18); }
    .ev-add { min-height: 44px; }

    .ev-tools { margin-bottom: 14px; }
    .ev-search { display: flex; align-items: center; gap: 10px; min-height: 46px; padding-inline: 14px 4px; border: 1px solid #cbd5e1; border-radius: 14px; background: #fff; color: #00698f; }
    .ev-search:focus-within { border-color: #00698f; box-shadow: 0 0 0 3px rgba(0, 105, 143, .15); }
    .ev-search input { flex: 1; min-width: 0; height: 44px; border: 0; outline: 0 !important; background: none; color: #1f2937; font-size: 1rem; }
    .ev-search input::placeholder { color: #64748b; opacity: 1; }
    .ev-search input::-webkit-search-cancel-button { display: none; }
    .ev-search button { width: 44px; height: 44px; border: 0; border-radius: 11px; background: none; color: #475569; }
    .ev-filters { display: flex; flex-wrap: wrap; gap: 0 8px; margin-top: 4px; }
    .ev-filters button { position: relative; min-height: 44px; padding: 0 14px; border: 0; background: none; color: #334155; font-size: .9rem; font-weight: 600; isolation: isolate; }
    .ev-filters button::before { content: ""; position: absolute; inset: 5px 0; z-index: -1; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; }
    .ev-filters button i { color: #047857; }
    .ev-filters button[aria-pressed="true"], .ev-filters button[aria-pressed="true"] i { color: #fff; }
    .ev-filters button[aria-pressed="true"]::before { background: #00698f; border-color: #00698f; }
    .ev-filters button[data-online][aria-pressed="true"]::before { background: #047857; border-color: #047857; }

    .ev-intro { color: #475569; font-size: .95rem; margin-bottom: 12px; }
    .ev-month h2 { margin: 22px 0 10px; font-size: 1.15rem; color: #6d28d9; }

    .ev-card { position: relative; display: flex; gap: 14px; margin-bottom: 10px; padding: 14px; border: 1px solid #cbd5e1; border-inline-start: 5px solid var(--kind); border-radius: 16px; background: linear-gradient(var(--kind-tint), #fff 110px); text-align: start; }
    .ev-date { flex: 0 0 62px; align-self: flex-start; padding: 6px 2px 8px; border-radius: 12px; background: var(--kind); color: #fff; text-align: center; font-size: .8rem; font-weight: 600; line-height: 1.3; }
    .ev-date b { display: block; font-size: 1.5rem; line-height: 1.15; }
    .ev-main { flex: 1; min-width: 0; }
    .ev-card h3 { margin: 0 0 4px; font-size: 1.05rem; font-weight: 700; line-height: 1.45; color: #00587a; overflow-wrap: anywhere; }
    .ev-card.can-edit h3 { padding-inline-end: 36px; }
    .ev-when { margin: 0 0 6px; font-weight: 700; color: var(--kind); font-size: .92rem; }
    .ev-line { display: flex; gap: 8px; margin: 0 0 3px; color: #475569; font-size: .92rem; line-height: 1.5; overflow-wrap: anywhere; }
    .ev-line > span { min-width: 0; }
    .ev-line i { color: #00698f; }
    .ev-line .ev-i-repeat { color: #6d28d9; }
    .ev-line .ev-i-place { color: #be123c; }
    .ev-line .ev-i-online { color: #047857; }
    .ev-line .ev-i-who { color: #854d0e; }
    .ev-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .ev-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 6px 18px; border: 1px solid #00698f; border-radius: 12px; background: #00698f; color: #fff; font-weight: 700; font-size: .92rem; text-decoration: none; }
    .ev-btn:hover { background: #005473; color: #fff; }
    .ev-btn-quiet { background: #fff; color: #00698f; border-color: #b6d3de; }
    .ev-btn-quiet:hover { background: #f0f9ff; color: #005473; }
    .ev-menu { position: absolute; top: 6px; inset-inline-end: 6px; }
    .ev-menu > button { width: 44px; height: 44px; border: 0; border-radius: 12px; background: none; color: #475569; }

    .ev-next { border: 0; background: linear-gradient(135deg, #00698f, #4c1d95); }
    .ev-next .ev-date { background: #fff; color: var(--kind); }
    .ev-next :is(h3, .ev-when, .ev-line, .ev-menu > button) { color: #fff; }
    .ev-next .ev-line i { color: #fde68a; }
    .ev-next h3 { font-size: 1.2rem; }
    .ev-next .ev-btn { background: #fff; border-color: #fff; color: #004b66; }
    .ev-next .ev-btn-quiet { background: transparent; border-color: rgba(255, 255, 255, .6); color: #fff; }
    .ev-flag { display: inline-block; margin-bottom: 6px; padding: 2px 12px; border-radius: 999px; background: #fde68a; color: #5b3a00; font-weight: 700; font-size: .85rem; }

    .ev-empty { padding: 36px 20px; border: 1px dashed #cbd5e1; border-radius: 16px; text-align: center; color: #475569; }
    .ev-empty > i { font-size: 2rem; color: #00698f; }
    .ev-empty h2 { margin: 8px 0 12px; text-align: center; }

    .ev-card h3 a { color: inherit; text-decoration: none; }
    .ev-card h3 a::after { content: ""; position: absolute; inset: 0; border-radius: 16px; }
    .ev-card:hover h3 a { text-decoration: underline; }
    .ev-card h3 a:focus-visible { outline: 0 !important; }
    .ev-card h3 a:focus-visible::after { outline: 3px solid #f59e0b; outline-offset: 2px; }
    .ev-card :is(.ev-actions, .ev-menu) { z-index: 1; }
    .ev-actions { position: relative; }
    .ev-actions:has(.ev-drop[open]) { z-index: 30; }
    .ev-clamp { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

    .ev-drop { position: relative; }
    .ev-drop > summary { list-style: none; cursor: pointer; }
    .ev-drop > summary::-webkit-details-marker { display: none; }
    .ev-drop > div { position: absolute; z-index: 20; top: calc(100% + 6px); inset-inline-start: 0; min-width: 230px; padding: 6px; border: 1px solid #cbd5e1; border-radius: 14px; background: #fff; box-shadow: 0 12px 30px rgba(15, 23, 42, .2); }
    .ev-drop > div :is(a, button) { display: flex; align-items: center; gap: 10px; width: 100%; min-height: 46px; padding: 6px 12px; border: 0; border-radius: 10px; background: none; color: #1f2937; font-weight: 600; font-size: .95rem; text-align: start; text-decoration: none; }
    .ev-drop > div :is(a, button):hover { background: #eef6f9; }
    .ev-drop > div p { margin: 0; padding: 4px 12px 6px; color: #475569; font-size: .85rem; }

    .ev-back { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; color: #00698f; font-weight: 600; text-decoration: none; }
    .ev-sheet { padding: 20px; border: 1px solid #cbd5e1; border-top: 6px solid var(--kind); border-radius: 18px; background: linear-gradient(var(--kind-tint), #fff 180px); }
    .ev-kind { display: inline-block; margin-bottom: 6px; padding: 2px 12px; border-radius: 999px; background: var(--kind); color: #fff; font-weight: 700; font-size: .85rem; }
    .ev-sheet h1 { margin: 0 0 14px; font-size: clamp(1.35rem, 5vw, 1.8rem); font-weight: 700; line-height: 1.45; color: #00587a; text-align: start; overflow-wrap: anywhere; }
    .ev-sheet .ev-flag.is-over { background: #e2e8f0; color: #334155; }
    .ev-page .ev-side, .ev-page .ev-sheet :is(div, dl, dt, dd) { text-align: start; }
    .ev-facts { display: grid; gap: 12px; margin: 0; }
    .ev-facts > div { display: flex; gap: 12px; }
    .ev-facts i { flex: 0 0 40px; height: 40px; display: grid; place-items: center; border-radius: 12px; background: #e6f2f6; color: #00698f; font-size: 1.1rem; }
    .ev-facts .ev-i-when { background: var(--kind); color: #fff; }
    .ev-facts .ev-i-repeat { background: #ede9fe; color: #6d28d9; }
    .ev-facts .ev-i-place { background: #ffe4e6; color: #be123c; }
    .ev-facts .ev-i-online { background: #d1fae5; color: #047857; }
    .ev-facts .ev-i-who { background: #fef3c7; color: #854d0e; }
    .ev-facts dt { font-size: .85rem; font-weight: 600; color: #475569; }
    .ev-facts dd { margin: 0; color: #1f2937; font-weight: 600; overflow-wrap: anywhere; }
    .ev-facts dd small { display: block; color: #475569; font-weight: 400; font-size: .9rem; }
    .ev-sheet > .ev-actions { margin-top: 18px; }
    .ev-text { margin: 18px 0 0; padding-top: 16px; border-top: 1px solid #e2e8f0; color: #334155; line-height: 1.8; white-space: pre-line; overflow-wrap: anywhere; }
    .ev-dates { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 0; padding: 0; list-style: none; }
    .ev-later { margin-top: 20px; }

    @media (max-width: 600px) {
        /* Menus open as a sheet above the helpline bar: beside the button they would run off the screen */
        .ev-drop > div { position: fixed; top: auto; bottom: 70px; inset-inline: 12px; }
        /* Icons only on the first card, so it fits the screen; its page has the full buttons */
        .ev-next .ev-btn { padding-inline: 12px; }
        .ev-next .ev-drop > summary { width: 44px; padding: 0; }
        .ev-next .ev-drop > summary > span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    }
    @media (max-width: 400px) {
        .ev-next .ev-actions { gap: 6px; }
        .ev-next a.ev-btn { padding-inline: 10px; }
        .ev-next .ev-actions > a.ev-btn > i { display: none; }
        .ev-views a { font-size: .85rem; padding-inline: 5px; gap: 4px; }
        .ev-count { padding: 0 5px; }
    }
</style>
@endonce
