// V5 Employees & Families: prominent search (name, membership or staff number), clean result cards, family view with
// principal + dependants as cards (individual and family totals, service and provider splits). Claim records are
// never preloaded: they load only when the user asks for one member's claims. Employment / membership status is never
// shown (the API never returns it).
import { cfg, $, $$, post, esc, money, money2, nf, pct, v, t, initials, date, debounce, showState, estNote, estMark } from './core';

export default function employees() {
    const E = cfg.i18n.emp;
    const A = cfg.i18n.an;
    const results = $('[data-emp-results]');
    const list = $('[data-emp-list]');
    const detail = $('[data-emp-detail]');
    const body = $('[data-emp-body]');
    const start = $('[data-emp-start]');
    const input = $('[data-emp-q]');
    const clear = $('[data-emp-clear]');
    let ctl = null;
    let lastView = 'start';

    const view = (name) => {
        results.hidden = name !== 'results';
        detail.hidden = name !== 'detail';
        start.hidden = name !== 'start';
        if (name !== 'detail') lastView = name;
    };
    const err = (el, retry) => { el.innerHTML = `<div class="pt-empty pt-empty--sm"><p>${esc(cfg.i18n.error)}</p><button type="button" class="pt-btn pt-btn--soft pt-btn--sm">${esc(cfg.i18n.retry)}</button></div>`; $('button', el).addEventListener('click', retry); };
    const loading = (el) => { el.innerHTML = '<div class="pt-skel pt-skel--card"></div><div class="pt-skel pt-skel--card"></div>'; };
    const rel = (p) => (p.relation ? v(p.relation) : (p.role === 'principal' ? A.principal : (p.role ? A.dependent : '')));
    const isDep = (p) => (p.role ? p.role !== 'principal' : (String(p.relation || '').toUpperCase() !== 'PRINCIPAL' && !!p.relation));
    const ids = (p) => [p.member_no ? `<span dir="ltr">${esc(p.member_no)}</span>` : '', p.staff_no ? `<span dir="ltr">${esc(p.staff_no)}</span>` : ''].filter(Boolean).join(' · ');

    // ------------------------------------------------------------------ search
    let autoOpen = false; // set when arriving from Active Members → "View consumption"
    const run = debounce(async () => {
        const q = input.value.trim();
        clear.hidden = !q;
        if (q.length < 2) { view('start'); return; }
        ctl?.abort(); ctl = new AbortController();
        view('results'); loading(list);
        try {
            const r = await post(cfg.endpoints.people, { q }, ctl.signal);
            list.innerHTML = r.items.length ? r.items.map((p, i) => `<button type="button" class="pt-pcard" data-ref="${i}">
                    <span class="pt-pcard__av ${isDep(p) ? 'pt-pcard__av--dep' : ''}" aria-hidden="true">${esc(initials(p.name))}</span>
                    <span class="pt-pcard__main"><strong>${esc(p.name || '—')}</strong>
                        <small>${rel(p) ? `<span class="pt-chip ${isDep(p) ? 'pt-chip--dep' : ''}">${esc(rel(p))}</span> ` : ''}${ids(p)}</small>
                        <span class="pt-pcard__amt">${esc(money(p.total))}</span><small>${nf.format(p.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</small></span>
                </button>`).join('') : `<div class="pt-empty pt-empty--sm"><p>${esc(cfg.i18n.search_none)}</p></div>`;
            $$('[data-ref]', list).forEach((b) => b.addEventListener('click', () => openPerson(r.items[Number(b.dataset.ref)].ref)));
            if (autoOpen && r.items.length === 1) openPerson(r.items[0].ref);
            autoOpen = false;
        } catch (e) { if (e.name !== 'AbortError') err(list, run); }
    }, 280);
    input.addEventListener('input', run);
    let pre = null;
    try { pre = sessionStorage.getItem('pt-emp-q'); sessionStorage.removeItem('pt-emp-q'); } catch { pre = null; }
    if (pre) { input.value = pre; autoOpen = true; run(); }
    clear.addEventListener('click', () => { input.value = ''; clear.hidden = true; view('start'); input.focus(); });
    $('[data-emp-back]').addEventListener('click', () => { view(lastView); (lastView === 'results' ? list : start).scrollIntoView({ block: 'start', behavior: 'smooth' }); });

    // ------------------------------------------------------------------ renderers
    const mini = (rows) => {
        if (!rows || !rows.length) return '';
        const max = Math.max(...rows.map((x) => x.total), 1);
        return `<div class="pt-minirank">${rows.slice(0, 5).map((x) => `<div class="pt-minirank__row"><span title="${esc(v(x.label))}">${esc(v(x.label))}</span><b>${esc(money(x.total))}</b><i style="--w:${((x.total / max) * 100).toFixed(1)}%"></i></div>`).join('')}</div>`;
    };
    const memberCard = (m, f, focusRef) => `<article class="pt-mcard ${m.ref === focusRef ? 'is-focus' : ''}">
            <div class="pt-mcard__head"><span class="pt-pcard__av ${m.role === 'principal' ? '' : 'pt-pcard__av--dep'}" aria-hidden="true">${esc(initials(m.name))}</span>
                <div><strong>${esc(m.name || '—')}</strong><small><span class="pt-chip ${m.role === 'principal' ? '' : 'pt-chip--dep'}">${esc(rel(m))}</span> ${ids(m)}</small></div></div>
            <div class="pt-mcard__total"><strong>${esc(money2(m.total))}</strong><span>${f.total ? pct((m.total / f.total) * 100) : ''} · ${nf.format(m.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</span></div>
            ${m.paid_lines ? '' : `<p class="pt-hint">${esc(E.no_claims)}</p>`}
            ${m.first_date ? `<p class="pt-hint">${esc(A.first_last)}: ${esc(date(m.first_date))} – ${esc(date(m.last_date))}</p>` : ''}
            ${m.sub_category && m.sub_category.length ? `<div><h4>${esc(E.service_split)}</h4>${mini(m.sub_category)}</div>` : ''}
            ${m.provider && m.provider.length ? `<div><h4>${esc(E.provider_split)}</h4>${mini(m.provider)}</div>` : ''}
            ${cfg.claimLines && m.paid_lines ? `<div class="pt-mcard__actions"><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-claims="${esc(m.ref)}">${esc(A.claims)}</button></div><div class="pt-claimsbox" data-claimsbox="${esc(m.ref)}"></div>` : ''}
        </article>`;
    const familyTitle = (f) => {
        const p = f.members.find((m) => m.role === 'principal');
        if (p && p.name) return t(E.family_of, { name: p.name });
        if (f.principal_name) return t(E.family_of, { name: f.principal_name });
        return t(E.family_ref, { ref: f.reference });
    };
    const renderFamily = (f, focusRef) => {
        const p = f.members.find((m) => m.role === 'principal');
        const sub = p ? '' : (f.principal_name ? E.principal_resolved : E.principal_unnamed);
        return `<header class="pt-famhead"><div><h2>${esc(familyTitle(f))}</h2>
                <p>${esc(E.members)}: ${nf.format(f.size)}${sub ? ` · ${esc(sub)}` : ''} · ${esc(t(E.family_ref, { ref: f.reference }))}</p></div>
                <div class="pt-famhead__total"><strong>${esc(money2(f.total))}${estMark(f.estimated)}</strong><span>${esc(E.family_total)} · ${nf.format(f.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</span></div></header>
            ${estNote('family', f.estimated)}
            <div class="pt-members">${f.members.map((m) => memberCard(m, f, focusRef)).join('')}</div>
            ${f.combined && f.combined.sub_category && f.combined.sub_category.length ? `<section class="pt-card" style="margin-top:1rem"><header class="pt-card__head"><div><h2>${esc(E.family_total)} · ${esc(E.service_split)}</h2></div></header>${mini(f.combined.sub_category)}</section>` : ''}`;
    };
    const renderPerson = (r, ref) => {
        const pr = r.profile || {};
        const k = r.kpis || {};
        const self = { ...pr, ref, total: k.total || 0, paid_lines: k.paid_lines || 0, first_date: k.first_date, last_date: k.last_date,
            sub_category: r.charts?.sub_category?.items || r.charts?.sub_category || null, provider: r.charts?.provider?.items || r.charts?.provider || null,
            role: String(pr.relation || '').toUpperCase() === 'PRINCIPAL' ? 'principal' : 'dependent' };
        if (r.family) return renderFamily(r.family, ref);
        return `<header class="pt-famhead"><div><h2>${esc(pr.name || '—')}</h2><p>${esc(E.not_linked)}</p></div>
                <div class="pt-famhead__total"><strong>${esc(money2(self.total))}${estMark(k.estimated)}</strong><span>${esc(E.individual)}</span></div></header>
            ${estNote('person', k.estimated)}
            <div class="pt-members">${memberCard(self, { total: self.total }, ref)}</div>`;
    };
    const bindClaims = () => {
        $$('[data-claims]', body).forEach((b) => b.addEventListener('click', () => loadClaims(b.dataset.claims, 1)));
    };
    async function loadClaims(ref, page) {
        const box = $(`[data-claimsbox="${CSS.escape(ref)}"]`, body);
        if (!box) return;
        box.innerHTML = `<p class="pt-hint">${esc(cfg.i18n.loading)}</p>`;
        try {
            const r = await post(cfg.endpoints.claims, { ref, page, sort: 'date_desc' });
            const cols = r.columns.filter((c) => c !== 'amount');
            box.innerHTML = r.data.length ? `<div class="pt-tablewrap"><table class="pt-table pt-table--cards"><thead><tr>${cols.map((c) => `<th>${esc(cfg.i18n.col[c === 'service' ? 'service' : c] || c)}</th>`).join('')}<th>${esc(cfg.i18n.col.amount)}</th></tr></thead>
                <tbody>${r.data.map((row) => `<tr>${cols.map((c) => `<td data-label="${esc(cfg.i18n.col[c] || c)}">${esc(c === 'date' ? date(row[c]) : v(row[c] ?? ''))}</td>`).join('')}<td data-label="${esc(cfg.i18n.col.amount)}"><strong>${esc(money2(row.amount))}</strong></td></tr>`).join('')}</tbody></table></div>
                ${r.last_page > 1 ? `<nav class="pt-pager">${r.page > 1 ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-cp="${r.page - 1}">${esc(cfg.i18n.prev)}</button>` : ''}<span>${esc(t(cfg.i18n.page_of, { p: r.page, n: r.last_page }))}</span>${r.page < r.last_page ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-cp="${r.page + 1}">${esc(cfg.i18n.next)}</button>` : ''}</nav>` : ''}`
                : `<p class="pt-hint">${esc(E.no_claims)}</p>`;
            $$('[data-cp]', box).forEach((b) => b.addEventListener('click', () => loadClaims(ref, Number(b.dataset.cp))));
        } catch { err(box, () => loadClaims(ref, page)); }
    }

    async function openPerson(ref) {
        view('detail'); loading(body);
        detail.scrollIntoView({ block: 'start', behavior: 'smooth' });
        try {
            const r = await post(cfg.endpoints.person, { ref });
            body.innerHTML = renderPerson(r, ref);
            bindClaims();
        } catch { err(body, () => openPerson(ref)); }
    }
    async function openFamily(key) {
        view('detail'); loading(body);
        detail.scrollIntoView({ block: 'start', behavior: 'smooth' });
        try {
            body.innerHTML = renderFamily(await post(cfg.endpoints.family, { key }), null);
            bindClaims();
        } catch { err(body, () => openFamily(key)); }
    }

    // ------------------------------------------------------------------ top families (start view)
    const fams = $('[data-emp-families]');
    const pager = $('[data-emp-fampager]');
    async function loadFamilies(page) {
        if (!fams) return;
        loading(fams);
        try {
            const r = await post(cfg.endpoints.families, { page });
            fams.innerHTML = r.data.length ? r.data.map((f, i) => `<button type="button" class="pt-pcard" data-fam="${i}">
                    <span class="pt-pcard__av pt-pcard__av--fam" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg></span>
                    <span class="pt-pcard__main"><strong>${esc(f.principal || t(E.family_ref, { ref: f.reference }))}</strong>
                        <small>${f.staff_no ? `<span dir="ltr">${esc(f.staff_no)}</span> · ` : ''}${esc(E.members)}: ${nf.format(f.members)}${!f.principal_known && f.principal ? ` · ${esc(E.principal_resolved)}` : ''}</small>
                        <span class="pt-pcard__amt">${esc(money(f.total))}</span><small>${nf.format(f.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</small></span>
                </button>`).join('') : `<div class="pt-empty pt-empty--sm"><p>${esc(cfg.i18n.empty)}</p></div>`;
            $$('[data-fam]', fams).forEach((b) => b.addEventListener('click', () => openFamily(r.data[Number(b.dataset.fam)].key)));
            pager.hidden = r.last_page <= 1;
            pager.innerHTML = `${r.page > 1 ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-fp="${r.page - 1}">${esc(cfg.i18n.prev)}</button>` : ''}<span>${esc(t(cfg.i18n.page_of, { p: r.page, n: r.last_page }))}</span>${r.page < r.last_page ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-fp="${r.page + 1}">${esc(cfg.i18n.next)}</button>` : ''}`;
            $$('[data-fp]', pager).forEach((b) => b.addEventListener('click', () => loadFamilies(Number(b.dataset.fp))));
        } catch { err(fams, () => loadFamilies(page)); }
    }
    if (cfg.family) loadFamilies(1); else if (fams) fams.innerHTML = '';
    showState(null);
    view('start');
}
