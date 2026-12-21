// V5 Employees & Families: prominent search (name, membership or staff number), clean result cards, family view with
// principal + dependants as cards (individual and family totals, service and provider splits). Claim records are
// never preloaded: they load only when the user asks for one member's claims. Employment / membership status is never
// shown (the API never returns it).
import { cfg, $, $$, post, esc, money, money2, nf, pct, v, t, initials, date, debounce, showState, estNote } from './core';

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
        if (name !== 'detail') { lastView = name; wsRef = null; }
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
    const memberCard = (m, f, focusRef) => `<article class="pt-mcard ${m.ref === focusRef ? 'is-focus' : ''}" data-mref="${esc(m.ref)}">
            <div class="pt-mcard__head"><span class="pt-pcard__av ${m.role === 'principal' ? '' : 'pt-pcard__av--dep'}" aria-hidden="true">${esc(initials(m.name))}</span>
                <div><strong>${esc(m.name || '—')}</strong><small><span class="pt-chip ${m.role === 'principal' ? '' : 'pt-chip--dep'}">${esc(rel(m))}</span> ${ids(m)}</small></div></div>
            <div class="pt-mcard__total"><strong>${esc(money2(m.total))}</strong><span>${f.total ? pct((m.total / f.total) * 100) : ''} · ${nf.format(m.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</span></div>
            ${m.paid_lines ? '' : `<p class="pt-hint">${esc(E.no_claims)}</p>`}
            ${m.first_date ? `<p class="pt-hint">${esc(A.first_last)}: ${esc(date(m.first_date))} – ${esc(date(m.last_date))}</p>` : ''}
            ${m.sub_category && m.sub_category.length ? `<div><h4>${esc(E.service_split)}</h4>${mini(m.sub_category)}</div>` : ''}
            ${m.provider && m.provider.length ? `<div><h4>${esc(E.provider_split)}</h4>${mini(m.provider)}</div>` : ''}
            ${cfg.claimLines && m.paid_lines ? `<div class="pt-mcard__actions"><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-claims="${esc(m.ref)}" aria-controls="pt-claimsws" aria-expanded="false">${esc(E.details_btn)}</button></div>` : ''}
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
                <div class="pt-famhead__total"><strong>${esc(money2(f.total))}</strong><span>${esc(E.family_total)} · ${nf.format(f.paid_lines)} ${esc(cfg.i18n.exec.transactions)}</span>${estNote('family', f.estimated)}</div></header>
            <div class="pt-members">${f.members.map((m) => memberCard(m, f, focusRef)).join('')}</div>
            <section class="pt-claimsws" id="pt-claimsws" data-claimsws hidden tabindex="-1" aria-labelledby="pt-claimsws-title"></section>
            ${f.combined && f.combined.sub_category && f.combined.sub_category.length ? `<section class="pt-card" style="margin-top:1rem"><header class="pt-card__head"><div><h2>${esc(E.family_total)} · ${esc(E.service_split)}</h2></div></header>${mini(f.combined.sub_category)}</section>` : ''}`;
    };
    const renderPerson = (r, ref) => {
        const pr = r.profile || {};
        const k = r.kpis || {};
        const self = { ...pr, ref, total: k.total || 0, paid_lines: k.paid_lines || 0, first_date: k.first_date, last_date: k.last_date,
            sub_category: r.charts?.sub_category?.items || r.charts?.sub_category || null, provider: r.charts?.provider?.items || r.charts?.provider || null,
            role: String(pr.relation || '').toUpperCase() === 'PRINCIPAL' ? 'principal' : 'dependent' };
        if (r.family) {
            // The person API's own flag says whether this member's total includes an estimated addition.
            r.family.members.forEach((m) => { if (m.ref === ref) m.estimated = !!k.estimated; });
            remember(r.family.members);
            return renderFamily(r.family, ref);
        }
        self.estimated = !!k.estimated;
        remember([self]);
        return `<header class="pt-famhead"><div><h2>${esc(pr.name || '—')}</h2><p>${esc(E.not_linked)}</p></div>
                <div class="pt-famhead__total"><strong>${esc(money2(self.total))}</strong><span>${esc(E.individual)}</span>${estNote('person', k.estimated)}</div></header>
            <div class="pt-members">${memberCard(self, { total: self.total }, ref)}</div>
            <section class="pt-claimsws" id="pt-claimsws" data-claimsws hidden tabindex="-1" aria-labelledby="pt-claimsws-title"></section>`;
    };
    // ------------------------------------------------------------------ consumption details workspace (full width, below the cards)
    // Member cards stay summaries. The selected member's transactions open in one full-width section with a readable
    // table (desktop) or stacked cards (mobile); long text is in an expandable row instead of cramped columns.
    // Totals and counts come from the same API values as the cards; nothing is recalculated here.
    const known = new Map();
    const remember = (members) => { known.clear(); members.forEach((m) => known.set(m.ref, m)); };
    const MAIN = ['date', 'service', 'provider'];
    const label = (c) => cfg.i18n.col[c] || c;
    const cell = (c, val) => (c === 'date' ? date(val) : v(val ?? ''));
    let wsSort = 'date_desc';
    let wsRef = null;
    let wsSeq = 0;

    const bindClaims = () => {
        $$('[data-claims]', body).forEach((b) => b.addEventListener('click', () => openClaims(b.dataset.claims)));
    };
    const ws = () => $('[data-claimsws]', body);
    const markCards = (ref) => {
        $$('[data-mref]', body).forEach((c) => c.classList.toggle('is-selected', c.dataset.mref === ref));
        $$('[data-claims]', body).forEach((b) => {
            const on = b.dataset.claims === ref;
            b.setAttribute('aria-expanded', on ? 'true' : 'false');
            b.textContent = on ? E.details_open : E.details_btn;
        });
    };
    function closeClaims() {
        const box = ws();
        const ref = wsRef;
        wsRef = null;
        if (box) { box.hidden = true; box.innerHTML = ''; }
        markCards(null);
        const btn = ref ? $(`[data-claims="${CSS.escape(ref)}"]`, body) : null;
        const card = ref ? $(`[data-mref="${CSS.escape(ref)}"]`, body) : null;
        (card || body).scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (btn) btn.focus({ preventScroll: true });
    }
    function openClaims(ref) {
        const box = ws();
        if (!box) return;
        wsRef = ref; wsSort = 'date_desc';
        markCards(ref);
        const m = known.get(ref) || {};
        box.hidden = false;
        box.innerHTML = `<header class="pt-claimsws__head">
                <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm pt-claimsws__back" data-ws-back><span aria-hidden="true">${document.documentElement.dir === 'rtl' ? '→' : '←'}</span> ${esc(E.back_family)}</button>
                <div class="pt-claimsws__who">
                    <span class="pt-pcard__av ${m.role === 'principal' ? '' : 'pt-pcard__av--dep'}" aria-hidden="true">${esc(initials(m.name))}</span>
                    <div><p class="pt-claimsws__eyebrow">${esc(E.details_title)}</p>
                        <h3 id="pt-claimsws-title">${esc(m.name || '—')}</h3>
                        <p class="pt-claimsws__ids">${rel(m) ? `<span class="pt-chip ${m.role === 'principal' ? '' : 'pt-chip--dep'}">${esc(rel(m))}</span>` : ''}
                            ${m.member_no ? `<span><small>${esc(E.membership_no)}</small> <b dir="ltr">${esc(m.member_no)}</b></span>` : ''}
                            ${m.staff_no ? `<span><small>${esc(E.staff_no)}</small> <b dir="ltr">${esc(m.staff_no)}</b></span>` : ''}</p></div>
                </div>
                <dl class="pt-claimsws__kpis">
                    <div><dt>${esc(E.total)}</dt><dd>${esc(money2(m.total || 0))}</dd>${estNote('person', m.estimated)}</div>
                    <div><dt>${esc(E.transactions)}</dt><dd>${nf.format(m.paid_lines || 0)}</dd></div>
                </dl>
            </header>
            <div class="pt-claimsws__bar">
                <h4>${esc(E.tx_title)}</h4>
                <label class="pt-claimsws__sort"><span>${esc(E.sort_label)}</span>
                    <select data-ws-sort>${Object.entries(cfg.i18n.sort).map(([k, l]) => `<option value="${esc(k)}">${esc(l)}</option>`).join('')}</select></label>
            </div>
            <div data-ws-list aria-live="polite"></div>`;
        $('[data-ws-back]', box).addEventListener('click', closeClaims);
        $('[data-ws-sort]', box).addEventListener('change', (e) => { wsSort = e.target.value; loadClaims(ref, 1); });
        box.scrollIntoView({ block: 'start', behavior: 'smooth' });
        box.focus({ preventScroll: true });
        loadClaims(ref, 1);
    }
    async function loadClaims(ref, page) {
        const box = ws();
        const out = box && $('[data-ws-list]', box);
        if (!out || ref !== wsRef) return;
        const seq = ++wsSeq;
        out.innerHTML = `<div class="pt-skel pt-skel--row"></div><div class="pt-skel pt-skel--row"></div><div class="pt-skel pt-skel--row"></div>`;
        try {
            const r = await post(cfg.endpoints.claims, { ref, page, sort: wsSort });
            if (seq !== wsSeq || ref !== wsRef) return;
            const main = MAIN.filter((c) => r.columns.includes(c));
            const extra = r.columns.filter((c) => !MAIN.includes(c) && c !== 'amount');
            const from = r.total ? (r.page - 1) * r.per_page + 1 : 0;
            const to = Math.min(r.page * r.per_page, r.total);
            const rows = r.data.map((row, i) => {
                const id = `pt-tx-${seq}-${i}`;
                const details = [...main, ...extra].filter((c) => row[c] !== null && row[c] !== undefined && row[c] !== '');
                return `<tbody class="pt-tx">
                    <tr class="pt-tx__row">
                        ${main.map((c) => `<td class="pt-tx__${c}" data-label="${esc(label(c))}">${c === 'date' ? `<span class="pt-nowrap">${esc(cell(c, row[c]))}</span>` : esc(cell(c, row[c]) || '—')}</td>`).join('')}
                        <td class="pt-tx__amount num" data-label="${esc(label('amount'))}"><span dir="ltr">${esc(money2(row.amount))}</span></td>
                        <td class="pt-tx__toggle"><button type="button" class="pt-tx__btn" aria-expanded="false" aria-controls="${id}" aria-label="${esc(t(E.more_for, { date: date(row.date) }))}" data-tx>
                            <span data-tx-label>${esc(E.more)}</span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M7.4 8.6 12 13.2l4.6-4.6L18 10l-6 6-6-6z"/></svg></button></td>
                    </tr>
                    <tr class="pt-tx__more" id="${id}" hidden><td colspan="${main.length + 2}">
                        <dl class="pt-tx__dl">${details.map((c) => `<div><dt>${esc(label(c))}</dt><dd>${c === 'date' ? `<span class="pt-nowrap">${esc(cell(c, row[c]))}</span>` : esc(cell(c, row[c]))}</dd></div>`).join('')}
                            <div><dt>${esc(label('amount'))}</dt><dd><bdi>${esc(money2(row.amount))}</bdi></dd></div></dl>
                    </td></tr>
                </tbody>`;
            }).join('');
            out.innerHTML = r.data.length ? `<p class="pt-claimsws__count">${esc(t(E.showing, { from: nf.format(from), to: nf.format(to), total: nf.format(r.total) }))}</p>
                <table class="pt-txtable">
                    <caption class="pt-sr">${esc(E.tx_title)}</caption>
                    <colgroup>${main.map((c) => `<col class="pt-txcol--${c}">`).join('')}<col class="pt-txcol--amount"><col class="pt-txcol--toggle"></colgroup>
                    <thead><tr>${main.map((c) => `<th scope="col" class="pt-tx__${c}">${esc(label(c))}</th>`).join('')}<th scope="col" class="num">${esc(label('amount'))}</th><th scope="col"><span class="pt-sr">${esc(E.more)}</span></th></tr></thead>
                    ${rows}
                </table>
                ${r.last_page > 1 ? `<nav class="pt-pager" aria-label="${esc(E.tx_title)}">${r.page > 1 ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-cp="${r.page - 1}">${esc(cfg.i18n.prev)}</button>` : ''}<span>${esc(t(cfg.i18n.page_of, { p: r.page, n: r.last_page }))}</span>${r.page < r.last_page ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-cp="${r.page + 1}">${esc(cfg.i18n.next)}</button>` : ''}</nav>` : ''}`
                : `<div class="pt-empty pt-empty--sm"><p>${esc(E.no_claims)}</p></div>`;
            $$('[data-tx]', out).forEach((b) => b.addEventListener('click', () => {
                const more = document.getElementById(b.getAttribute('aria-controls'));
                const open = b.getAttribute('aria-expanded') !== 'true';
                b.setAttribute('aria-expanded', open ? 'true' : 'false');
                more.hidden = !open;
                b.closest('.pt-tx').classList.toggle('is-open', open);
                $('[data-tx-label]', b).textContent = open ? E.less : E.more;
            }));
            $$('[data-cp]', out).forEach((b) => b.addEventListener('click', () => { loadClaims(ref, Number(b.dataset.cp)); ws().scrollIntoView({ block: 'start', behavior: 'smooth' }); }));
        } catch { if (seq === wsSeq) err(out, () => loadClaims(ref, page)); }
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
            const f = await post(cfg.endpoints.family, { key });
            remember(f.members);
            body.innerHTML = renderFamily(f, null);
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
