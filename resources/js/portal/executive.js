// Executive overview: one unfiltered request, curated KPIs, findings and charts. Nothing on this page filters on click.
import {
    cfg, $, $$, C, PALETTE, rtl, nf, money, money2, compactMoney, compact, pct, t, v, esc, post, showState, errorState,
    chart, gradient, barLabels, rankList, truncate,
} from './core';

const X = cfg?.i18n.exec;

export default async function executive() {
    try {
        showState(null);
        const r = await post(cfg.endpoints.overview, {});
        if (r.no_data) return;
        render(r);
    } catch (e) {
        errorState(executive);
    }
}

function setText(sel, text) { const el = $(sel); if (el) el.textContent = text; }

function render(r) {
    const k = r.kpis;
    const total = k.total || 0;
    $('[data-estimates-note]').hidden = !r.has_estimates;

    // Hero
    setText('[data-x="total"]', compactMoney(total));
    setText('[data-x="total_exact"]', money2(total));
    setText('[data-x="paid_lines"]', nf.format(k.paid_lines));
    setText('[data-x="claimants"]', nf.format(k.claimants));
    setText('[data-x="zero_note"]', k.zero_lines ? t(X.zero_note, { n: nf.format(k.zero_lines) }) : '');
    const m = r.monthly || [];
    if (m.length) setText('[data-x="months_span"]', m.length > 1 ? `${m[0].short} – ${m[m.length - 1].short}` : m[0].short);
    spark(m);

    // KPI cards
    const kpi = (key, value, sub, bar) => {
        const el = $(`[data-k="${key}"]`);
        if (!el) return;
        const val = $('.pt-kpi__value', el);
        if (val) val.textContent = value;
        const s = $('.pt-kpi__sub', el);
        if (s && sub != null) s.textContent = sub;
        const b = $('.pt-kpi__bar i', el);
        if (b && bar != null) b.style.setProperty('--w', `${Math.min(100, bar)}%`);
        el.classList.add('is-ready');
    };
    kpi('avg_line', money(k.avg_line), `${nf.format(k.paid_lines)} ${X.transactions}`);
    kpi('avg_member', money(k.avg_member), null);
    if (k.top_service) kpi('top_service', v(k.top_service.label), `${compactMoney(k.top_service.total)} · ${t(X.share_of_total, { pct: pct(k.top_service.share) })}`, k.top_service.share);
    else $('[data-k="top_service"]')?.remove();
    const topPlan = k.class_count > 1 ? k.top_class : k.top_plan;
    if (topPlan) {
        const lab = $('[data-k="top_plan"] .pt-kpi__label');
        if (lab && k.class_count > 1) lab.textContent = X.top_class;
        kpi('top_plan', v(topPlan.label), `${compactMoney(topPlan.total)} · ${t(X.share_of_total, { pct: pct(topPlan.share) })}`, topPlan.share);
    } else $('[data-k="top_plan"]')?.remove();
    if (k.principal != null) {
        const p = total ? (k.principal / total) * 100 : 0;
        const d = total ? (k.dependent / total) * 100 : 0;
        const sp = $('[data-k="split"]');
        if (sp) {
            $('.pt-split__a', sp).style.setProperty('--w', `${p}%`);
            $('.pt-split__b', sp).style.setProperty('--w', `${d}%`);
            $('[data-s="principal"]', sp).textContent = `${compactMoney(k.principal)} · ${pct(p)}`;
            $('[data-s="dependent"]', sp).textContent = `${compactMoney(k.dependent)} · ${pct(d)}`;
            sp.classList.add('is-ready');
        }
    }
    kpi('inpatient', compactMoney(k.inpatient.total), t(X.inpatient_sub, { lines: pct(k.inpatient.line_share), share: pct(k.inpatient.share) }));
    if (k.families != null) kpi('families', nf.format(k.families), null);
    $('[data-k="through"]')?.classList.add('is-ready');

    insights(r);
    trend(m);
    compare(m);
    services(r);
    providers(r);
    plans(r);
    relation(r);
    if ($('[data-rank="diagnoses"]')) {
        rankList($('[data-rank="diagnoses"]'), r.diagnoses, { total, color: C.teal7, meta: (x) => `${nf.format(x.lines)} ${esc(X.transactions)}` });
    }
    claimantConc(r.claimants);
    bands(r.bands);
}

function spark(m) {
    if (!m.length) return;
    chart('spark', {
        type: 'line',
        data: { labels: m.map((x) => x.short), datasets: [{ data: m.map((x) => x.total), borderColor: '#9ADDE2', borderWidth: 2.5, tension: 0.4, pointRadius: 3, pointBackgroundColor: '#fff',
            fill: true, backgroundColor: (c) => (c.chart.chartArea ? gradient(c.chart.ctx, c.chart.chartArea, 'rgba(154,221,226,.45)', 'rgba(154,221,226,0)') : 'transparent') }] },
        options: { events: [], plugins: { tooltip: { enabled: false } }, scales: { x: { display: false, reverse: rtl }, y: { display: false, beginAtZero: true } }, layout: { padding: 4 } },
    });
}

function insights(r) {
    const k = r.kpis;
    const out = [];
    const I = X.ins;
    if (k.top_service) out.push(['chart', t(I.service, { label: `<strong>${esc(v(k.top_service.label))}</strong>`, share: `<strong>${pct(k.top_service.share)}</strong>` })]);
    if (k.inpatient.total && k.inpatient.share > k.inpatient.line_share * 3) out.push(['bed', t(I.inpatient, { lines: `<strong>${pct(k.inpatient.line_share)}</strong>`, share: `<strong>${pct(k.inpatient.share)}</strong>` })]);
    if (r.claimants) out.push(['people', t(I.claimants, { n: nf.format(r.claimants.top5.people), share: `<strong>${pct(r.claimants.top5.share)}</strong>` })]);
    const c = r.providers?.concentration;
    if (c && c.count > 10) out.push(['hospital', t(I.providers, { n: nf.format(c.count), share: `<strong>${pct(c.top10)}</strong>` })]);
    const m = r.monthly || [];
    if (m.length >= 2) {
        const a = m[m.length - 1]; const b = m[m.length - 2];
        if (b.total) {
            const ch = ((a.total - b.total) / b.total) * 100;
            out.push([ch >= 0 ? 'up' : 'down', t(ch >= 0 ? I.month_up : I.month_down, { m: esc(a.short), p: esc(b.short), pct: `<strong>${pct(Math.abs(ch))}</strong>` })]);
        }
    }
    const hi = (r.bands || []).filter((x) => x.from >= 5000);
    if (hi.length) {
        const ls = hi.reduce((s, x) => s + x.line_share, 0); const sh = hi.reduce((s, x) => s + x.share, 0);
        if (sh > 0) out.push(['coins', t(I.bands, { amt: money(5000), lines: `<strong>${pct(ls)}</strong>`, share: `<strong>${pct(sh)}</strong>` })]);
    }
    const icons = {
        chart: 'M5 9.2h3V19H5zM10.6 5h2.8v14h-2.8zm5.6 8H19v6h-2.8z', bed: 'M7 13c1.66 0 3-1.34 3-3S8.66 7 7 7s-3 1.34-3 3 1.34 3 3 3zm12-6h-8v7H3V5H1v15h2v-3h18v3h2v-9c0-2.21-1.79-4-4-4z',
        people: 'M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13z',
        hospital: 'M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-2 10h-4v4h-2v-4H7v-2h4V7h2v4h4v2z',
        up: 'm16 6 2.29 2.29-4.88 4.88-4-4L2 16.59 3.41 18l6-6 4 4 6.3-6.29L22 12V6z', down: 'm16 18 2.29-2.29-4.88-4.88-4 4L2 7.41 3.41 6l6 6 4-4 6.3 6.29L22 12v6z',
        coins: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z',
    };
    $('[data-insights]').innerHTML = out.slice(0, 6).map(([ic, html], i) => `<li class="pt-insight" style="--i:${i}"><span class="pt-insight__icon pt-insight__icon--${ic}" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="${icons[ic]}"/></svg></span><p>${html}</p></li>`).join('');
}

function trend(m) {
    chart('trend', {
        data: {
            labels: m.map((x) => x.short),
            datasets: [
                { type: 'line', label: cfg.i18n.an.kpi.total, data: m.map((x) => x.total), yAxisID: 'y', borderColor: C.navy, borderWidth: 3, tension: 0.35, pointRadius: 5, pointHoverRadius: 7,
                    pointBackgroundColor: '#fff', pointBorderColor: C.navy, pointBorderWidth: 2.5, fill: true, order: 1,
                    backgroundColor: (c) => (c.chart.chartArea ? gradient(c.chart.ctx, c.chart.chartArea, 'rgba(7,84,117,.22)', 'rgba(7,84,117,0)') : 'transparent') },
                { type: 'bar', label: X.paid_lines, data: m.map((x) => x.paid_lines), yAxisID: 'y1', backgroundColor: 'rgba(13,167,178,.28)', hoverBackgroundColor: 'rgba(13,167,178,.5)', borderRadius: 8, maxBarThickness: 54, order: 2 },
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: true, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 18 } },
                tooltip: { callbacks: {
                    title: (it) => m[it[0].dataIndex].label,
                    label: (c) => ` ${c.dataset.label}: ${c.dataset.yAxisID === 'y' ? money(c.raw) : nf.format(c.raw)}`,
                    afterBody: (it) => { const x = m[it[0].dataIndex]; return [`${X.avg_line}: ${money(x.avg_line)}`, `${X.claimants}: ${nf.format(x.claimants)}`]; },
                } },
            },
            scales: {
                x: { grid: { display: false }, reverse: rtl, ticks: { font: { weight: '600' } } },
                y: { beginAtZero: true, position: rtl ? 'right' : 'left', ticks: { callback: (x) => compact(x), maxTicksLimit: 5 }, border: { display: false } },
                y1: { beginAtZero: true, position: rtl ? 'left' : 'right', grid: { display: false }, ticks: { callback: (x) => compact(x), maxTicksLimit: 5 }, border: { display: false } },
            },
        },
    });
}

function compare(m) {
    const el = $('[data-compare]');
    if (!el) return;
    const max = Math.max(...m.map((x) => x.total), 1);
    el.innerHTML = m.map((x, i) => {
        const prev = m[i - 1];
        const ch = prev && prev.total ? ((x.total - prev.total) / prev.total) * 100 : null;
        return `<div class="pt-mcmp">
            <div class="pt-mcmp__head"><strong>${esc(x.short)}</strong><span>${esc(x.range || '')}</span></div>
            <div class="pt-mcmp__amount">${esc(compactMoney(x.total))}${ch === null ? '' : `<span class="pt-delta ${ch >= 0 ? 'is-up' : 'is-down'}">${ch >= 0 ? '▲' : '▼'} ${pct(Math.abs(ch))}</span>`}</div>
            <div class="pt-mcmp__bar"><i style="--w:${((x.total / max) * 100).toFixed(1)}%"></i></div>
            <div class="pt-mcmp__meta"><span>${nf.format(x.paid_lines)} ${esc(X.transactions)}</span><span>${esc(money(x.avg_line))} ${esc(X.avg_tx)}</span></div>
        </div>`;
    }).join('');
}

function services(r) {
    const b = r.services;
    if (!b) return;
    const total = r.kpis.total || 1;
    const lines = r.kpis.paid_lines || 1;
    rankList($('[data-rank="services"]'), b, { total, meta: (x) => `${nf.format(x.lines)} ${esc(X.transactions)} · ${esc(money(x.avg_line))} ${esc(X.avg_tx)}` });
    const items = [...b.items];
    if (b.other) items.push({ label: t(cfg.i18n.other, { n: b.other.groups }), total: b.other.total, lines: b.other.lines });
    chart('mix', {
        type: 'doughnut',
        data: { labels: items.map((x) => v(x.label)), datasets: [{ data: items.map((x) => x.total), backgroundColor: PALETTE, borderColor: '#fff', borderWidth: 3, hoverOffset: 8 }] },
        options: { cutout: '68%', plugins: { tooltip: { callbacks: { label: (c) => ` ${money(c.raw)} · ${pct((c.raw / total) * 100)}` } } } },
    });
    $('[data-donut-center="mix"]').innerHTML = `<strong>${esc(compactMoney(r.kpis.total))}</strong><span>${nf.format(r.kpis.paid_lines)} ${esc(X.transactions)}</span>`;
    $('[data-mix-legend]').innerHTML = `<div class="pt-mixrow pt-mixrow--head"><span></span><span>${esc(X.cost_share)}</span><span>${esc(X.volume_share)}</span></div>`
        + items.map((x, i) => {
            const cs = (x.total / total) * 100; const vs = (x.lines / lines) * 100;
            return `<div class="pt-mixrow"><span class="pt-mixrow__label"><i class="pt-dot" style="background:${PALETTE[i % PALETTE.length]}"></i>${esc(v(x.label))}</span>
                <span class="pt-mixrow__v"><b style="--w:${Math.min(100, cs).toFixed(1)}%;--c:${C.navy}"></b>${pct(cs)}</span>
                <span class="pt-mixrow__v"><b style="--w:${Math.min(100, vs).toFixed(1)}%;--c:${C.teal}"></b>${pct(vs)}</span></div>`;
        }).join('');
}

function providers(r) {
    const p = r.providers;
    if (!p) return;
    const items = p.items;
    chart('providers', {
        type: 'bar',
        data: { labels: items.map((x) => truncate(x.label, window.innerWidth < 600 ? 18 : 34)),
            datasets: [{ data: items.map((x) => x.total), backgroundColor: (c) => (c.dataIndex === 0 ? C.navy : c.dataIndex < 3 ? '#2B6F8E' : '#5E93AE'), borderRadius: 6, barThickness: 'flex', maxBarThickness: 22 }] },
        options: {
            indexAxis: 'y', layout: { padding: { right: rtl ? 0 : 64, left: rtl ? 64 : 0 } },
            plugins: { barLabels: { format: (x) => compactMoney(x) },
                tooltip: { callbacks: { title: (it) => items[it[0].dataIndex].label, label: (c) => ` ${money(c.raw)} · ${pct((c.raw / (r.kpis.total || 1)) * 100)}`, afterLabel: (c) => ` ${nf.format(items[c.dataIndex].lines)} ${X.transactions}` } } },
            scales: { x: { display: false, reverse: rtl, beginAtZero: true }, y: { position: rtl ? 'right' : 'left', grid: { display: false }, border: { display: false }, ticks: { color: C.ink, font: { size: 11.5 } } } },
        },
        plugins: [barLabels],
    });
    const c = p.concentration;
    $('[data-conc]').innerHTML = [[X.providers_count, nf.format(c.count)], [X.top1, pct(c.top1)], [X.top10, pct(c.top10)], [X.half, nf.format(c.half)]]
        .map(([a, b]) => `<div><dt>${esc(a)}</dt><dd>${esc(b)}</dd></div>`).join('');
    chart('pareto', {
        type: 'line',
        data: { labels: c.curve.map((x) => nf.format(x.n)), datasets: [{ data: c.curve.map((x) => x.share), borderColor: C.teal, borderWidth: 2.5, tension: 0.3, pointRadius: 3, pointBackgroundColor: '#fff', fill: true,
            backgroundColor: (cx) => (cx.chart.chartArea ? gradient(cx.chart.ctx, cx.chart.chartArea, 'rgba(13,167,178,.25)', 'rgba(13,167,178,0)') : 'transparent') }] },
        options: { plugins: { tooltip: { callbacks: { title: (it) => `${X.n_providers}: ${it[0].label}`, label: (cx) => ` ${X.cumulative}: ${pct(cx.raw)}` } } },
            scales: { x: { reverse: rtl, grid: { display: false }, title: { display: true, text: X.n_providers, font: { size: 11 } } }, y: { min: 0, max: 100, position: rtl ? 'right' : 'left', ticks: { callback: (x) => `${x}%`, stepSize: 25 }, border: { display: false } } } },
    });
}

function plans(r) {
    const single = r.kpis.single_class;
    const b = r.classes || r.plans;
    if (!$('[data-chart="plans"]')) return;
    if (r.classes) setText('[data-plans-title]', X.classes);
    const note = $('[data-single-class]');
    if (note && single && !r.classes) { note.hidden = false; note.textContent = t(X.single_class, { c: single }); }
    if (!b) { $('[data-chart="plans"]').closest('.pt-card').hidden = true; return; }
    const items = b.items;
    chart('plans', {
        type: 'bar',
        data: { labels: items.map((x) => truncate(v(x.label), 30)), datasets: [{ data: items.map((x) => x.total), backgroundColor: items.map((_, i) => PALETTE[i % PALETTE.length]), borderRadius: 8, maxBarThickness: 30 }] },
        options: {
            indexAxis: 'y', layout: { padding: { right: rtl ? 0 : 70, left: rtl ? 70 : 0 } },
            plugins: { barLabels: { format: (x) => compactMoney(x) },
                tooltip: { callbacks: { title: (it) => v(items[it[0].dataIndex].label), label: (c) => ` ${money(c.raw)} · ${pct((c.raw / (r.kpis.total || 1)) * 100)}`,
                    afterLabel: (c) => { const x = items[c.dataIndex]; return [` ${nf.format(x.members)} ${cfg.i18n.col.members}`, ` ${money(x.members ? x.total / x.members : 0)} ${X.per_member}`]; } } } },
            scales: { x: { display: false, reverse: rtl, beginAtZero: true }, y: { position: rtl ? 'right' : 'left', grid: { display: false }, border: { display: false }, ticks: { color: C.ink, font: { size: 12, weight: '600' } } } },
        },
        plugins: [barLabels],
    });
}

function relation(r) {
    const rows = r.relation;
    if (!rows || !$('[data-chart="relation"]')) return;
    const total = r.kpis.total || 1;
    const colors = { PRINCIPAL: C.navy, SPOUSE: C.teal, CHILD: C.amber };
    chart('relation', {
        type: 'doughnut',
        data: { labels: rows.map((x) => v(x.label)), datasets: [{ data: rows.map((x) => x.total), backgroundColor: rows.map((x, i) => colors[x.label] || PALETTE[i + 3]), borderColor: '#fff', borderWidth: 3, hoverOffset: 8 }] },
        options: { cutout: '68%', plugins: { tooltip: { callbacks: { label: (c) => ` ${money(c.raw)} · ${pct((c.raw / total) * 100)}` } } } },
    });
    const dep = rows.filter((x) => x.label !== 'PRINCIPAL').reduce((s, x) => s + x.total, 0);
    $('[data-donut-center="relation"]').innerHTML = `<strong>${pct((dep / total) * 100)}</strong><span>${esc(X.dependents)}</span>`;
    $('[data-relation-legend]').innerHTML = rows.map((x, i) => `<div class="pt-rel">
        <span class="pt-rel__label"><i class="pt-dot" style="background:${colors[x.label] || PALETTE[i + 3]}"></i>${esc(v(x.label))}</span>
        <strong>${esc(compactMoney(x.total))} <em>${pct((x.total / total) * 100)}</em></strong>
        <small>${nf.format(x.claimants)} ${esc(cfg.i18n.col.members)} · ${esc(money(x.avg_member))} ${esc(X.per_member)}</small></div>`).join('');
}

function claimantConc(c) {
    const el = $('[data-claimant-conc]');
    if (!el) return;
    if (!c) { el.closest('.pt-card').hidden = true; return; }
    el.innerHTML = ['top1', 'top5', 'top10', 'top20'].map((key) => {
        const p = { top1: 1, top5: 5, top10: 10, top20: 20 }[key];
        return `<div class="pt-conc__row"><div class="pt-conc__label"><strong>${esc(t(X.topn, { pct: `${nf.format(p)}%` }))}</strong><span>${esc(t(X.people_n, { n: nf.format(c[key].people) }))}</span></div>
            <div class="pt-conc__bar"><i style="--w:${c[key].share}%"></i><span class="pt-conc__ref" style="--w:${p}%"></span></div><strong class="pt-conc__val">${pct(c[key].share)}</strong></div>`;
    }).join('');
}

function bands(b) {
    if (!b) return;
    const lab = (x) => (x.to ? `${compact(x.from)}–${compact(x.to)}` : `${compact(x.from)}+`);
    chart('bands', {
        type: 'bar',
        data: { labels: b.map(lab), datasets: [
            { label: X.volume_share, data: b.map((x) => x.line_share), backgroundColor: 'rgba(13,167,178,.75)', borderRadius: 6, maxBarThickness: 38 },
            { label: X.cost_share, data: b.map((x) => x.share), backgroundColor: C.navy, borderRadius: 6, maxBarThickness: 38 },
        ] },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: true, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 18 } },
                barLabels: { format: (x) => (x >= 1 ? `${Math.round(x)}%` : '') },
                tooltip: { callbacks: { title: (it) => `${lab(b[it[0].dataIndex])} ${cfg.currency}`, label: (c) => ` ${c.dataset.label}: ${pct(c.raw)}`,
                    afterBody: (it) => { const x = b[it[0].dataIndex]; return [`${nf.format(x.lines)} ${X.transactions} · ${money(x.total)}`]; } } } },
            scales: { x: { reverse: rtl, grid: { display: false } }, y: { beginAtZero: true, position: rtl ? 'right' : 'left', ticks: { callback: (x) => `${x}%`, maxTicksLimit: 5 }, border: { display: false } } },
        },
        plugins: [barLabels],
    });
}
