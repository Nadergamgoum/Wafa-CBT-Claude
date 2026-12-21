// Shared portal helpers: config, formatting, API calls, chart theme and small renderers.
// Charts never react to clicks (the Executive overview is not a filter tool): only hover/touch events are enabled.
import {
    Chart, BarController, BarElement, LineController, LineElement, PointElement, DoughnutController, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler,
} from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Legend, Filler);

const cfgEl = document.getElementById('portal-config');
export const cfg = cfgEl ? JSON.parse(cfgEl.textContent) : null;
export const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
export const rtl = document.documentElement.dir === 'rtl';
export const $ = (s, r = document) => r.querySelector(s);
export const $$ = (s, r = document) => [...r.querySelectorAll(s)];
export { Chart };

export const C = {
    navy: '#075475', navy9: '#043447', teal: '#0DA7B2', teal7: '#0A7A84', teal2: '#9ADDE2', sky: '#4F9DC4', amber: '#E3A33B',
    rose: '#C8566B', slate: '#7B8FA1', ink: '#0e2431', muted: '#5d6f7c', grid: 'rgba(14, 36, 49, .07)',
};
export const PALETTE = ['#075475', '#0DA7B2', '#4F9DC4', '#E3A33B', '#0A7A84', '#9ADDE2', '#7B8FA1', '#C8566B', '#2B6F8E', '#B9D7E3', '#6CC4A1', '#D9E3EA'];

const loc = cfg?.locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB';
const cur = cfg?.currency || 'EGP';
export const nf = new Intl.NumberFormat(loc, { maximumFractionDigits: 0 });
export const nf1 = new Intl.NumberFormat(loc, { maximumFractionDigits: 1 });
export const money = (x) => new Intl.NumberFormat(loc, { style: 'currency', currency: cur, maximumFractionDigits: 0 }).format(x || 0);
export const money2 = (x) => new Intl.NumberFormat(loc, { style: 'currency', currency: cur, minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(x || 0);
export const compactMoney = (x) => new Intl.NumberFormat(loc, { style: 'currency', currency: cur, notation: 'compact', maximumFractionDigits: (Math.abs(x) >= 1e6 ? 2 : 1) }).format(x || 0);
export const compact = (x) => new Intl.NumberFormat(loc, { notation: 'compact', maximumFractionDigits: 1 }).format(x || 0);
export const pct = (x) => `${nf1.format(x || 0)}%`;
export const date = (s) => (s ? new Intl.DateTimeFormat(cfg?.locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${s}T00:00:00`)) : '');
export const t = (s, vars = {}) => String(s ?? '').replace(/:(\w+)/g, (m, k) => (k in vars ? vars[k] : m));
export const v = (x) => (cfg?.i18n?.v && cfg.i18n.v[x]) || x;
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const initials = (n) => String(n || '?').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();

export async function post(url, body = {}, signal) {
    const res = await fetch(url, {
        method: 'POST', credentials: 'same-origin', signal,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    if (res.status === 401 || res.status === 419) { window.location.reload(); throw new Error('auth'); }
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}
export async function get(url) {
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    if (res.status === 401) { window.location.reload(); throw new Error('auth'); }
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}

export function showState(kind, html) {
    const box = $('[data-state]');
    if (!box) return;
    box.hidden = !kind;
    box.className = `pt-state${kind ? ` pt-state--${kind}` : ''}`;
    box.innerHTML = html || '';
}
export function errorState(retry) {
    showState('error', `<span>${esc(cfg.i18n.error)}</span><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-retry>${esc(cfg.i18n.retry)}</button>`);
    $('[data-retry]')?.addEventListener('click', retry, { once: true });
}

// ------------------------------------------------------------------ chart theme
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.font.size = 12;
Chart.defaults.color = C.muted;
Chart.defaults.borderColor = C.grid;
Chart.defaults.events = ['mousemove', 'mouseout', 'touchstart', 'touchmove']; // no 'click': charts never filter or navigate
Chart.defaults.plugins.legend.display = false;
Chart.defaults.plugins.tooltip.rtl = rtl;
Chart.defaults.plugins.tooltip.textDirection = rtl ? 'rtl' : 'ltr';
Chart.defaults.plugins.tooltip.backgroundColor = 'rgba(4, 52, 71, .96)';
Chart.defaults.plugins.tooltip.titleColor = '#fff';
Chart.defaults.plugins.tooltip.bodyColor = '#dbeef2';
Chart.defaults.plugins.tooltip.padding = 12;
Chart.defaults.plugins.tooltip.cornerRadius = 10;
Chart.defaults.plugins.tooltip.boxPadding = 4;
Chart.defaults.plugins.tooltip.titleFont = { weight: '650' };
if (reduce) Chart.defaults.animation = false; else Object.assign(Chart.defaults.animation, { duration: 700, easing: 'easeOutQuart' });
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.responsive = true;

/** Value labels at the end of bars (horizontal or vertical). */
export const barLabels = {
    id: 'barLabels',
    afterDatasetsDraw(chart, _a, opts) {
        if (!opts || !opts.format) return;
        const { ctx } = chart;
        const horizontal = chart.options.indexAxis === 'y';
        chart.data.datasets.forEach((ds, di) => {
            if (opts.datasets && !opts.datasets.includes(di)) return;
            const meta = chart.getDatasetMeta(di);
            if (meta.hidden || meta.type !== 'bar') return;
            meta.data.forEach((el, i) => {
                const val = ds.data[i];
                if (val == null) return;
                ctx.save();
                ctx.font = `600 11.5px ${Chart.defaults.font.family}`;
                ctx.fillStyle = opts.color || C.ink;
                const text = opts.format(val, i, di);
                if (horizontal) {
                    ctx.textBaseline = 'middle';
                    ctx.textAlign = rtl ? 'right' : 'left';
                    ctx.fillText(text, el.x + (rtl ? -6 : 6), el.y);
                } else {
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    ctx.fillText(text, el.x, el.y - 4);
                }
                ctx.restore();
            });
        });
    },
};

export function gradient(ctx, area, from, to) {
    const g = ctx.createLinearGradient(0, area.top, 0, area.bottom);
    g.addColorStop(0, from);
    g.addColorStop(1, to);
    return g;
}

const charts = {};
export function chart(key, config) {
    const el = $(`[data-chart="${key}"]`);
    if (!el) return null;
    charts[key]?.destroy();
    charts[key] = new Chart(el, config);
    return charts[key];
}

export const truncate = (s, n = 28) => (String(s).length > n ? `${String(s).slice(0, n - 1)}…` : String(s));

/**
 * Ranked list with proportional bars. items: [{label,total,lines,...}], opts: {total, value(x), meta(x), max, labelFn}
 */
export function rankList(el, b, opts = {}) {
    if (!el) return;
    const card = el.closest('[data-agg-card]');
    if (!b || !b.items || !b.items.length) {
        el.innerHTML = `<p class="pt-empty-inline">${esc(cfg.i18n.empty)}</p>`;
        if (card && b === null) card.hidden = true;
        return;
    }
    if (card) card.hidden = false;
    const val = opts.value || ((x) => x.total);
    const max = Math.max(...b.items.map(val), 0.0001);
    const lab = opts.labelFn || ((x) => v(x.label));
    const rows = b.items.map((x, i) => {
        const share = opts.total ? (val(x) / opts.total) * 100 : null;
        return `<li class="pt-rank__row">
            <span class="pt-rank__n">${i + 1}</span>
            <span class="pt-rank__label" dir="auto" title="${esc(lab(x))}">${esc(lab(x))}</span>
            <span class="pt-rank__val">${esc(opts.format ? opts.format(val(x)) : money(val(x)))}${share !== null ? `<em>${pct(share)}</em>` : ''}</span>
            <span class="pt-rank__bar"><i style="--w:${((val(x) / max) * 100).toFixed(2)}%;--c:${opts.color || C.navy}"></i></span>
            ${opts.meta ? `<span class="pt-rank__meta">${opts.meta(x)}</span>` : ''}
        </li>`;
    }).join('');
    const extra = [];
    if (b.other && b.other.groups) extra.push(`<li class="pt-rank__other"><span>${esc(t(cfg.i18n.other, { n: nf.format(b.other.groups) }))}</span><span>${esc(opts.format ? opts.format(val(b.other)) : money(b.other.total))}</span></li>`);
    if (b.suppressed) extra.push(`<li class="pt-rank__other pt-rank__other--sup"><span>${esc(t(cfg.i18n.suppressed_group, { n: nf.format(b.suppressed.groups), k: b.suppressed.threshold }))}</span><span>${esc(opts.format ? opts.format(val(b.suppressed)) : money(b.suppressed.total))}</span></li>`);
    el.innerHTML = `<ol class="pt-rank__list">${rows}${extra.join('')}</ol>`;
}

export function kpiCards(el, items) {
    if (!el) return;
    el.innerHTML = items.map((k) => `<article class="pt-kpi pt-kpi--sm"><span class="pt-kpi__label">${esc(k.label)}</span><strong class="pt-kpi__value">${esc(k.value)}</strong>${k.sub ? `<span class="pt-kpi__sub">${esc(k.sub)}</span>` : ''}</article>`).join('');
}

/** Monthly bars (amount) + line (transactions) on two axes. */
export function monthlyChart(key, months, { metric = 'total', lineMetric = 'paid_lines', barLabel, lineLabel } = {}) {
    const labels = months.map((m) => m.short || m.label);
    return chart(key, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                { type: 'bar', label: barLabel, data: months.map((m) => m[metric]), backgroundColor: (c) => (c.chart.chartArea ? gradient(c.chart.ctx, c.chart.chartArea, C.navy, '#2B6F8E') : C.navy), borderRadius: 8, maxBarThickness: 56, yAxisID: 'y', order: 2 },
                ...(lineMetric ? [{ type: 'line', label: lineLabel, data: months.map((m) => m[lineMetric]), borderColor: C.teal, backgroundColor: C.teal, pointBackgroundColor: '#fff', pointBorderWidth: 2, pointRadius: 4, tension: 0.35, yAxisID: 'y1', order: 1 }] : []),
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: { callbacks: {
                    title: (it) => months[it[0].dataIndex].label || labels[it[0].dataIndex],
                    label: (c) => ` ${c.dataset.label}: ${c.dataset.yAxisID === 'y' && metric === 'total' ? money(c.raw) : nf.format(c.raw)}`,
                } },
                legend: { display: !!lineMetric, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16 } },
            },
            scales: {
                x: { grid: { display: false }, reverse: rtl },
                y: { beginAtZero: true, position: rtl ? 'right' : 'left', ticks: { callback: (x) => (metric === 'total' ? compact(x) : nf.format(x)), maxTicksLimit: 5 }, grid: { color: C.grid }, border: { display: false } },
                ...(lineMetric ? { y1: { beginAtZero: true, position: rtl ? 'left' : 'right', grid: { display: false }, ticks: { callback: (x) => compact(x), maxTicksLimit: 5 }, border: { display: false } } } : {}),
            },
        },
    });
}

/** Debounce helper. */
export const debounce = (fn, ms) => { let tm; return (...a) => { clearTimeout(tm); tm = setTimeout(() => fn(...a), ms); }; };

// V5.1/V5.2: totals that include an estimated (Offline) addition carry one short line under the total plus an info
// button; the approved full explanation opens in an accessible popover (click / tap / Enter / Space; Escape or a click
// elsewhere closes it). kind: company | person | family. Rendered only when the API says the selection includes one;
// the wording never reveals how it was calculated.
const INFO = '<svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>';
let estSeq = 0;
export function estNote(kind, on) {
    const E = cfg?.i18n?.est;
    if (!on || !E || !E[kind]) return '';
    const id = `pt-estpop-${++estSeq}`;
    return `<p class="pt-estline" data-estline><span>${esc(E.short)}</span><button type="button" class="pt-estinfo" aria-expanded="false" aria-controls="${id}" aria-label="${esc(E.more)}">${INFO}</button><span class="pt-estpop" id="${id}" role="note" hidden>${esc(E[kind])}</span></p>`;
}
export function estInto(el, kind, on) {
    if (!el) return;
    el.innerHTML = estNote(kind, on);
    el.hidden = !on;
}
function estClose(except) {
    document.querySelectorAll('.pt-estinfo[aria-expanded="true"]').forEach((b) => {
        if (b === except) return;
        b.setAttribute('aria-expanded', 'false');
        const pop = document.getElementById(b.getAttribute('aria-controls'));
        if (pop) pop.hidden = true;
    });
}
if (typeof document !== 'undefined') {
    document.addEventListener('click', (e) => {
        const b = e.target.closest?.('.pt-estinfo');
        if (!b) { if (!e.target.closest?.('.pt-estpop')) estClose(); return; }
        const open = b.getAttribute('aria-expanded') !== 'true';
        estClose(b);
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        const pop = document.getElementById(b.getAttribute('aria-controls'));
        if (pop) pop.hidden = !open;
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const b = document.querySelector('.pt-estinfo[aria-expanded="true"]');
        if (b) { estClose(); b.focus(); }
    });
}

