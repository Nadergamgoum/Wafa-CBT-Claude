export function initContactWidget() {
  const root = document.querySelector('[data-cwidget]');
  if (!root) return;
  const btn = root.querySelector('[data-cwidget-toggle]');
  const set = (open) => { root.classList.toggle('is-open', open); btn.setAttribute('aria-expanded', String(open)); };
  btn.addEventListener('click', () => set(!root.classList.contains('is-open')));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && root.classList.contains('is-open')) { set(false); btn.focus(); } });
  document.addEventListener('click', (e) => { if (!root.contains(e.target)) set(false); });

  // Show the floating button only once the visitor has scrolled past the first screen, so it does not
  // compete with the page's own call to action, and hide it again over the footer contact details.
  const footer = document.querySelector('.site-footer');
  let footerVisible = false;
  if (footer && 'IntersectionObserver' in window) {
    new IntersectionObserver(([e]) => { footerVisible = e.isIntersecting; update(); }).observe(footer);
  }
  function update() {
    const shown = (window.scrollY > window.innerHeight * 0.6 && !footerVisible) || root.classList.contains('is-open');
    root.classList.toggle('is-shown', shown);
  }
  window.addEventListener('scroll', () => requestAnimationFrame(update), { passive: true });
  update();
}
