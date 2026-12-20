// Detailed analysis + Zero-value transactions: client-initiated filters, aggregated results, and (authorised users only)
// employee search, person and family views. Individual claim records load only after a person is deliberately selected.
import {
    cfg, $, $$, C, nf, money, money2, compactMoney, pct, date, t, v, esc, post, get, showState, errorState,
    rankList, kpiCards, monthlyChart, debounce, initials,
} from './core';

const A = cfg?.i18n.an;
const Z = cfg?.i18n.zero;

export default function analysis() {
    const zero = cfg.mode === 'zero';
    const filters = {};
    let options = null;
    let person = null; // { ref }
    let claimsPage = 1;
    let sort = 'date_desc';
    let famPage = 1;
    let ctrl = null;

    const body = () => ({ ...filters });

    // ------------------------------------------------------------ filters
    async function loadOptions() {
        options = await get(cfg.endpoints.options);
        const pol = $('[data-f="period"]');
        if (pol && options.policies.length > 1) {
            pol.innerHTML = options.policies.map((p) => `<option value="${p.id}">${esc(p.name)}</option>`).join('');
            $('[data-policy-field]').hidden = false;
        }
        ['class', 'plan', 'sub_category'].forEach((k) => {
            const sel = $(`[data-f="${k}"]`);
            if (!sel) return;
            (options[k] || []).forEach((x) => sel.add(new Option(v(x), x)));
            // A filter with a single possible value adds nothing: keep it out of the way.
            sel.closest('[data-opt-field]').hidden = (options[k] || []).length < 2;
        });
        if (options.date_min) $$('input[type="date"][data-f]').forEach((i) => { i.min = options.date_min; i.max = options.date_max; });
        renderMonths();
    }

    function currentPolicy() {
        return filters.period || options?.policies[0]?.id;
    }

    function renderMonths() {
        const field = $('[data-months-field]');
        const list = $('[data-months-list]');
        const months = (options?.months || {})[currentPolicy()] || [];
        if (!field || !months.length) { if (field) field.hidden = true; return; }
        field.hidden = false;
        list.innerHTML = months.map((m) => `<label class="pt-check"><input type="checkbox" value="${m.index}" ${(filters.months || []).includes(m.index) ? 'checked' : ''}><span><strong>${esc(m.short)}</strong> <small>${esc(m.label.split('·').pop().trim())}</small></span></label>`).join('');
        $$('input', list).forEach((cb) => cb.addEventListener('change', () => {
            const sel = $$('input:checked', list).map((x) => Number(x.value));
            if (sel.length) filters.months = sel; else delete filters.months;
            monthsSummary();
            changed();
        }));
        monthsSummary();
    }
    function monthsSummary() {
        const n = (filters.months || []).length;
        $('[data-months-summary]').textContent = n ? (n === 1 ? (options.months[currentPolicy()] || []).find((m) => m.index === filters.months[0])?.short : t(cfg.i18n.months_selected, { n })) : cfg.i18n.all_months;
    }

    $$('select[data-f], input[type="date"][data-f]').forEach((el) => el.addEventListener('change', () => {
        const k = el.dataset.f;
        if (el.value) filters[k] = k === 'period' ? Number(el.value) : el.value; else delete filters[k];
        if (k === 'period') { delete filters.months; renderMonths(); }
        changed();
    }));

    // Type-ahead lookups (provider, diagnosis): server-side, top matches only.
    $$('[data-lookup]').forEach((box) => {
        const field = box.dataset.lookup;
        const input = $('input', box);
        const list = $('ul', box);
        let items = [];
        let active = -1;
        const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; };
        const pick = (val) => { filters[field] = val; input.value = val; close(); changed(); };
        const render = () => {
            list.innerHTML = items.map((x, i) => `<li role="option" data-i="${i}" class="${i === active ? 'is-active' : ''}">${esc(x)}</li>`).join('');
            list.hidden = !items.length; input.setAttribute('aria-expanded', String(!!items.length));
        };
        const search = debounce(async () => {
            const q = input.value.trim();
            try { items = (await post(cfg.endpoints.lookup, { field, q })).items; } catch { items = []; }
            active = -1; render();
        }, 220);
        input.addEventListener('input', () => {
            if (!input.value.trim() && filters[field]) { delete filters[field]; changed(); }
            search();
        });
        input.addEventListener('focus', () => { if (!items.length) search(); else render(); });
        input.addEventListener('keydown', (e) => {
            if (list.hidden) return;
            if (e.key === 'ArrowDown') { active = Math.min(items.length - 1, active + 1); render(); e.preventDefault(); }
            if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
            if (e.key === 'Enter' && active >= 0) { pick(items[active]); e.preventDefault(); }
            if (e.key === 'Escape') close();
        });
        list.addEventListener('mousedown', (e) => { const li = e.target.closest('li'); if (li) { e.preventDefault(); pick(items[Number(li.dataset.i)]); } });
        input.addEventListener('blur', () => setTimeout(close, 120));
    });

    function chips() {
        const box = $('[data-chips]');
        const labels = cfg.i18n.f;
        const out = [];
        Object.entries(filters).forEach(([k, val]) => {
            if (k === 'period') return;
            let text = Array.isArray(val) ? t(cfg.i18n.months_selected, { n: val.length }) : (k === 'from' || k === 'to' ? date(val) : v(val));
            if (k === 'months' && val.length === 1) text = (options.months[currentPolicy()] || []).find((m) => m.index === val[0])?.short || text;
            out.push(`<button type="button" class="pt-chip" data-chip="${k}"><span>${esc(labels[k] || k)}:</span> ${esc(text)} <b aria-hidden="true">×</b></button>`);
        });
        box.innerHTML = out.join('');
        $('[data-reset]').hidden = !out.length;
        $$('[data-chip]', box).forEach((b) => b.addEventListener('click', () => { clear(b.dataset.chip); changed(); }));
    }
    function clear(k) {
        delete filters[k];
        const el = $(`[data-f="${k}"]`);
        if (el) el.value = '';
        const lk = $(`[data-lookup="${k}"] input`);
        if (lk) lk.value = '';
        if (k === 'months') renderMonths();
    }
    $('[data-reset]')?.addEventListener('click', () => { Object.keys(filters).filter((k) => k !== 'period').forEach(clear); changed(); });

    const changed = debounce(() => { chips(); if (person) loadPerson(person.ref); else loadAgg(); }, 120);

    // ------------------------------------------------------------ aggregated
    async function loadAgg() {
        ctrl?.abort(); ctrl = new AbortController();
        showState(null);
        $('[data-agg]').classList.add('is-loading');
        try {
            const r = await post(zero ? cfg.endpoints.zero : cfg.endpoints.summary, body(), ctrl.signal);
            $('[data-agg]').classList.remove('is-loading');
            if (r.no_data) return;
            if (r.suppressed) {
                showState('suppressed', `<strong>${esc(cfg.i18n.suppressed_title)}</strong><span>${esc(t(cfg.i18n.suppressed_text, { k: r.threshold || 5 }))}</span>`);
                return;
            }
            const note = $('[data-estimates-note]');
            if (note) note.hidden = !r.has_estimates;
            zero ? renderZero(r) : renderAgg(r);
            if (!zero && cfg.family) loadFamilies(1);
        } catch (e) {
            if (e.name === 'AbortError') return;
            $('[data-agg]').classList.remove('is-loading');
            errorState(loadAgg);
        }
    }

    function renderAgg(r) {
        const k = r.kpis;
        kpiCards($('[data-agg-kpis]'), [
            { label: A.kpi.total, value: compactMoney(k.total), sub: money2(k.total) },
            { label: A.kpi.paid_lines, value: nf.format(k.paid_lines), sub: k.zero_lines ? t(cfg.i18n.exec.zero_note, { n: nf.format(k.zero_lines) }) : '' },
            { label: A.kpi.avg_line, value: money(k.avg_line) },
            { label: A.kpi.claimants, value: nf.format(k.claimants) },
            { label: A.kpi.avg_member, value: money(k.avg_member) },
        ]);
        monthlyChart('a-monthly', r.monthly, { barLabel: A.kpi.total, lineLabel: A.kpi.paid_lines });
        ['sub_category', 'provider', 'plan', 'diagnosis'].forEach((c) => {
            const el = $(`[data-arank="${c}"]`);
            if (!el) return;
            if (r.charts[c] === null || r.charts[c] === undefined) { el.closest('[data-agg-card]').hidden = true; return; }
            rankList(el, r.charts[c], { total: k.total, color: c === 'diagnosis' ? C.teal7 : C.navy,
                meta: (x) => `${nf.format(x.lines)} ${esc(cfg.i18n.exec.transactions)} · ${esc(money(x.avg_line))} ${esc(cfg.i18n.exec.avg_tx)}` });
        });
    }

    function renderZero(r) {
        const k = r.kpis;
        kpiCards($('[data-zero-kpis]'), [
            { label: Z.count, value: nf.format(k.zero_lines) },
            { label: Z.people, value: nf.format(k.people) },
            { label: Z.share, value: pct(k.share), sub: `${nf.format(k.all_lines)} ${cfg.i18n.exec.transactions}` },
            { label: Z.period, value: k.first_date ? `${date(k.first_date)}` : '—', sub: k.last_date ? `– ${date(k.last_date)}` : '' },
        ]);
        monthlyChart('z-monthly', r.monthly, { metric: 'zero_lines', lineMetric: null, barLabel: Z.count });
        ['sub_category', 'provider', 'plan'].forEach((c) => {
            const el = $(`[data-arank="${c}"]`);
            if (!el) return;
            if (!r.charts[c]) { el.closest('[data-agg-card]').hidden = true; return; }
            rankList(el, r.charts[c], { total: k.zero_lines, value: (x) => x.zero_lines, format: (n) => nf.format(n), color: C.teal7 });
        });
    }

    // ------------------------------------------------------------ families (ranked, expandable)
    async function loadFamilies(page) {
        const box = $('[data-family-list]');
        if (!box) return;
        try {
            const r = await post(cfg.endpoints.families, { ...body(), page });
            famPage = r.page;
            box.innerHTML = r.data.length ? r.data.map((f) => `<details class="pt-famrow" data-key="${esc(f.key)}">
                <summary><span class="pt-avatar">${esc(initials(f.principal || '?'))}</span>
                    <span class="pt-famrow__who"><strong>${esc(f.principal || A.no_principal)}</strong>${f.staff_no ? `<small dir="ltr">${esc(f.staff_no)}</small>` : ''}</span>
                    <span class="pt-famrow__n">${esc(f.members === 1 ? A.members_1 : t(A.members_n, { n: nf.format(f.members) }))}</span>
                    <span class="pt-famrow__total">${esc(money(f.total))}</span><span class="pt-famrow__chev" aria-hidden="true"></span></summary>
                <div class="pt-famrow__body" data-fbody></div></details>`).join('') : `<p class="pt-empty-inline">${esc(cfg.i18n.empty)}</p>`;
            $$('details.pt-famrow', box).forEach((d) => d.addEventListener('toggle', async () => {
                if (!d.open || d.dataset.loaded) return;
                d.dataset.loaded = '1';
                const b = $('[data-fbody]', d);
                b.innerHTML = `<p class="pt-empty-inline">${esc(cfg.i18n.loading)}</p>`;
                try { renderFamily(b, await post(cfg.endpoints.family, { ...body(), key: d.dataset.key })); } catch { b.innerHTML = `<p class="pt-empty-inline">${esc(cfg.i18n.error)}</p>`; delete d.dataset.loaded; }
            }));
            const pg = $('[data-fpager]');
            pg.hidden = r.last_page <= 1;
            $('[data-fpage-label]').textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
            $('[data-fpage="prev"]').disabled = r.page <= 1;
            $('[data-fpage="next"]').disabled = r.page >= r.last_page;
        } catch { box.innerHTML = `<p class="pt-empty-inline">${esc(cfg.i18n.error)}</p>`; }
    }
    $$('[data-fpage]').forEach((b) => b.addEventListener('click', () => loadFamilies(famPage + (b.dataset.fpage === 'next' ? 1 : -1))));

    function miniList(rows, total) {
        if (!rows || !rows.length) return '';
        const max = Math.max(...rows.map((x) => x.total), 1);
        return `<ul class="pt-mini">${rows.slice(0, 6).map((x) => `<li><span title="${esc(v(x.label))}">${esc(v(x.label))}</span><strong>${esc(money(x.total))}</strong><i style="--w:${((x.total / max) * 100).toFixed(1)}%"></i></li>`).join('')}</ul>`;
    }

    function renderFamily(el, f, currentRef) {
        const share = (x) => (f.total ? (x.total / f.total) * 100 : 0);
        el.innerHTML = `<div class="pt-famsum">
                <div><span>${esc(A.family_size)}</span><strong>${nf.format(f.size)}</strong></div>
                <div><span>${esc(A.family_total)}</span><strong>${esc(money2(f.total))}</strong></div>
                <div><span>${esc(A.kpi.paid_lines)}</span><strong>${nf.format(f.paid_lines)}</strong></div>
                <div class="pt-famsum__bar">${f.members.map((m, i) => `<i style="--w:${share(m).toFixed(2)}%;--c:${['#075475', '#0DA7B2', '#E3A33B', '#4F9DC4', '#0A7A84', '#9ADDE2', '#C8566B'][i % 7]}" title="${esc(m.name || '')}"></i>`).join('')}</div>
            </div>
            <div class="pt-fammembers">${f.members.map((m, i) => `<details class="pt-fammember ${m.ref === currentRef ? 'is-current' : ''}" ${m.ref === currentRef ? 'open' : ''}>
                <summary>
                    <span class="pt-avatar pt-avatar--${m.role === 'principal' ? 'p' : 'd'}" style="--c:${['#075475', '#0DA7B2', '#E3A33B', '#4F9DC4', '#0A7A84', '#9ADDE2', '#C8566B'][i % 7]}">${esc(initials(m.name))}</span>
                    <span class="pt-fammember__who"><strong>${esc(m.name || '—')}</strong>
                        <small>${m.relation ? `<span class="pt-tag">${esc(v(m.relation))}</span>` : `<span class="pt-tag">${esc(m.role === 'principal' ? A.principal : A.dependent)}</span>`}${m.staff_no ? ` <span dir="ltr">${esc(m.staff_no)}</span>` : ''}${m.member_no ? ` · <span dir="ltr">${esc(m.member_no)}</span>` : ''}</small></span>
                    <span class="pt-fammember__total"><strong>${esc(money(m.total))}</strong><small>${pct(share(m))} · ${nf.format(m.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</small></span>
                    <span class="pt-famrow__chev" aria-hidden="true"></span>
                </summary>
                <div class="pt-fammember__body">
                    ${m.first_date ? `<p class="pt-muted pt-small">${esc(A.first_last)}: ${esc(date(m.first_date))} – ${esc(date(m.last_date))}</p>` : ''}
                    <div class="pt-fammember__cols">
                        ${m.sub_category ? `<div><h3>${esc(A.by_service)}</h3>${miniList(m.sub_category)}</div>` : ''}
                        ${m.provider ? `<div><h3>${esc(A.by_provider)}</h3>${miniList(m.provider)}</div>` : ''}
                        ${m.diagnosis ? `<div><h3>${esc(A.by_diagnosis)}</h3>${miniList(m.diagnosis)}</div>` : ''}
                    </div>
                    ${m.ref !== currentRef ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-open-ref="${esc(m.ref)}">${esc(A.show_claims)} →</button>` : ''}
                </div></details>`).join('')}</div>
            ${f.combined && f.combined.sub_category ? `<div class="pt-famcombined"><h3>${esc(A.family_total)} · ${esc(A.by_service)}</h3>${miniList(f.combined.sub_category)}</div>` : ''}`;
        $$('[data-open-ref]', el).forEach((b) => b.addEventListener('click', () => selectPerson(b.dataset.openRef)));
    }

    // ------------------------------------------------------------ person search + view
    const search = $('[data-person-search]');
    if (search && cfg.identity) {
        const input = $('input', search);
        const list = $('.pt-search__list', search);
        const spin = $('[data-spin]', search);
        let items = [];
        let active = -1;
        let sctrl = null;
        const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); };
        const render = (msg) => {
            list.innerHTML = msg ? `<li class="pt-search__msg">${esc(msg)}</li>` : items.map((p, i) => `<li role="option" data-i="${i}" class="pt-search__item ${i === active ? 'is-active' : ''}">
                <span class="pt-avatar">${esc(initials(p.name))}</span>
                <span class="pt-search__who"><strong>${esc(p.name || '—')}</strong><small>${[p.staff_no ? `<span dir="ltr">${esc(p.staff_no)}</span>` : '', p.member_no ? `<span dir="ltr">${esc(p.member_no)}</span>` : '', p.relation ? esc(v(p.relation)) : ''].filter(Boolean).join(' · ')}</small></span>
                <span class="pt-search__amt">${zero ? esc(t(Z.n, { n: nf.format(p.zero_lines) })) : esc(money(p.total))}</span></li>`).join('');
            list.hidden = false; input.setAttribute('aria-expanded', 'true');
        };
        const run = debounce(async () => {
            const q = input.value.trim();
            if (q.length < 2) { close(); return; }
            sctrl?.abort(); sctrl = new AbortController();
            spin.hidden = false;
            try {
                items = (await post(cfg.endpoints.people, { q, scope: zero ? 'zero' : 'all' }, sctrl.signal)).items;
                active = items.length ? 0 : -1;
                items.length ? render() : render(A.search_none);
            } catch (e) { if (e.name !== 'AbortError') render(cfg.i18n.error); }
            spin.hidden = true;
        }, 250);
        input.addEventListener('input', run);
        input.addEventListener('keydown', (e) => {
            if (list.hidden || !items.length) return;
            if (e.key === 'ArrowDown') { active = Math.min(items.length - 1, active + 1); render(); e.preventDefault(); }
            if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
            if (e.key === 'Enter' && active >= 0) { e.preventDefault(); close(); selectPerson(items[active].ref); }
            if (e.key === 'Escape') close();
        });
        list.addEventListener('mousedown', (e) => { const li = e.target.closest('[data-i]'); if (li) { e.preventDefault(); close(); selectPerson(items[Number(li.dataset.i)].ref); } });
        input.addEventListener('blur', () => setTimeout(close, 150));
        input.addEventListener('focus', () => { if (items.length && input.value.trim().length >= 2) render(); });
    }

    function selectPerson(ref) {
        person = { ref };
        claimsPage = 1;
        loadPerson(ref);
        $('[data-person]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    $('[data-clear-person]')?.addEventListener('click', () => {
        person = null;
        $('[data-person]').hidden = true;
        $('[data-agg]').hidden = false;
        const inp = $('[data-person-search] input'); if (inp) inp.value = '';
        loadAgg();
    });

    async function loadPerson(ref) {
        const box = $('[data-person]');
        showState(null);
        box.classList.add('is-loading');
        try {
            const r = await post(cfg.endpoints.person, { ...body(), ref });
            $('[data-agg]').hidden = true;
            box.hidden = false;
            box.classList.remove('is-loading');
            renderPerson(r, ref);
            if (cfg.claimLines) loadClaims(1); else { $('[data-claims-card]').innerHTML = `<p class="pt-note">${esc(A.records_off)}</p>`; }
        } catch (e) {
            box.classList.remove('is-loading');
            errorState(() => loadPerson(ref));
        }
    }

    function renderPerson(r, ref) {
        const p = r.profile;
        const k = r.kpis;
        const est = $('[data-estimates-note]'); if (est) est.hidden = !r.has_estimates;
        const meta = [
            p.relation ? `<span class="pt-tag pt-tag--strong">${esc(v(p.relation))}</span>` : '',
            p.staff_no ? `<span><small>${esc(cfg.i18n.col.staff_no)}</small><b dir="ltr">${esc(p.staff_no)}</b></span>` : '',
            p.member_no ? `<span><small>${esc(cfg.i18n.col.member_no)}</small><b dir="ltr">${esc(p.member_no)}</b></span>` : '',
            p.plan ? `<span><small>${esc(cfg.i18n.col.plan)}</small><b>${esc(v(p.plan))}</b></span>` : '',
            p.class ? `<span><small>${esc(cfg.i18n.col.class)}</small><b>${esc(p.class)}</b></span>` : '',
        ].filter(Boolean).join('');
        $('[data-profile]').innerHTML = `<span class="pt-avatar pt-avatar--xl">${esc(initials(p.name))}</span>
            <div class="pt-profile__main"><p class="pt-eyebrow">${esc(A.person)}</p><h2>${esc(p.name || '—')}</h2><div class="pt-profile__meta">${meta}</div></div>`;
        const kp = zero
            ? [{ label: Z.count, value: nf.format(k.zero_lines) }, { label: A.kpi.paid_lines, value: nf.format(k.paid_lines) }, { label: A.kpi.total, value: money(k.total) }, { label: A.first_last, value: k.first_date ? date(k.first_date) : '—', sub: k.last_date ? `– ${date(k.last_date)}` : '' }]
            : [{ label: A.kpi.total, value: money2(k.total) }, { label: A.kpi.paid_lines, value: nf.format(k.paid_lines) }, { label: A.kpi.avg_line, value: money(k.avg_line) },
                { label: A.kpi.zero_lines, value: nf.format(k.zero_lines) }, { label: A.first_last, value: k.first_date ? date(k.first_date) : '—', sub: k.last_date ? `– ${date(k.last_date)}` : '' }];
        kpiCards($('[data-person-kpis]'), kp);

        const fp = $('[data-family-panel]');
        if (fp) {
            if (zero) fp.hidden = true;
            else if (r.family) {
                fp.hidden = false;
                $('[data-family-sub]').textContent = `${A.family_size}: ${nf.format(r.family.size)} · ${A.family_total}: ${money(r.family.total)}`;
                renderFamily($('[data-family]'), r.family, ref);
            } else if (cfg.family) {
                fp.hidden = false;
                $('[data-family-sub]').textContent = '';
                $('[data-family]').innerHTML = `<p class="pt-note">${esc(A.not_linked)}</p>`;
            } else fp.hidden = true;
        }
        ['sub_category', 'provider', 'diagnosis'].forEach((c) => {
            const el = $(`[data-prank="${c}"]`);
            if (!el) return;
            const card = el.closest('.pt-card');
            if (zero || !r.charts[c]) { card.hidden = true; return; }
            card.hidden = false;
            rankList(el, r.charts[c], { total: k.total, color: c === 'diagnosis' ? C.teal7 : C.navy, meta: (x) => `${nf.format(x.lines)} ${esc(cfg.i18n.exec.transactions)}` });
        });
    }

    async function loadClaims(page) {
        const tbl = $('[data-claims]');
        if (!tbl || !person) return;
        try {
            const r = await post(cfg.endpoints.claims, { ...body(), ref: person.ref, kind: zero ? 'zero' : 'paid', page, sort });
            claimsPage = r.page;
            const cols = r.columns;
            $('thead tr', tbl).innerHTML = cols.map((c) => `<th>${esc(cfg.i18n.col[c] || c)}</th>`).join('') + `<th class="num">${esc(cfg.i18n.col.amount)}</th>`;
            $('tbody', tbl).innerHTML = r.data.length ? r.data.map((row) => `<tr>${cols.map((c) => `<td data-label="${esc(cfg.i18n.col[c] || c)}" ${c === 'date' ? 'class="nowrap"' : 'dir="auto"'}>${esc(c === 'date' ? date(row[c]) : v(row[c] ?? ''))}</td>`).join('')}<td class="num" data-label="${esc(cfg.i18n.col.amount)}">${esc(money2(row.amount))}</td></tr>`).join('')
                : `<tr><td colspan="${cols.length + 1}" class="pt-empty-inline">${esc(cfg.i18n.empty)}</td></tr>`;
            $('[data-claims-sub]').textContent = zero ? t(Z.n, { n: nf.format(r.total) }) : t(A.claims_sub, { n: nf.format(r.total) });
            const pg = $('[data-pager]');
            pg.hidden = r.last_page <= 1;
            $('[data-page-label]').textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
            $('[data-page="prev"]').disabled = r.page <= 1;
            $('[data-page="next"]').disabled = r.page >= r.last_page;
        } catch { $('tbody', tbl).innerHTML = `<tr><td class="pt-empty-inline">${esc(cfg.i18n.error)}</td></tr>`; }
    }
    $$('[data-page]').forEach((b) => b.addEventListener('click', () => loadClaims(claimsPage + (b.dataset.page === 'next' ? 1 : -1))));
    $('[data-sort]')?.addEventListener('change', (e) => { sort = e.target.value; loadClaims(1); });

    // Close the months dropdown when clicking elsewhere.
    document.addEventListener('click', (e) => { const dd = $('[data-months-dd]'); if (dd && dd.open && !dd.contains(e.target)) dd.open = false; });

    loadOptions().catch(() => {}).finally(() => { chips(); loadAgg(); });
}
