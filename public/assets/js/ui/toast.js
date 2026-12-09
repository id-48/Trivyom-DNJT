const AUTO_MS = 3500;

function stack() {
  let el = document.querySelector('.toast-stack');
  if (!el) {
    el = document.createElement('div');
    el.className = 'toast-stack';
    el.setAttribute('aria-live', 'polite');
    document.body.appendChild(el);
  }
  return el;
}

/**
 * @param {string} message
 * @param {'success'|'error'|'warn'|'info'} [type]
 */
export function toast(message, type = 'info') {
  const root = stack();
  const item = document.createElement('div');
  const variant = type === 'error' ? 'error' : type === 'success' ? 'success' : type === 'warn' ? 'warn' : '';
  item.className = `toast${variant ? ` toast--${variant}` : ''}`;
  item.innerHTML = `
    <span class="toast__message"></span>
    <button type="button" class="btn btn-icon btn-ghost toast__close" aria-label="Dismiss">
      <svg class="icon icon--sm" aria-hidden="true"><use href="#icon-x"></use></svg>
    </button>
  `;
  item.querySelector('.toast__message').textContent = message;
  const close = () => {
    item.remove();
  };
  item.querySelector('.toast__close').addEventListener('click', close);
  root.appendChild(item);
  window.setTimeout(close, AUTO_MS);
}