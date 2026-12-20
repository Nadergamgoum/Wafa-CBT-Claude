// Active members: the approved active-members list (search, filters, family grouping, authorised Excel export).
import { cfg, $, $$, nf, t, v, esc, post, showState, errorState } from './core';

export default function members() {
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
        : ['member_no', 'staff_no', 'start_date', 'expiry_date', 'first_eligibility_date'].includes(c) ? `<td dir="ltr" class="nowrap">${esc(m[c] ?? '')}</td>`
            : `<td>${esc(v(m[c] ?? ''))}</td>`);

    async function load() {
        const tb = $('[data-mtable] tbody');
        const head = $('[data-mtable] thead tr');
        tb.innerHTML = `<tr><td colspan="10" class="pt-empty-inline">${esc(cfg.i18n.loading)}</td></tr>`;
        showState(null);
        try {
            const r = await post(cfg.endpoints.members, { ...f, page, view });
            if (!optionsDone) {
                Object.entries(r.options).forEach(([k, vals]) => { const sel = $(`[data-m="${k}"]`); vals.forEach((x) => sel?.add(new Option(v(x), x))); });
                $$('select[data-m]').forEach((sel) => { sel.closest('label').hidden = !r.filterable.includes(sel.dataset.m) || (r.options[sel.dataset.m] || []).length < 2; });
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
            head.innerHTML = (fam ? `<th class="pt-col-toggle"><span class="pt-sr">+</span></th>` : '') + cols.map((c) => `<th ${c === 'age' ? 'class="num"' : ''}>${esc(cfg.i18n.member_cols[c] || c)}</th>`).join('')
                + (fam ? `<th class="num">${esc(cfg.i18n.family_size)}</th>` : '');
            const span = cols.length + (fam ? 2 : 0);
            if (!r.data.length) {
                tb.innerHTML = `<tr><td colspan="${span}" class="pt-empty-inline">${esc(cfg.i18n.no_members)}</td></tr>`;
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
                const vc = cfg.employeesUrl;
                if (vc) head.insertAdjacentHTML('beforeend', `<th><span class="pt-sr">${esc(cfg.i18n.view_consumption)}</span></th>`);
                tb.innerHTML = r.data.map((m) => {
                    const id = m.member_no || m.staff_no || '';
                    return `<tr>${cols.map((c) => cell(c, m)).join('')}${vc ? `<td class="nowrap">${id ? `<button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-vc="${esc(id)}">${esc(cfg.i18n.view_consumption)}</button>` : ''}</td>` : ''}</tr>`;
                }).join('');
                $$('[data-vc]', tb).forEach((b) => b.addEventListener('click', () => {
                    try { sessionStorage.setItem('pt-emp-q', b.dataset.vc); } catch { /* storage blocked: open the page without a pre-filled search */ }
                    window.location.href = vc;
                }));
            }
            const note = $('[data-munlinked]');
            if (note) { note.hidden = !(fam && r.unlinked); note.textContent = fam && r.unlinked ? t(cfg.i18n.unlinked, { n: nf.format(r.unlinked) }) : ''; }
            page = r.page;
            $('[data-page-label]').textContent = t(cfg.i18n.page_of, { p: nf.format(r.page), n: nf.format(r.last_page) });
            $('[data-page="prev"]').disabled = r.page <= 1;
            $('[data-page="next"]').disabled = r.page >= r.last_page;
            $('[data-pager]').hidden = r.last_page <= 1;
        } catch (e) {
            showState('error', `<span>${esc(cfg.i18n.error)}</span><button type="button" class="pt-btn pt-btn--soft" data-retry>${esc(cfg.i18n.retry)}</button>`);
            $('[data-retry]')?.addEventListener('click', load);
        }
    }
    load();
}
