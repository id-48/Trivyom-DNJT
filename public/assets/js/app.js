function initDrawer() {
  const drawer = document.querySelector('.app-drawer');
  const scrim = document.querySelector('.drawer-scrim');
  const openBtn = document.querySelector('[data-drawer-open]');
  const closeBtn = document.querySelector('[data-drawer-close]');

  const setOpen = (open) => {
    drawer?.classList.toggle('is-open', open);
    scrim?.classList.toggle('is-visible', open);
    document.body.classList.toggle('drawer-open', open);
  };

  openBtn?.addEventListener('click', () => setOpen(true));
  closeBtn?.addEventListener('click', () => setOpen(false));
  scrim?.addEventListener('click', () => setOpen(false));

  drawer?.querySelectorAll('.nav-item').forEach((link) => {
    link.addEventListener('click', () => {
      if (window.matchMedia('(max-width: 767px)').matches) setOpen(false);
    });
  });
}

function initLogoutForm() {
  const form = document.querySelector('#logout-form');
  if (!form) return;
  const meta = document.querySelector('meta[name="csrf-token"]');
  const hidden = form.querySelector('input[name="_csrf"]');
  if (meta && hidden) {
    hidden.value = meta.getAttribute('content') || '';
  }
}

function initSprites() {
  const href = document.querySelector('link[data-sprite-href]')?.getAttribute('data-sprite-href');
  if (!href) return;
  document.querySelectorAll('use[href^="#"]').forEach((use) => {
    const id = use.getAttribute('href');
    use.setAttribute('href', href + id);
  });
}

document.addEventListener('DOMContentLoaded', () => {
  initSprites();
  initDrawer();
  initLogoutForm();
});