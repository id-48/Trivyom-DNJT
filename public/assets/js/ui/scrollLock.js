let locks = 0;
let savedY = 0;

export function lockBodyScroll() {
  if (locks === 0) {
    savedY = window.scrollY || window.pageYOffset || 0;
    document.documentElement.classList.add('is-scroll-locked');
    document.body.classList.add('is-scroll-locked');
    document.body.style.top = `-${savedY}px`;
  }
  locks += 1;
}

export function unlockBodyScroll() {
  locks = Math.max(0, locks - 1);
  if (locks > 0) return;
  document.documentElement.classList.remove('is-scroll-locked');
  document.body.classList.remove('is-scroll-locked');
  document.body.style.top = '';
  window.scrollTo(0, savedY);
}
