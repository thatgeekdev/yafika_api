{{-- Estilos próprios dos painéis. O painel não tem tema compilado, por isso as classes de
     layout de Tailwind que não vêm no CSS do Filament não existem: tudo o que é nosso usa .yf-*. --}}
<style>
    :root {
        --yf-border: rgba(128, 128, 128, .28);
        --yf-soft: rgba(128, 128, 128, .07);
        --yf-muted: #6b7280;
        --yf-wine: #780E22;
        --yf-gold: #E9B44C;
        --yf-ok: #16a34a;
        --yf-warn: #d97706;
        --yf-bad: #dc2626;
        --yf-info: #2563eb;
    }
    .dark { --yf-muted: #9ca3af; --yf-ok: #4ade80; --yf-warn: #fbbf24; --yf-bad: #f87171; --yf-info: #60a5fa; }

    .yf-stack { display: grid; gap: 1.5rem; }
    .yf-section { display: grid; gap: .75rem; }
    .yf-heading { font-size: 1rem; font-weight: 600; margin: 0; display: flex; align-items: center; gap: .5rem; }
    .yf-heading svg { width: 1.25rem; height: 1.25rem; color: var(--yf-wine); flex: none; }
    .dark .yf-heading svg { color: var(--yf-gold); }
    .yf-sub { font-size: .8rem; color: var(--yf-muted); margin: 0; }
    .yf-muted { color: var(--yf-muted); }
    .yf-strong { font-weight: 600; }
    .yf-ok { color: var(--yf-ok); } .yf-warn { color: var(--yf-warn); } .yf-bad { color: var(--yf-bad); }

    .yf-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
    .yf-grid--wide { grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); }

    .yf-tile { position: relative; border: 1px solid var(--yf-border); border-radius: .85rem; padding: 1rem 1rem 1rem 1.1rem; background: var(--yf-soft); overflow: hidden; transition: box-shadow .15s ease, transform .15s ease; }
    .yf-tile::before { content: ''; position: absolute; inset: 0 auto 0 0; width: 4px; background: var(--yf-wine); }
    .dark .yf-tile::before { background: var(--yf-gold); }
    .yf-tile--ok::before { background: var(--yf-ok); } .yf-tile--warn::before { background: var(--yf-warn); } .yf-tile--bad::before { background: var(--yf-bad); }
    .yf-tile:hover { box-shadow: 0 6px 18px rgba(0,0,0,.08); transform: translateY(-1px); }
    .yf-tile__icon { position: absolute; top: .85rem; right: .85rem; width: 2.4rem; height: 2.4rem; border-radius: .7rem; display: grid; place-items: center; background: rgba(120,14,34,.10); color: var(--yf-wine); }
    .dark .yf-tile__icon { background: rgba(233,180,76,.14); color: var(--yf-gold); }
    .yf-tile__icon svg { width: 1.3rem; height: 1.3rem; }
    .yf-tile--ok .yf-tile__icon { background: rgba(22,163,74,.14); color: var(--yf-ok); }
    .yf-tile--warn .yf-tile__icon { background: rgba(217,119,6,.14); color: var(--yf-warn); }
    .yf-tile--bad .yf-tile__icon { background: rgba(220,38,38,.12); color: var(--yf-bad); }
    .yf-tile__label { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--yf-muted); font-weight: 600; }
    .yf-tile__value { font-size: 1.75rem; font-weight: 700; margin-top: .25rem; font-variant-numeric: tabular-nums; line-height: 1.15; }
    .yf-tile__hint { font-size: .78rem; color: var(--yf-muted); margin-top: .25rem; }
    .yf-tile--ok .yf-tile__value { color: var(--yf-ok); }
    .yf-tile--warn .yf-tile__value { color: var(--yf-warn); }
    .yf-tile--bad .yf-tile__value { color: var(--yf-bad); }

    .yf-card { border: 1px solid var(--yf-border); border-radius: .75rem; overflow: hidden; }
    .yf-card--warn { border-color: var(--yf-warn); }
    .yf-card--late { border-color: var(--yf-bad); }
    .yf-card__bar { height: 6px; background: var(--yf-ok); }
    .yf-card--warn .yf-card__bar { background: var(--yf-warn); }
    .yf-card--late .yf-card__bar { background: var(--yf-bad); }
    .yf-card__body { padding: 1rem; display: grid; gap: .85rem; }
    .yf-card__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .5rem; }
    .yf-split { display: grid; grid-template-columns: minmax(0, 1fr) 260px; gap: 1rem; }
    @media (max-width: 900px) { .yf-split { grid-template-columns: 1fr; } }

    .yf-facts { display: grid; grid-template-columns: auto 1fr; gap: .25rem .75rem; font-size: .85rem; margin: 0; }
    .yf-facts dt { color: var(--yf-muted); } .yf-facts dd { margin: 0; }

    .yf-badges { display: flex; flex-wrap: wrap; gap: .4rem; }
    .yf-badge { display: inline-block; padding: .1rem .6rem; border-radius: 999px; font-size: .72rem; font-weight: 600; background: rgba(128,128,128,.16); white-space: nowrap; }
    .yf-badge--ok { background: rgba(22,163,74,.16); color: var(--yf-ok); }
    .yf-badge--warn { background: rgba(217,119,6,.16); color: var(--yf-warn); }
    .yf-badge--bad { background: rgba(220,38,38,.16); color: var(--yf-bad); }
    .yf-badge--info { background: rgba(37,99,235,.14); color: var(--yf-info); }

    .yf-table-wrap { overflow-x: auto; border: 1px solid var(--yf-border); border-radius: .75rem; }
    .yf-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .yf-table tbody tr:nth-child(even) { background: rgba(128,128,128,.04); }
    .yf-table th { text-align: left; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--yf-muted); font-weight: 600; padding: .55rem .85rem; background: var(--yf-soft); border-bottom: 1px solid var(--yf-border); white-space: nowrap; }
    .yf-table td { padding: .55rem .85rem; border-bottom: 1px solid var(--yf-border); vertical-align: top; }
    .yf-table tbody tr:last-child td { border-bottom: 0; }
    .yf-table tbody tr:hover { background: var(--yf-soft); }
    .yf-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .yf-table th.num { text-align: right; }
    .yf-table tfoot td { font-weight: 700; background: var(--yf-soft); border-top: 1px solid var(--yf-border); border-bottom: 0; }
    .yf-table .yf-rank { width: 2rem; color: var(--yf-muted); }
    .yf-empty { padding: 1rem; border: 1px dashed var(--yf-border); border-radius: .75rem; color: var(--yf-muted); font-size: .875rem; }

    .yf-options { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
    .yf-option { display: flex; justify-content: space-between; align-items: center; gap: .5rem; border: 1px solid var(--yf-border); border-radius: .6rem; padding: .5rem .75rem; }
    .yf-option--blocked { opacity: .65; }
    .yf-option__name { font-weight: 600; font-size: .9rem; }
    .yf-option__meta { font-size: .75rem; color: var(--yf-muted); }

    .yf-steps { display: flex; gap: 4px; }
    .yf-steps i { flex: 1; height: 6px; border-radius: 99px; background: rgba(128,128,128,.28); }
    .yf-steps i.on { background: var(--yf-ok); }

    .yf-map { width: 100%; border: 1px solid var(--yf-border); border-radius: .6rem; background: var(--yf-soft); display: block; }
    .yf-legend { display: flex; flex-wrap: wrap; gap: .25rem .75rem; font-size: .72rem; color: var(--yf-muted); margin-top: .4rem; }
    .yf-dot { display: inline-block; width: .6rem; height: .6rem; border-radius: 50%; margin-right: .25rem; }
</style>
