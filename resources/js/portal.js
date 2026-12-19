// WAFA client analytics portal — dashboard, consumption explorer and active members.
// Data comes only from the portal's authenticated JSON endpoints (POST + CSRF so that filter values never
// appear in URLs or access logs). Consumption data is view-only: this script has no export for it.
import {
    Chart, BarController, BarElement, LineController, LineElement, PointElement, DoughnutController, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler,
} from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Legend, Filler);

const cfgEl = document.getElementById('portal-config');
const cfg = cfgEl ? JSON.parse(cfgEl.textContent) : null;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
const rtl = document.documentElement.dir === 'rtl';
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

const C = { navy: '#075475', teal: '#0DA7B2', teal7: '#0A7A84', ink: '#0e2431', muted: '#5d6f7c', grid: '#eef3f6' };
const PALETTE = ['#075475', '#0DA7B2', '#2E86A8', '#5FC3CA', '#0A7A84', '#94D6DB', '#E3A33B', '#7B8FA1', '#B7CBD6', '#3E5C76', '#C2E8EB', '#D9E3EA'];

if (cfg) {
    const loc = cfg.locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB';
    const nf = new Intl.NumberFormat(loc, { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat(loc, { maximumFractionDigits: 1 });
    const money = (v) => new Intl.NumberFormat(loc, { style: 'currency', currency: cfg.currency || 'EGP', maximumFractionDigits: 0 }).format(v || 0);
    const compact = (v) => new Intl.NumberFormat(loc, { notation: 'compact', maximumFractionDigits: 1 }).format(v || 0);
    const t = (s, vars = {}) => String(s ?? '').replace(/:(\w+)/g, (m, k) => (k in vars ? vars[k] : m));
    const v = (x) => (cfg.i18n.v && cfg.i18n.v[x]) || x;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = C.muted;
    Chart.defaults.plugins.tooltip.rtl = rtl;
    Chart.defaults.plugins.legend.rtl = rtl;
    Chart.defaults.plugins.tooltip.backgroundColor = '#0e2431';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) Chart.defaults.animation = false; else Chart.defaults.animation.duration = 350;

    let pending = null;
    async function post(url, body = {}) {
        const res = await fetch(url, {
            method: 'POST', credentials: 'same-origin', signal: body.__signal,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(Object.fromEntries(Object.entries(body).filter(([k]) => k !== '__signal'))),
        });
        if (res.status === 401 || res.status === 419) { window.location.reload(); throw new Error('auth'); }
        if (!res.ok) throw new Error(String(res.status));
        return res.json();
    }
    async function get(url) {
        const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (res.status === 401) { window.location.reload(); throw new Error('auth'); }
        if (!res.ok) throw new Error(String(res.status));
        return res.json();
    }
    const stateBox = $('[data-state]');
    function showState(kind, html) {
        if (!stateBox) return;
        stateBox.hidden = !kind;
        stateBox.className = 'pt-state' + (kind ? ` pt-state--${kind}` : '');
        stateBox.innerHTML = html || '';
    }

    if (cfg.mode === 'members') members(); else analytics();

    // ------------------------------------------------------------------ dashboard + explorer
    function analytics() {
        const filters = {};
        const charts = {};
        let page = 1;
        let sort = 'date_desc';
        let dx = 'diagnosis_cost';
        let last = null;
        const fields = $$('[data-f]');
        const DRILL = { sub_category: 'sub_category', provider: 'provider', diagnosis: 'diagnosis', medical_category: 'medical_category', plan: 'plan',
            relation: 'relation', status: 'status', class: 'class', icd: 'icd', coverage: 'coverage', diagnosis_cost: 'diagnosis', diagnosis_freq: 'diagnosis', member_status: 'member_status' };

        let monthOptions = {};
        get(cfg.endpoints.options).then((o) => {
            $$('[data-options]').forEach((sel) => {
                (o[sel.dataset.options] || []).forEach((val) => sel.add(new Option(v(val), val)));
            });
            if (o.date_min) $$('[data-f="from"],[data-f="to"]').forEach((i) => { i.min = o.date_min; i.max = o.date_max; });
            monthOptions = o.months || {};
            renderMonths();
        }).catch(() => {});

        // Insurance months (multi-select) of the selected policy, or of the latest policy when none is selected.
        function monthPolicy() { return filters.period || cfg.latestPeriod; }
        function renderMonths() {
            const box = $('[data-months-list]');
            const wrap = $('[data-months-field]');
            if (!box || !wrap) return;
            const list = monthOptions[monthPolicy()] || [];
            wrap.hidden = !list.length;
            const sel = new Set((filters.months || []).map(Number));
            box.innerHTML = list.map((m) => `<label class="pt-months__opt"><input type="checkbox" value="${m.index}" ${sel.has(m.index) ? 'checked' : ''}><span>${esc(m.label)}</span></label>`).join('');
            $$('input', box).forEach((cb) => cb.addEventListener('change', () => {
                const chosen = $$('input:checked', box).map((x) => Number(x.value));
                if (chosen.length) filters.months = chosen; else delete filters.months;
                monthSummary();
                load();
            }));
            monthSummary();
        }
        function monthSummary() {
            const s = $('[data-months-summary]');
            if (!s) return;
            const n = (filters.months || []).length;
            const list = monthOptions[monthPolicy()] || [];
            s.textContent = !n ? cfg.i18n.all_months : n === 1 ? (list.find((m) => m.index === filters.months[0])?.label.split(' · ')[0] || '1') : t(cfg.i18n.months_selected, { n: nf.format(n) });
        }
        $('[data-f="period"]')?.addEventListener('change', () => { delete filters.months; setTimeout(renderMonths, 0); });

        let timer;
        fields.forEach((el) => el.addEventListener(el.tagName === 'INPUT' && el.type !== 'date' ? 'input' : 'change', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { readFields(); load(); }, el.type === 'search' || el.type === 'text' || el.type === 'number' ? 400 : 0);
        }));
        function readFields() {
            fields.forEach((el) => { const val = el.value.trim(); if (val) filters[el.dataset.f] = val; else delete filters[el.dataset.f]; });
            if (filters.months && !(monthOptions[monthPolicy()] || []).length) delete filters.months;
        }
        function setFilter(key, value) {
            if (key === 'months') { if (value && value.length) filters.months = value; else delete filters.months; renderMonths(); return; }
            if (value === null || value === undefined || value === '') delete filters[key]; else filters[key] = String(value);
            const el = $(`[data-f="${key}"]`);
            if (el) {
                if (el.tagName === 'SELECT' && value && ![...el.options].some((o) => o.value === String(value))) el.add(new Option(v(value), value));
                el.value = value ?? '';
            }
        }
        $('[data-reset]')?.addEventListener('click', () => { Object.keys(filters).forEach((k) => setFilter(k, '')); page = 1; load(); });
        const more = $('[data-more]');
        const moreBtn = $('[data-toggle-more]');
        moreBtn?.addEventListener('click', () => { more.hidden = !more.hidden; moreBtn.setAttribute('aria-expanded', String(!more.hidden)); });
        $('[data-close-more]')?.addEventListener('click', () => { more.hidden = true; moreBtn.setAttribute('aria-expanded', 'false'); });
        $('[data-sort]')?.addEventListener('change', (e) => { sort = e.target.value; page = 1; loadLines(); });
        $$('[data-dx]').forEach((b) => b.addEventListener('click', () => {
            dx = b.dataset.dx;
            $$('[data-dx]').forEach((x) => x.classList.toggle('is-on', x === b));
            $('[data-dx-title]').textContent = cfg.i18n.charts[dx];
            if (last) drawBar('diagnosis', last.charts[dx], dx === 'diagnosis_freq' ? 'lines' : 'total');
        }));
        $('[data-explorer-dim]')?.addEventListener('change', () => last && explorer(last));
        $$('[data-page]').forEach((b) => b.addEventListener('click', () => { page += b.dataset.page === 'next' ? 1 : -1; loadLines(); }));

        function chips() {
            const box = $('[data-chips]');
            const keys = Object.keys(filters);
            box.innerHTML = keys.map((k) => {
                let label = filters[k];
                if (k === 'months') {
                    const list = monthOptions[monthPolicy()] || [];
                    label = filters.months.map((i) => (list.find((m) => m.index === i)?.label.split(' · ')[0] || i)).join(', ');
                    return `<span class="pt-chip"><span>${esc(cfg.i18n.months)}: ${esc(label)}</span><button type="button" data-unset="months" aria-label="×">×</button></span>`;
                }
                const el = $(`[data-f="${k}"]`);
                if (el?.tagName === 'SELECT') label = el.selectedOptions[0]?.textContent || label;
                return `<span class="pt-chip"><span>${esc(cfg.i18n.f[k] || k)}: ${esc(v(label))}</span><button type="button" data-unset="${esc(k)}" aria-label="×">×</button></span>`;
            }).join('');
            $$('[data-unset]', box).forEach((b) => b.addEventListener('click', () => { setFilter(b.dataset.unset, ''); page = 1; load(); }));
            const advanced = keys.filter((k) => !['period', 'from', 'to', 'q', 'months'].includes(k)).length;
            const c = $('[data-more-count]');
            if (c) { c.hidden = !advanced; c.textContent = advanced; }
        }

        async function load() {
            page = 1;
            chips();
            pending?.abort();
            pending = new AbortController();
            document.body.classList.add('pt-loading');
            showState(null);
            try {
                const data = await post(cfg.endpoints.summary, { ...filters, __signal: pending.signal });
                last = data;
                coverage(data.coverage);
                const none = !!data.no_data;
                $('[data-nodata]')?.toggleAttribute('hidden', !none);
                $('[data-hasdata]')?.toggleAttribute('hidden', none);
                $('[data-estimates-note]')?.toggleAttribute('hidden', none || !data.has_estimates);
                if (none) return;
                if (data.suppressed) {
                    showState('suppressed', `<strong>${esc(cfg.i18n.suppressed_title)}</strong><span>${esc(t(cfg.i18n.suppressed_text, { k: data.threshold }))}</span>`);
                    kpis(null);
                    Object.values(charts).forEach((ch) => { ch.data.labels = []; ch.data.datasets.forEach((d) => { d.data = []; }); ch.update('none'); });
                } else {
                    kpis(data);
                    if (data.kpis.lines === 0) showState('empty', esc(cfg.i18n.empty));
                    render(data);
                }
                if (cfg.claimLines) loadLines();
                if (cfg.family) loadFamilies(1);
            } catch (e) {
                if (e.name === 'AbortError') return;
                showState('error', `<span>${esc(cfg.i18n.error)}</span><button type="button" class="pt-btn pt-btn--soft" data-retry>${esc(cfg.i18n.retry)}</button>`);
                $('[data-retry]')?.addEventListener('click', load);
            } finally {
                document.body.classList.remove('pt-loading');
                $$('.pt-kpi--skeleton').forEach((k) => k.classList.remove('pt-kpi--skeleton'));
            }
        }

        function coverage(c) {
            if (!c) return;
            $$('[data-cov]').forEach((el) => {
                const k = el.dataset.cov;
                el.textContent = c[k] || (k === 'data_through_label' ? cfg.i18n.not_published : '—');
            });
        }

        function kpis(d) {
            const k = d?.kpis;
            const set = (key, value, sub = '') => {
                const card = $(`[data-kpi="${key}"]`);
                if (!card) return;
                $('.pt-kpi__value', card).textContent = value;
                $('.pt-kpi__sub', card).textContent = sub;
            };
            if (!k) { ['total', 'lines', 'members', 'avg_member', 'avg_line', 'employees', 'principal', 'dependent', 'inpatient', 'chronic'].forEach((x) => set(x, '—')); return; }
            const pct = (x) => (k.total ? `${nf1.format((x / k.total) * 100)}%` : '0%');
            const range = k.first_date ? `${k.first_date} → ${k.last_date}` : '';
            set('total', money(k.total), range);
            set('lines', nf.format(k.lines), '');
            set('members', nf.format(k.members), d.members_context ? t(cfg.i18n.kpi.of_active, { c: nf.format(d.members_context.claimants), pct: `${nf1.format(d.members_context.claimant_share)}%`, n: nf.format(d.members_context.active) }) : '');
            set('avg_member', money(k.avg_member), '');
            set('avg_line', money(k.avg_line), '');
            set('employees', nf.format(k.employees), '');
            set('principal', money(k.principal), t(cfg.i18n.kpi.share, { pct: pct(k.principal) }));
            set('dependent', money(k.dependent), t(cfg.i18n.kpi.share, { pct: pct(k.dependent) }));
            set('inpatient', money(k.inpatient), t(cfg.i18n.kpi.share, { pct: pct(k.inpatient) }));
            set('chronic', money(k.chronic), t(cfg.i18n.kpi.share, { pct: pct(k.chronic) }));
        }

        function render(d) {
            drawMonthly(d.monthly);
            if (cfg.mode === 'dashboard') {
                drawDonut('sub_category', d.charts.sub_category);
                drawBar('provider', d.charts.provider, 'total');
                drawBar('diagnosis', d.charts[dx], dx === 'diagnosis_freq' ? 'lines' : 'total');
                drawBar('medical_category', d.charts.medical_category, 'total');
                drawBar('plan', d.charts.plan, 'total', false);
                drawBar('icd', d.charts.icd, 'total');
                drawBar('coverage', d.charts.coverage, 'total');
                drawDonut('relation', d.charts.relation, true);
                drawDonut('status', d.charts.status, true);
                drawDonut('class', d.charts.class, true);
                topMembers(d.charts.top_members);
            } else {
                explorer(d);
            }
        }

        function note(key, block) {
            const el = $(`[data-note="${key}"]`);
            if (!el) return;
            const parts = [];
            if (block?.other) parts.push(`${t(cfg.i18n.charts.other, { n: block.other.groups })}: ${money(block.other.total)}`);
            if (block?.suppressed) parts.push(`${t(cfg.i18n.charts.suppressed, { n: block.suppressed.groups, k: block.suppressed.threshold })}: ${money(block.suppressed.total)}`);
            el.hidden = !parts.length;
            el.textContent = parts.join(' · ');
        }

        function drill(key, value) {
            const f = DRILL[key];
            if (!f || value === undefined) return;
            setFilter(f, value);
            load().then(() => $('#records')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        }

        function drawMonthly(rows) {
            const el = $('[data-chart="monthly"]');
            if (!el) return;
            const labels = rows.map((r) => (r.kind === 'insurance' ? r.label.split(' · ') : new Date(`${r.month}-01T00:00:00`).toLocaleDateString(cfg.locale === 'ar' ? 'ar-EG' : 'en-GB', { month: 'short', year: '2-digit' })));
            const data = { labels, datasets: [
                { type: 'bar', label: cfg.i18n.charts.amount, data: rows.map((r) => r.total), backgroundColor: C.navy, borderRadius: 6, maxBarThickness: 44, yAxisID: 'y', order: 2 },
                { type: 'line', label: cfg.i18n.charts.lines, data: rows.map((r) => r.lines), borderColor: C.teal, backgroundColor: 'rgba(13,167,178,.12)', fill: true, tension: .35, pointRadius: 3, pointBackgroundColor: C.teal, yAxisID: 'y1', order: 1 },
            ] };
            if (charts.monthly) { charts.monthly.data = data; charts.monthly._rows = rows; charts.monthly.update('none'); return; }
            charts.monthly = new Chart(el, {
                data, options: {
                    maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                    scales: {
                        x: { reverse: rtl, grid: { display: false } },
                        y: { position: rtl ? 'right' : 'left', grid: { color: C.grid }, ticks: { callback: (x) => compact(x) } },
                        y1: { position: rtl ? 'left' : 'right', grid: { display: false }, beginAtZero: true, ticks: { precision: 0, callback: (x) => nf.format(x) } },
                    },
                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                        tooltip: { callbacks: { title: (c) => { const r = charts.monthly._rows[c[0].dataIndex]; return r?.kind === 'insurance' ? r.label : c[0].label; }, label: (c) => `${c.dataset.label}: ${c.datasetIndex === 0 ? money(c.raw) : nf.format(c.raw)}` } } },
                    onClick: (e, els) => {
                        const r = els.length ? charts.monthly._rows[els[0].index] : null;
                        if (!r) return;
                        if (r.kind === 'insurance') {
                            setFilter('months', [r.index]);
                            load().then(() => $('#records')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                            return;
                        }
                        const [y, m] = r.month.split('-').map(Number);
                        const end = new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10);
                        setFilter('from', `${r.month}-01`); setFilter('to', end);
                        load().then(() => $('#records')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                    },
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                },
            });
            charts.monthly._rows = rows;
        }

        function card(el, small = false) { return small ? el.closest('.pt-chart')?.parentElement : el.closest('article,section'); }
        function drawBar(key, block, metric = 'total', horizontal = true) {
            const el = $(`[data-chart="${key}"]`);
            if (el) card(el).hidden = !block;
            if (!el || !block) return;
            const items = block.items || [];
            const labels = items.map((i) => v(i.label));
            const short = labels.map((l) => (l.length > 34 ? `${l.slice(0, 32)}…` : l));
            const data = { labels: short, datasets: [{ data: items.map((i) => i[metric]), backgroundColor: items.map((_, i) => (i === 0 ? C.navy : i < 3 ? '#2E86A8' : C.teal)), borderRadius: 6, maxBarThickness: 26 }] };
            note(key, block);
            const fmt = metric === 'lines' ? (x) => nf.format(x) : (x) => money(x);
            if (charts[key]) { charts[key].data = data; charts[key]._items = items; charts[key]._full = labels; charts[key]._fmt = fmt; charts[key].update('none'); return; }
            const valueAxis = { grid: { color: C.grid }, ticks: { callback: (x) => compact(x) }, reverse: horizontal && rtl };
            const catAxis = { grid: { display: false }, position: horizontal && rtl ? 'right' : undefined, reverse: !horizontal && rtl, ticks: { autoSkip: false } };
            charts[key] = new Chart(el, {
                type: 'bar', data, options: {
                    indexAxis: horizontal ? 'y' : 'x', maintainAspectRatio: false,
                    interaction: { mode: 'index', axis: horizontal ? 'y' : 'x', intersect: false },
                    scales: horizontal ? { x: valueAxis, y: catAxis } : { x: catAxis, y: { ...valueAxis, reverse: false, position: rtl ? 'right' : 'left' } },
                    plugins: { legend: { display: false }, tooltip: { callbacks: {
                        title: (c) => charts[key]._full[c[0].dataIndex],
                        label: (c) => { const it = charts[key]._items[c.dataIndex]; return [`${cfg.i18n.charts.amount}: ${money(it.total)}`, `${cfg.i18n.charts.lines}: ${nf.format(it.lines)}`, `${cfg.i18n.col.members}: ${nf.format(it.members)}`]; },
                    } } },
                    onClick: (e, els) => els.length && drill(key === 'diagnosis' ? dx : key, charts[key]._items[els[0].index]?.label),
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                },
            });
            charts[key]._items = items; charts[key]._full = labels; charts[key]._fmt = fmt;
        }

        function drawDonut(key, block, small = false) {
            const el = $(`[data-chart="${key}"]`);
            if (el) card(el, small).hidden = !block;
            if (!el || !block) return;
            const items = block.items || [];
            const data = { labels: items.map((i) => v(i.label)), datasets: [{ data: items.map((i) => i.total), backgroundColor: PALETTE, borderColor: '#fff', borderWidth: 2, hoverOffset: 6 }] };
            if (charts[key]) { charts[key].data = data; charts[key]._items = items; charts[key].update('none'); return; }
            charts[key] = new Chart(el, {
                type: 'doughnut', data, options: {
                    maintainAspectRatio: false, cutout: small ? '62%' : '58%',
                    plugins: {
                        legend: { position: small ? 'bottom' : (window.innerWidth < 640 ? 'bottom' : (rtl ? 'left' : 'right')), labels: { usePointStyle: true, boxWidth: 8, padding: small ? 8 : 12, font: { size: small ? 11 : 12 } } },
                        tooltip: { callbacks: { label: (c) => { const tot = c.dataset.data.reduce((a, b) => a + b, 0) || 1; return `${c.label}: ${money(c.raw)} (${nf1.format((c.raw / tot) * 100)}%)`; } } },
                    },
                    onClick: (e, els) => els.length && drill(key, charts[key]._items[els[0].index]?.label),
                    onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
                },
            });
            charts[key]._items = items;
        }

        function topMembers(rows) {
            const tb = $('[data-top-members] tbody');
            if (!tb) return;
            const tc = cfg.topCols || {};
            tb.innerHTML = (rows || []).map((r) => `<tr><td>${esc(r.label)}</td>${tc.staff_no ? `<td dir="ltr">${esc(r.staff_no ?? '')}</td>` : ''}${tc.relation ? `<td>${esc(v(r.relation ?? ''))}</td>` : ''}<td class="num">${nf.format(r.lines)}</td><td class="num">${money(r.total)}</td></tr>`).join('')
                || `<tr><td colspan="5" class="pt-empty">${esc(cfg.i18n.empty)}</td></tr>`;
        }

        function explorer(d) {
            const dim = $('[data-explorer-dim]').value;
            const block = d.charts?.[dim];
            const tb = $('[data-explorer] tbody');
            const items = block?.items || [];
            const total = d.kpis?.total || 0;
            const max = Math.max(1, ...items.map((i) => i.total));
            tb.innerHTML = items.map((i, n) => `<tr data-row="${n}"><td>${esc(v(i.label))}<span class="pt-bar"><b style="width:${((i.total / max) * 100).toFixed(1)}%"></b></span></td>
                <td class="num">${money(i.total)}</td><td class="num">${total ? nf1.format((i.total / total) * 100) : 0}%</td><td class="num">${nf.format(i.lines)}</td><td class="num">${nf.format(i.members)}</td></tr>`).join('')
                || `<tr><td colspan="5" class="pt-empty">${esc(cfg.i18n.empty)}</td></tr>`;
            $$('tr[data-row]', tb).forEach((tr) => tr.addEventListener('click', () => drill(dim, items[Number(tr.dataset.row)].label)));
            const n = $('[data-explorer-note]');
            const parts = [];
            if (block?.other) parts.push(`${t(cfg.i18n.charts.other, { n: block.other.groups })}: ${money(block.other.total)}`);
            if (block?.suppressed) parts.push(`${t(cfg.i18n.charts.suppressed, { n: block.suppressed.groups, k: block.suppressed.threshold })}: ${money(block.suppressed.total)}`);
            n.hidden = !parts.length; n.textContent = parts.join(' · ');
        }

        let linesCtl = null;
        async function loadLines() {
            const tb = $('[data-records] tbody');
            if (!tb) return;
            linesCtl?.abort();
            linesCtl = new AbortController();
            let cols = $$('[data-records] thead th').length;
            tb.innerHTML = `<tr><td colspan="${cols}" class="pt-empty">${esc(cfg.i18n.loading)}</td></tr>`;
            try {
                const r = await post(cfg.endpoints.claims, { ...filters, page, per_page: 25, sort, __signal: linesCtl.signal });
                $('[data-records-sub]').textContent = t(cfg.i18n.records_sub, { n: nf.format(r.total) });
                // Columns come from the server (admin field visibility + permissions); hidden fields are never sent.
                const shown = (r.columns || ['date']).filter((c) => c !== 'icd' || !(r.columns || []).includes('diagnosis'));
                const head = $('[data-records-head]');
                if (head) head.innerHTML = shown.map((c) => `<th>${esc(cfg.i18n.col[c] || cfg.i18n.f[c] || c)}</th>`).join('') + `<th class="num">${esc(cfg.i18n.col.amount)}</th>`;
                cols = shown.length + 1;
                const cell = (c, x) => {
                    if (c === 'date' || c === 'staff_no' || c === 'member_no') return `<td dir="ltr">${esc(x[c] ?? '')}</td>`;
                    if (c === 'diagnosis') return `<td class="wrap">${x.icd ? `<span class="pt-tag" dir="ltr">${esc(x.icd)}</span> ` : ''}${esc(x.diagnosis ?? '')}</td>`;
                    if (c === 'icd') return `<td dir="ltr">${esc(x.icd ?? '')}</td>`;
                    if (c === 'status') return `<td>${x.status ? `<span class="pt-tag ${x.status === 'Validated' ? 'pt-tag--ok' : 'pt-tag--warn'}">${esc(v(x.status))}</span>` : ''}</td>`;
                    if (c === 'chronic') return `<td>${x.chronic ? esc(cfg.i18n.yes) : ''}</td>`;
                    return `<td>${esc(v(x[c] ?? ''))}</td>`;
                };
                if (r.suppressed || !r.data.length) {
                    tb.innerHTML = `<tr><td colspan="${cols}" class="pt-empty">${esc(r.suppressed ? t(cfg.i18n.suppressed_text, { k: r.threshold }) : cfg.i18n.empty)}</td></tr>`;
                } else {
                    tb.innerHTML = r.data.map((x) => `<tr>${shown.map((c) => cell(c, x)).join('')}<td class="num">${money(x.amount)}</td></tr>`).join('');
                }
                page = r.page;
                $('[data-page-label]').textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
                $('[data-page="prev"]').disabled = r.page <= 1;
                $('[data-page="next"]').disabled = r.page >= r.last_page;
            } catch (e) {
                if (e.name !== 'AbortError') tb.innerHTML = `<tr><td colspan="${cols}" class="pt-empty">${esc(cfg.i18n.error)}</td></tr>`;
            }
        }

        // ---------------------------------------------- Consumption Family View
        let fpage = 1;
        let fq = '';
        let famCtl = null;
        const fbox = $('[data-family-list]');
        let ftimer;
        $('[data-family-q]')?.addEventListener('input', (e) => { clearTimeout(ftimer); ftimer = setTimeout(() => { fq = e.target.value.trim(); loadFamilies(1); }, 400); });
        $$('[data-fpage]').forEach((b) => b.addEventListener('click', () => loadFamilies(fpage + (b.dataset.fpage === 'next' ? 1 : -1))));
        async function loadFamilies(p) {
            if (!fbox) return;
            famCtl?.abort();
            famCtl = new AbortController();
            fbox.innerHTML = `<p class="pt-empty">${esc(cfg.i18n.loading)}</p>`;
            try {
                const r = await post(cfg.endpoints.families, { ...filters, page: p, family_q: fq, __signal: famCtl.signal });
                fpage = r.page;
                const F = cfg.i18n.family;
                fbox.innerHTML = r.data.length ? r.data.map((f) => `<article class="pt-family" data-fkey="${esc(f.key)}">
                    <button type="button" class="pt-family__head" aria-expanded="false">
                        <span class="pt-family__who"><strong>${esc(f.principal || F.unknown_principal)}</strong>${f.staff_no ? `<small dir="ltr">${esc(f.staff_no)}</small>` : ''}</span>
                        <span class="pt-family__stat"><small>${esc(F.members)}</small><b>${nf.format(f.members)}</b></span>
                        <span class="pt-family__stat"><small>${esc(cfg.i18n.col.lines)}</small><b>${nf.format(f.lines)}</b></span>
                        <span class="pt-family__stat pt-family__stat--total"><small>${esc(F.combined)}</small><b>${money(f.total)}</b></span>
                        <span class="pt-family__chev" aria-hidden="true">▾</span>
                    </button><div class="pt-family__body" hidden></div></article>`).join('')
                    : `<p class="pt-empty">${esc(F.none)}</p>`;
                $$('.pt-family__head', fbox).forEach((btn) => btn.addEventListener('click', () => toggleFamily(btn)));
                const lab = $('[data-fpage-label]');
                if (lab) lab.textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
                $('[data-fpage="prev"]').disabled = r.page <= 1;
                $('[data-fpage="next"]').disabled = r.page >= r.last_page;
            } catch (e) {
                if (e.name !== 'AbortError') fbox.innerHTML = `<p class="pt-empty">${esc(cfg.i18n.error)}</p>`;
            }
        }
        async function toggleFamily(btn) {
            const art = btn.closest('[data-fkey]');
            const body = $('.pt-family__body', art);
            const open = btn.getAttribute('aria-expanded') === 'true';
            btn.setAttribute('aria-expanded', String(!open));
            body.hidden = open;
            if (open || body.dataset.loaded) return;
            body.innerHTML = `<p class="pt-empty">${esc(cfg.i18n.loading)}</p>`;
            try {
                const d = await post(cfg.endpoints.family, { ...filters, key: art.dataset.fkey });
                const F = cfg.i18n.family;
                const bd = (rows, title) => (rows && rows.length ? `<div class="pt-family__bd"><h4>${esc(title)}</h4>${rows.map((x) => `<div class="pt-minibar"><span>${esc(v(x.label))}</span><strong>${money(x.total)}</strong></div>`).join('')}</div>` : '');
                const person = (m) => `<div class="pt-fmember"><div class="pt-fmember__head"><span><strong>${esc(m.name || '—')}</strong>${m.staff_no ? ` <small dir="ltr">${esc(m.staff_no)}</small>` : ''}
                    <span class="pt-tag ${m.role === 'principal' ? 'pt-tag--ok' : ''}">${esc(m.relation ? v(m.relation) : (m.role === 'principal' ? F.principal : F.dependent))}</span></span>
                    <span class="pt-fmember__amt">${money(m.total)} <small>· ${nf.format(m.lines)} ${esc(cfg.i18n.col.lines)}</small></span></div>
                    <div class="pt-family__bds">${bd(m.sub_category, F.by_sub)}${bd(m.medical_category, F.by_cat)}${bd(m.diagnosis, F.by_diag)}</div></div>`;
                body.innerHTML = `${d.members.map(person).join('')}
                    <div class="pt-fmember pt-fmember--total"><div class="pt-fmember__head"><strong>${esc(F.combined)}</strong><span class="pt-fmember__amt">${money(d.total)} <small>· ${nf.format(d.lines)} ${esc(cfg.i18n.col.lines)}</small></span></div>
                    <div class="pt-family__bds">${bd(d.combined.sub_category, F.by_sub)}${bd(d.combined.medical_category, F.by_cat)}${bd(d.combined.diagnosis, F.by_diag)}</div></div>`;
                body.dataset.loaded = '1';
            } catch (e) {
                body.innerHTML = `<p class="pt-empty">${esc(cfg.i18n.error)}</p>`;
            }
        }

        load();
    }

    // ------------------------------------------------------------------ active members
    function members() {
        const f = {};
        let page = 1;
        let view = 'list';
        let optionsDone = false;
        const inputs = $$('[data-m]');
        let timer;
        inputs.forEach((el) => el.addEventListener(el.type === 'search' ? 'input' : 'change', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { inputs.forEach((i) => { if (i.value.trim()) f[i.dataset.m] = i.value.trim(); else delete f[i.dataset.m]; }); page = 1; load(); }, el.type === 'search' ? 400 : 0);
        }));
        $('[data-mreset]')?.addEventListener('click', () => { inputs.forEach((i) => { i.value = ''; }); Object.keys(f).forEach((k) => delete f[k]); page = 1; load(); });
        $$('[data-page]').forEach((b) => b.addEventListener('click', () => { page += b.dataset.page === 'next' ? 1 : -1; load(); }));
        $$('[data-mview]').forEach((b) => b.addEventListener('click', () => {
            view = b.dataset.mview;
            $$('[data-mview]').forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', String(x === b)); });
            page = 1; load();
        }));
        // Export: POST the current filters (never in the URL).
        $('[data-export]')?.addEventListener('submit', (e) => {
            $$('input[data-x]', e.target).forEach((i) => i.remove());
            Object.entries(f).forEach(([k, val]) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = val; i.dataset.x = '1'; e.target.append(i); });
        });

        const cell = (c, m) => (c === 'age' ? `<td class="num">${m.age ?? ''}</td>`
            : ['member_no', 'staff_no', 'start_date', 'expiry_date', 'first_eligibility_date'].includes(c) ? `<td dir="ltr">${esc(m[c] ?? '')}</td>`
                : `<td>${esc(v(m[c] ?? ''))}</td>`);

        async function load() {
            const tb = $('[data-mtable] tbody');
            const head = $('[data-mtable] thead tr');
            tb.innerHTML = `<tr><td colspan="10" class="pt-empty">${esc(cfg.i18n.loading)}</td></tr>`;
            showState(null);
            try {
                const r = await post(cfg.endpoints.members, { ...f, page, view });
                if (!optionsDone) {
                    Object.entries(r.options).forEach(([k, vals]) => { const sel = $(`[data-m="${k}"]`); vals.forEach((x) => sel?.add(new Option(v(x), x))); });
                    $$('select[data-m]').forEach((sel) => { if (!r.filterable.includes(sel.dataset.m)) sel.closest('label').hidden = true; });
                    const tog = $('[data-mviews]');
                    if (tog) tog.hidden = !r.stats.families_available;
                    optionsDone = true;
                }
                const s = r.stats;
                $('[data-ms="total"]').textContent = nf.format(s.total);
                $('[data-ms="principals"]').textContent = nf.format(s.principals);
                $('[data-ms="dependents"]').textContent = nf.format(s.dependents);
                const plans = $('[data-ms="by_plan"]');
                plans.closest('article').hidden = !s.by_plan.length;
                const max = Math.max(1, ...s.by_plan.map((p) => p.n));
                plans.innerHTML = s.by_plan.map((p) => `<div class="pt-minibar"><span>${esc(v(p.label))}</span><strong>${nf.format(p.n)}</strong><i><b style="width:${((p.n / max) * 100).toFixed(1)}%"></b></i></div>`).join('');
                const cols = r.columns || [];
                const fam = r.view === 'family';
                head.innerHTML = (fam ? `<th class="pt-col-toggle"><span class="pt-sr">+</span></th>` : '') + cols.map((c) => `<th ${c === 'age' ? 'class="num"' : ''}>${esc(cfg.i18n.cols[c] || c)}</th>`).join('')
                    + (fam ? `<th class="num">${esc(cfg.i18n.family_size)}</th>` : '');
                const span = cols.length + (fam ? 2 : 0);
                if (!r.data.length) {
                    tb.innerHTML = `<tr><td colspan="${span}" class="pt-empty">${esc(cfg.i18n.empty)}</td></tr>`;
                } else if (fam) {
                    tb.innerHTML = r.data.map((m, i) => `<tr class="pt-fam-row">
                        <td>${m.dependents.length ? `<button type="button" class="pt-expand" data-exp="${i}" aria-expanded="false" title="${esc(t(cfg.i18n.show_dependents, { n: m.dependents.length }))}">+</button>` : ''}</td>
                        ${cols.map((c) => cell(c, m)).join('')}<td class="num"><span class="pt-tag ${m.linked ? 'pt-tag--ok' : ''}">${nf.format(m.family_size)}</span></td></tr>
                        ${m.dependents.map((d) => `<tr class="pt-dep-row" data-dep="${i}" hidden><td></td>${cols.map((c) => cell(c, d)).join('')}<td></td></tr>`).join('')}`).join('');
                    $$('[data-exp]', tb).forEach((b) => b.addEventListener('click', () => {
                        const open = b.getAttribute('aria-expanded') !== 'true';
                        b.setAttribute('aria-expanded', String(open)); b.textContent = open ? '−' : '+';
                        $$(`[data-dep="${b.dataset.exp}"]`, tb).forEach((tr) => { tr.hidden = !open; });
                    }));
                } else {
                    tb.innerHTML = r.data.map((m) => `<tr>${cols.map((c) => cell(c, m)).join('')}</tr>`).join('');
                }
                const note = $('[data-munlinked]');
                if (note) { note.hidden = !(fam && r.unlinked); note.textContent = fam && r.unlinked ? t(cfg.i18n.unlinked, { n: nf.format(r.unlinked) }) : ''; }
                page = r.page;
                $('[data-page-label]').textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
                $('[data-page="prev"]').disabled = r.page <= 1;
                $('[data-page="next"]').disabled = r.page >= r.last_page;
            } catch (e) {
                showState('error', `<span>${esc(cfg.i18n.error)}</span><button type="button" class="pt-btn pt-btn--soft" data-retry>${esc(cfg.i18n.retry)}</button>`);
                $('[data-retry]')?.addEventListener('click', load);
            }
        }
        load();
    }
}
