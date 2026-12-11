// Service areas: highlight the index entry of the area in view and keep the mobile chip row in sync.
export function initAreas() {
  document.querySelectorAll('[data-areas]').forEach((root) => {
    const links = new Map([...root.querySelectorAll('[data-areas-link]')].map((a) => [a.dataset.areasLink, a]));
    if (!links.size || !('IntersectionObserver' in window)) return;
    const setActive = (id) => links.forEach((a, key) => {
      const on = key === id;
      a.classList.toggle('is-active', on);
      if (on) {
        a.setAttribute('aria-current', 'true');
        const row = a.closest('ol');
        // RTL-safe: scroll by the chip's offset from the row's start edge (never scrolls the page itself).
        if (row && row.scrollWidth > row.clientWidth) row.scrollBy({ left: a.getBoundingClientRect().left - row.getBoundingClientRect().left - 16, behavior: 'smooth' });
      } else a.removeAttribute('aria-current');
    });
    const io = new IntersectionObserver((entries) => {
      entries.filter((e) => e.isIntersecting).forEach((e) => setActive(e.target.id));
    }, { rootMargin: '-35% 0px -55% 0px' });
    links.forEach((_, id) => { const el = document.getElementById(id); if (el) io.observe(el); });
  });
}
