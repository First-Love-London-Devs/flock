{{-- Oversight page styles. The admin has no compiled theme, so these pages carry their own small sheet, built on Filament's colour variables so dark mode and the church's primary colour still apply. --}}
@once
<style>
    .ov { --ov-line: rgb(var(--gray-200)); --ov-muted: rgb(var(--gray-500)); --ov-ink: rgb(var(--gray-950)); --ov-card: #fff; --ov-soft: rgb(var(--gray-50)); }
    .dark .ov { --ov-line: rgba(255,255,255,.1); --ov-muted: rgb(var(--gray-400)); --ov-ink: #fff; --ov-card: rgb(var(--gray-900)); --ov-soft: rgba(255,255,255,.04); }
    .ov { display: flex; flex-direction: column; gap: 1.25rem; color: var(--ov-ink); }
    .ov-muted { color: var(--ov-muted); }
    .ov-sub { color: var(--ov-muted); font-size: .875rem; }
    .ov-card { background: var(--ov-card); border: 1px solid var(--ov-line); border-radius: .75rem; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
    .ov-card-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: 1rem 1.25rem; border-bottom: 1px solid var(--ov-line); flex-wrap: wrap; }
    .ov-card-head h3 { font-weight: 600; font-size: 1rem; display: flex; align-items: center; gap: .5rem; }
    .ov-card-foot { padding: .75rem 1.25rem; border-top: 1px solid var(--ov-line); font-size: .8125rem; color: var(--ov-muted); }
    .ov-stats { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
    .ov-stat { padding: 1.1rem 1.25rem; }
    .ov-stat-label { font-size: .875rem; color: var(--ov-muted); }
    .ov-stat-value { font-size: 1.875rem; font-weight: 700; letter-spacing: -.02em; line-height: 1.2; margin-top: .25rem; }
    .ov-stat-value small { font-size: 1rem; font-weight: 500; color: var(--ov-muted); margin-left: .25rem; }
    .ov-stat-note { font-size: .8125rem; color: var(--ov-muted); margin-top: .5rem; }
    .ov-bar { height: 6px; border-radius: 9999px; background: var(--ov-line); margin-top: .75rem; overflow: hidden; display: flex; }
    .ov-bar > span { display: block; height: 100%; }
    .ov-red-txt { color: rgb(var(--danger-600)); } .dark .ov-red-txt { color: rgb(var(--danger-400)); }
    .ov-amber-txt { color: rgb(var(--warning-700)); } .dark .ov-amber-txt { color: rgb(var(--warning-400)); }
    .ov-green-txt { color: rgb(var(--success-700)); } .dark .ov-green-txt { color: rgb(var(--success-400)); }
    .ov-grey-txt { color: rgb(var(--gray-500)); } .dark .ov-grey-txt { color: rgb(var(--gray-400)); }
    tr.ov-not-started .ov-name { color: var(--ov-muted); }
    /* To fix */
    .ov-fix-banner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: 1rem 1.25rem; }
    .ov-fix-banner p { margin: 0; font-size: .9375rem; }
    .ov-fix-church { padding: 0; }
    .ov-fix-church > summary { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; padding: 1rem 1.25rem; cursor: pointer; list-style: none; }
    .ov-fix-church > summary::-webkit-details-marker { display: none; }
    .ov-fix-church > summary h3 { margin: 0; font-size: 1rem; font-weight: 600; color: var(--ov-ink); }
    .ov-fix-church[open] > summary { border-bottom: 1px solid var(--ov-line); }
    .ov-fix-list { list-style: none; margin: 0; padding: 0; }
    .ov-fix-item { display: flex; flex-direction: column; gap: .5rem; padding: .875rem 1.25rem; border-top: 1px solid var(--ov-line); }
    .ov-fix-item:first-child { border-top: 0; }
    .ov-fix-step { font-size: .875rem; color: var(--ov-muted); margin: 0; }
    .ov-fix-names { font-size: .8125rem; color: var(--ov-muted); margin: 0; }
    .ov-fix-roles { margin: 0; padding-left: 1.1rem; font-size: .8125rem; color: var(--ov-muted); }
    .ov-fix-roles li { margin: .2rem 0; }
    .ov-fix-roles b { color: var(--ov-ink); font-weight: 600; }
    .ov-fix-go { align-self: flex-start; display: inline-flex; align-items: center; gap: .3rem; min-height: 2.75rem; padding: .5rem .875rem; border-radius: .5rem; font-size: .875rem; font-weight: 600; background: rgb(var(--primary-600)); color: #fff; text-decoration: none; }
    .ov-fix-go:hover { background: rgb(var(--primary-500)); }
    .ov-fix-go svg { width: 1rem; height: 1rem; }
    @media (min-width: 768px) { .ov-fix-item { flex-direction: row; align-items: flex-start; justify-content: space-between; gap: 1.5rem; } .ov-fix-item > div { flex: 1; min-width: 0; } .ov-fix-go { flex: none; } }
    .ov-light { display: inline-flex; align-items: flex-start; gap: .4rem; font-size: .875rem; line-height: 1.25rem; }
    .ov-light svg { width: 1.25rem; height: 1.25rem; flex: none; }
    .ov-light-why { display: block; font-size: .75rem; color: var(--ov-muted); }
    .ov-pill { display: inline-flex; align-items: center; gap: .25rem; border-radius: .375rem; padding: .125rem .5rem; font-size: .75rem; font-weight: 600; line-height: 1.25rem; white-space: nowrap; }
    .ov-pill-red { background: rgb(var(--danger-50)); color: rgb(var(--danger-700)); box-shadow: inset 0 0 0 1px rgb(var(--danger-200)); }
    .ov-pill-amber { background: rgb(var(--warning-50)); color: rgb(var(--warning-700)); box-shadow: inset 0 0 0 1px rgb(var(--warning-200)); }
    .ov-pill-green { background: rgb(var(--success-50)); color: rgb(var(--success-700)); box-shadow: inset 0 0 0 1px rgb(var(--success-200)); }
    .ov-pill-gray { background: rgb(var(--gray-100)); color: rgb(var(--gray-700)); }
    .dark .ov-pill-red, .dark .ov-pill-amber, .dark .ov-pill-green, .dark .ov-pill-gray { background: rgba(255,255,255,.06); box-shadow: none; }
    .ov-chips { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border: 1px solid var(--ov-line); border-radius: .625rem; background: var(--ov-card); }
    .ov-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .375rem .75rem; border-radius: .5rem; font-size: .875rem; font-weight: 500; color: var(--ov-muted); cursor: pointer; background: none; border: 0; }
    .ov-chip:hover { color: var(--ov-ink); }
    .ov-chip[aria-pressed="true"], .ov-chip[aria-current="page"] { background: rgb(var(--gray-100)); color: var(--ov-ink); }
    .dark .ov-chip[aria-pressed="true"], .dark .ov-chip[aria-current="page"] { background: rgba(255,255,255,.08); }
    .ov-chip b { font-size: .75rem; font-weight: 600; background: var(--ov-soft); border: 1px solid var(--ov-line); border-radius: .375rem; padding: 0 .35rem; }
    .ov-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
    .ov-legend { display: flex; flex-wrap: wrap; gap: 1rem; }
    .ov-table-wrap { overflow-x: auto; }
    .ov-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .ov-table th { text-align: left; font-weight: 600; font-size: .8125rem; color: var(--ov-muted); padding: .625rem 1.25rem; background: var(--ov-soft); border-bottom: 1px solid var(--ov-line); white-space: nowrap; }
    .ov-table td { padding: .75rem 1.25rem; border-bottom: 1px solid var(--ov-line); vertical-align: middle; }
    .ov-table tr:last-child td { border-bottom: 0; }
    .ov-table tr.ov-click { cursor: pointer; }
    .ov-table tr.ov-click:hover td { background: var(--ov-soft); }
    .ov-table .ov-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ov-name { font-weight: 600; }
    .ov-name a:hover { text-decoration: underline; }
    .ov-network-head { display: flex; align-items: center; gap: .6rem; padding: .7rem 1.25rem; background: var(--ov-soft); border-bottom: 1px solid var(--ov-line); font-weight: 600; font-size: .875rem; }
    .ov-network-head + .ov-table-wrap .ov-table th { background: transparent; }
    .ov-spark { display: inline-flex; align-items: flex-end; gap: 3px; height: 1.5rem; }
    .ov-spark span { width: 6px; border-radius: 2px; background: rgb(var(--gray-300)); }
    .ov-spark span:last-child { background: var(--ov-ink); }
    .ov-spark span.ov-none { height: 2px !important; background: rgb(var(--gray-300)); }
    .ov-grid-2 { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1100px) { .ov-grid-2 { grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); } }
    .ov-stack { display: flex; flex-direction: column; gap: 1.25rem; }
    .ov-rows > div { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .8rem 1.25rem; border-bottom: 1px solid var(--ov-line); font-size: .875rem; }
    .ov-rows > div:last-child { border-bottom: 0; }
    .ov-rows dt { color: var(--ov-muted); min-width: 9rem; }
    .ov-rows dd { flex: 1; font-weight: 600; }
    .ov-empty { padding: 3rem 1.5rem; text-align: center; }
    .ov-empty svg { width: 2.5rem; height: 2.5rem; margin: 0 auto .75rem; color: var(--ov-muted); }
    .ov-empty h3 { font-weight: 600; font-size: 1rem; }
    .ov-empty p { color: var(--ov-muted); font-size: .875rem; margin-top: .25rem; max-width: 28rem; margin-inline: auto; }
    .ov-skel { background: linear-gradient(90deg, var(--ov-soft), var(--ov-line), var(--ov-soft)); background-size: 200% 100%; animation: ov-shimmer 1.4s infinite linear; border-radius: .5rem; }
    @keyframes ov-shimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }
    @media (prefers-reduced-motion: reduce) { .ov-skel { animation: none; } }
    .ov-dots { display: inline-flex; gap: 5px; align-items: center; }
    .ov-dot { width: 12px; height: 12px; border-radius: 9999px; display: inline-block; }
    .ov-dot-sent { background: var(--ov-ink); }
    .ov-dot-missed { border: 2px solid rgb(var(--danger-600)); }
    .ov-dot-none { width: 10px; height: 2px; border-radius: 1px; background: rgb(var(--gray-300)); }
    .ov-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; }
    .ov-crumb { font-size: .875rem; color: var(--ov-muted); }
    .ov-crumb a:hover { text-decoration: underline; }
    .ov-link { font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .ov-right, .ov-table .ov-right { text-align: right; }
    .ov-table td.ov-right, .ov-table td.ov-name { white-space: nowrap; }
    .ov-grid-wide { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1100px) { .ov-grid-wide { grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); } }
    .ov-search { min-width: 15rem; }
    .ov-done { display: inline-flex; align-items: center; gap: .25rem; font-size: .8125rem; font-weight: 600; color: rgb(var(--success-700)); white-space: nowrap; }
    .dark .ov-done { color: rgb(var(--success-400)); }
    .ov-done-icon { width: 1rem; height: 1rem; }
    button.ov-network-head { width: 100%; text-align: left; cursor: pointer; flex-wrap: wrap; border: 0; }
    button.ov-network-head:hover { background: rgb(var(--gray-100)); }
    .dark button.ov-network-head:hover { background: rgba(255,255,255,.06); }
    .ov-network-head .ov-net-stat { font-weight: 400; color: var(--ov-muted); font-size: .8125rem; }
    .ov-network-head .ov-net-stat.ov-red-txt { color: rgb(var(--danger-600)); font-weight: 600; }
    .dark .ov-network-head .ov-net-stat.ov-red-txt { color: rgb(var(--danger-400)); }
    .ov-network-head .ov-net-stat b { font-weight: 600; color: var(--ov-ink); }
    .ov-network-head .ov-net-chev { margin-left: auto; width: 1rem; height: 1rem; color: var(--ov-muted); transition: transform .15s; }
    .ov-network-head[aria-expanded="false"] .ov-net-chev { transform: rotate(-90deg); }
    @media (prefers-reduced-motion: reduce) { .ov-network-head .ov-net-chev { transition: none; } }
    .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; }
</style>
@endonce
