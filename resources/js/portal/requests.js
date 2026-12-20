// V5 service requests: step-by-step form (only the relevant fields are shown), Active Members picker, file rows with
// client-side pre-checks (the server re-validates everything), and the reply box. Without JavaScript the whole form
// is shown on one page and still works.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

function i18n() {
    try { return JSON.parse($('#req-i18n')?.textContent || '{}'); } catch { return {}; }
}

function fileRows(box, L) {
    if (!box) return;
    const max = Number(box.dataset.max || 10);
    const maxMb = Number(box.dataset.maxMb || 10);
    const types = (L.types || ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx']);
    const scope = box.parentElement;
    const err = $('[data-file-error]', scope.closest('form') || scope);
    const add = $('[data-file-add]', scope.closest('form') || scope);
    const template = $('[data-filerow]', box).cloneNode(true);
    const refresh = () => {
        const rows = $$('[data-filerow]', box);
        rows.forEach((r) => { $('[data-file-remove]', r).hidden = rows.length < 2; });
        if (add) add.hidden = rows.length >= max;
    };
    const check = (input) => {
        const row = input.closest('[data-filerow]');
        const f = input.files?.[0];
        let msg = '';
        if (f) {
            const ext = (f.name.split('.').pop() || '').toLowerCase();
            if (!types.includes(ext)) msg = L.type;
            else if (f.size > maxMb * 1024 * 1024) msg = L.too_big;
        }
        row.classList.toggle('is-bad', !!msg);
        if (msg) { input.value = ''; }
        if (err) { err.hidden = !msg; err.textContent = msg ? `${msg} (${f?.name || ''})` : ''; }
    };
    box.addEventListener('change', (e) => { if (e.target.matches('input[type=file]')) check(e.target); });
    box.addEventListener('click', (e) => {
        const b = e.target.closest('[data-file-remove]');
        if (b) { b.closest('[data-filerow]').remove(); refresh(); }
    });
    add?.addEventListener('click', () => {
        if ($$('[data-filerow]', box).length >= max) return;
        const row = template.cloneNode(true);
        $('input[type=file]', row).value = '';
        row.classList.remove('is-bad');
        box.appendChild(row);
        refresh();
        $('select', row)?.focus();
    });
    refresh();
}

function pickers(form) {
    const url = form.dataset.search;
    $$('[data-picker]', form).forEach((p) => {
        const value = $('[data-picker-value]', p);
        const labelIn = $('[data-picker-labelinput]', p);
        const chosen = $('[data-picker-chosen]', p);
        const search = $('[data-picker-search]', p);
        const input = $('[data-picker-input]', p);
        const list = $('[data-picker-list]', p);
        const manual = $('[data-picker-manual]', p);
        let ctl = null; let tm = null; let items = []; let idx = -1;
        const syncManual = () => { if (manual) manual.hidden = !!value.value; };
        const choose = (it) => {
            value.value = it.token;
            const lbl = [it.name, it.member_no, it.relation].filter(Boolean).join(' · ');
            if (labelIn) labelIn.value = lbl;
            $('[data-picker-label]', p).textContent = lbl;
            chosen.hidden = false; search.hidden = true; list.hidden = true;
            if (manual) $$('input', manual).forEach((i) => { i.value = ''; });
            syncManual();
            value.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const render = () => {
            const L = i18n();
            list.innerHTML = items.length ? items.map((it, i) => `<li role="option" data-i="${i}" aria-selected="${i === idx}"><span>${esc(it.name)}</span><small>${esc([it.member_no, it.staff_no, it.relation].filter(Boolean).join(' · '))}</small></li>`).join('')
                : `<li class="is-empty">${esc(L.no_match)}</li>`;
            list.hidden = false;
        };
        input.addEventListener('input', () => {
            clearTimeout(tm);
            const q = input.value.trim();
            if (q.length < 2) { list.hidden = true; return; }
            tm = setTimeout(async () => {
                ctl?.abort(); ctl = new AbortController();
                try {
                    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', signal: ctl.signal,
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ q }) });
                    if (!res.ok) throw new Error(String(res.status));
                    items = (await res.json()).items || []; idx = -1; render();
                } catch (e) { if (e.name !== 'AbortError') { items = []; render(); } }
            }, 250);
        });
        input.addEventListener('keydown', (e) => {
            if (list.hidden || !items.length) return;
            if (e.key === 'ArrowDown') { idx = Math.min(items.length - 1, idx + 1); render(); e.preventDefault(); }
            if (e.key === 'ArrowUp') { idx = Math.max(0, idx - 1); render(); e.preventDefault(); }
            if (e.key === 'Enter' && idx >= 0) { choose(items[idx]); e.preventDefault(); }
            if (e.key === 'Escape') list.hidden = true;
        });
        list.addEventListener('mousedown', (e) => { const li = e.target.closest('li[data-i]'); if (li) { e.preventDefault(); choose(items[Number(li.dataset.i)]); } });
        input.addEventListener('blur', () => setTimeout(() => { list.hidden = true; }, 150));
        $('[data-picker-clear]', p)?.addEventListener('click', () => {
            value.value = ''; if (labelIn) labelIn.value = '';
            chosen.hidden = true; search.hidden = false; syncManual(); input.focus();
        });
        syncManual();
    });
}

function visibility(form) {
    const values = () => Object.fromEntries(new FormData(form).entries());
    const apply = () => {
        const v = values();
        $$('[data-show-if]', form).forEach((f) => {
            let cond = {};
            try { cond = JSON.parse(f.dataset.showIf); } catch { cond = {}; }
            const key = Object.keys(cond);
            const show = key.every((k) => cond[k].includes(String(v[`data[${k}]`] ?? '')));
            f.hidden = !show;
            $$('input, select, textarea', f).forEach((i) => { i.disabled = !show; });
        });
    };
    form.addEventListener('change', apply);
    apply();
}

function wizard(form) {
    const L = i18n();
    const steps = $$('[data-step]', form);
    const tabs = $$('[data-step-tab]', form);
    const prev = $('[data-prev]', form);
    const next = $('[data-next]', form);
    const submit = $('[data-submit]', form);
    let cur = 0;
    form.classList.add('js-wizard');
    // Jump to the first step with a server-side error.
    const firstErr = steps.findIndex((s) => s.querySelector('.has-error'));
    if (firstErr > 0) cur = firstErr;
    const show = (i) => {
        cur = Math.max(0, Math.min(steps.length - 1, i));
        steps.forEach((s, k) => s.classList.toggle('is-current', k === cur));
        tabs.forEach((t, k) => { t.classList.toggle('is-current', k === cur); t.classList.toggle('is-done', k < cur); if (k === cur) t.setAttribute('aria-current', 'step'); else t.removeAttribute('aria-current'); });
        prev.hidden = cur === 0;
        next.hidden = cur === steps.length - 1;
        submit.hidden = cur !== steps.length - 1;
        if (cur === steps.length - 1) review();
        tabs[cur]?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };
    const validate = (step) => {
        let ok = true;
        $$('.pt-field', step).forEach((f) => {
            if (f.hidden) return;
            const req = $('[data-required]', f);
            let empty = false;
            if (req && !req.disabled) empty = !String(req.value || '').trim();
            // Member fields that also accept a manually typed name.
            const manual = $('[data-picker-manual]', f);
            if (manual && f.querySelector('[data-picker-value]') && !f.querySelector('[data-picker-value]').value) {
                const nameInput = $('input[name$="_name]"]', manual);
                const label = f.querySelector('label .pt-req');
                if (label) empty = !String(nameInput?.value || '').trim();
            }
            const errEl = $('[data-error]', f);
            if (errEl) errEl.hidden = !empty;
            f.classList.toggle('has-error', empty);
            if (empty) ok = false;
        });
        if (!ok) step.querySelector('.has-error input, .has-error select, .has-error textarea')?.focus();
        return ok;
    };
    const review = () => {
        const box = $('[data-review]', form);
        if (!box) return;
        const html = steps.slice(0, -2).map((s) => {
            const rows = $$('.pt-field', s).filter((f) => !f.hidden && f.dataset.field).map((f) => {
                const lab = $('label', f)?.childNodes[0]?.textContent?.trim() || '';
                let val = '';
                const sel = $('select', f); const ta = $('textarea', f); const pv = $('[data-picker-value]', f);
                if (pv) val = pv.value ? $('[data-picker-label]', f)?.textContent : ($('input[name$="_name]"]', f)?.value || '');
                else if (sel) val = sel.value ? sel.options[sel.selectedIndex].text : '';
                else if (ta) val = ta.value;
                else val = $('input', f)?.value || '';
                return val ? `<div><dt>${esc(lab)}</dt><dd>${esc(val)}</dd></div>` : '';
            }).join('');
            return rows ? `<section><h3>${esc($('legend', s).textContent)}</h3><dl class="pt-dl">${rows}</dl></section>` : '';
        }).join('');
        const files = $$('input[type=file]', form).map((i) => i.files?.[0]?.name).filter(Boolean);
        const existing = Number($('[data-files]', form)?.dataset.hasFiles || 0);
        const docs = files.length ? `<section><h3>${esc(L.steps?.[steps.length - 2] || '')}</h3><ul class="pt-filelist">${files.map((n) => `<li>📎 ${esc(n)}</li>`).join('')}</ul></section>` : '';
        const warn = L.require_documents && !files.length && !existing ? `<p class="pt-note pt-note--warn">${esc(L.docs_required)}</p>` : '';
        box.innerHTML = html + docs + warn;
    };
    next.addEventListener('click', () => { if (validate(steps[cur])) { show(cur + 1); window.scrollTo({ top: form.offsetTop - 80, behavior: 'smooth' }); } });
    prev.addEventListener('click', () => { show(cur - 1); window.scrollTo({ top: form.offsetTop - 80, behavior: 'smooth' }); });
    tabs.forEach((t, k) => t.addEventListener('click', () => { if (k < cur) show(k); }));
    form.addEventListener('submit', (e) => {
        if (e.submitter?.value !== 'submit') return;
        for (let k = 0; k < steps.length - 2; k++) {
            if (!validate(steps[k])) { e.preventDefault(); show(k); return; }
        }
        submit.disabled = true;
        setTimeout(() => { submit.disabled = false; }, 8000);
    });
    show(cur);
}

export default function requests() {
    const L = i18n();
    const form = $('[data-wizard]');
    if (form) {
        pickers(form);
        visibility(form);
        fileRows($('[data-files]', form), L);
        wizard(form);
    }
    const reply = $('[data-reply]');
    if (reply) fileRows($('[data-files]', reply), L);
}
