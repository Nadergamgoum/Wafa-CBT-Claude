// V5 shell: off-canvas navigation drawer (≤1023px), remembered collapsed sidebar groups, confirm dialogs.
export default function shell() {
    const app = document.querySelector('[data-app]');
    if (!app) return;
    const openBtn = document.querySelector('[data-drawer-open]');
    const scrim = document.querySelector('.pt-scrim');
    const side = document.querySelector('[data-side]');
    const mq = window.matchMedia('(max-width: 1023px)');
    let last = null;
    const set = (open) => {
        app.classList.toggle('is-drawer', open);
        document.body.classList.toggle('pt-drawer-open', open);
        if (scrim) scrim.hidden = !open;
        openBtn?.setAttribute('aria-expanded', String(open));
        if (mq.matches) side?.setAttribute('aria-hidden', String(!open));
        if (open) { last = document.activeElement; side?.querySelector('a, button')?.focus(); } else if (last) { last.focus(); last = null; }
    };
    openBtn?.addEventListener('click', () => set(true));
    document.querySelectorAll('[data-drawer-close]').forEach((el) => el.addEventListener('click', () => set(false)));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && app.classList.contains('is-drawer')) set(false); });
    const sync = () => { if (!mq.matches) { set(false); side?.removeAttribute('aria-hidden'); } else if (!app.classList.contains('is-drawer')) side?.setAttribute('aria-hidden', 'true'); };
    mq.addEventListener?.('change', sync);
    sync();

    // Collapsible groups: remember closed ones (per browser; purely cosmetic).
    let closed = [];
    try { closed = JSON.parse(localStorage.getItem('pt-nav-closed') || '[]'); } catch { closed = []; }
    document.querySelectorAll('[data-navgroup]').forEach((d) => {
        const hasActive = !!d.querySelector('.is-active');
        if (closed.includes(d.dataset.navgroup) && !hasActive) d.open = false;
        d.addEventListener('toggle', () => {
            const s = new Set(closed);
            if (d.open) s.delete(d.dataset.navgroup); else s.add(d.dataset.navgroup);
            closed = [...s];
            try { localStorage.setItem('pt-nav-closed', JSON.stringify(closed)); } catch { /* ignore */ }
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((f) => f.addEventListener('submit', (e) => {
        if (!window.confirm(f.dataset.confirm)) e.preventDefault();
    }));
}
