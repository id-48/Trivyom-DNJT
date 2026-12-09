let openCount = 0;
let lastFocus = null;

function focusables(root) {
  return [...root.querySelectorAll('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])')].filter(
    (el) => el.offsetParent !== null || el.getAttribute('tabindex') === '0'
  );
}

function trapKey(e, dialogEl) {
  if (e.key !== 'Tab') return;
  const nodes = focusables(dialogEl);
  if (!nodes.length) return;
  const first = nodes[0];
  const last = nodes[nodes.length - 1];
  if (e.shiftKey && document.activeElement === first) {
    e.preventDefault();
    last.focus();
  } else if (!e.shiftKey && document.activeElement === last) {
    e.preventDefault();
    first.focus();
  }
}

/**
 * @param {{
 *   title: string,
 *   body: string|HTMLElement,
 *   wide?: boolean,
 *   confirmLabel?: string,
 *   cancelLabel?: string,
 *   danger?: boolean,
 *   onConfirm?: () => void|Promise<void>,
 *   dirty?: () => boolean,
 * }} opts
 */
export function openDialog(opts) {
  return new Promise((resolve) => {
    const root = document.createElement('div');
    root.className = 'dialog-root';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');

    const dirtyCheck = opts.dirty || (() => false);

    const close = (result) => {
      if (dirtyCheck() && result !== 'force') {
        if (!window.confirm('Discard unsaved changes?')) return;
      }
      root.classList.remove('is-open');
      document.body.style.overflow = openCount > 1 ? 'hidden' : '';
      openCount = Math.max(0, openCount - 1);
      window.setTimeout(() => {
        root.remove();
        lastFocus?.focus?.();
        resolve(result);
      }, 220);
    };

    const wide = opts.wide ? ' dialog--wide' : '';
    root.innerHTML = `
      <div class="dialog-backdrop" data-dismiss></div>
      <div class="dialog${wide}">
        <div class="dialog__handle" aria-hidden="true"></div>
        <header class="dialog__header">
          <h2 class="dialog__title"></h2>
          <button type="button" class="btn btn-icon btn-ghost" data-dismiss aria-label="Close">
            <svg class="icon"><use href="#icon-x"></use></svg>
          </button>
        </header>
        <div class="dialog__body"></div>
        <footer class="dialog__footer">
          <button type="button" class="btn btn-outline" data-cancel></button>
          <button type="button" class="btn ${opts.danger ? 'btn-danger' : 'btn-primary'}" data-confirm></button>
        </footer>
      </div>
    `;

    root.querySelector('.dialog__title').textContent = opts.title;
    const bodyEl = root.querySelector('.dialog__body');
    if (typeof opts.body === 'string') {
      bodyEl.innerHTML = opts.body;
    } else {
      bodyEl.appendChild(opts.body);
    }

    const cancelBtn = root.querySelector('[data-cancel]');
    const confirmBtn = root.querySelector('[data-confirm]');
    cancelBtn.textContent = opts.cancelLabel || 'Cancel';
    confirmBtn.textContent = opts.confirmLabel || 'Save';

    lastFocus = document.activeElement;
    document.body.appendChild(root);
    openCount += 1;
    document.body.style.overflow = 'hidden';

    requestAnimationFrame(() => root.classList.add('is-open'));

    const dialogEl = root.querySelector('.dialog');
    dialogEl.addEventListener('keydown', (e) => trapKey(e, dialogEl));

    root.querySelectorAll('[data-dismiss]').forEach((el) => {
      el.addEventListener('click', () => close('cancel'));
    });
    cancelBtn.addEventListener('click', () => close('cancel'));

    confirmBtn.addEventListener('click', async () => {
      if (opts.onConfirm) {
        confirmBtn.disabled = true;
        try {
          await opts.onConfirm();
          close('force');
        } catch (err) {
          confirmBtn.disabled = false;
          throw err;
        }
      } else {
        close('confirm');
      }
    });

    const onKey = (e) => {
      if (e.key === 'Escape') close('cancel');
    };
    window.addEventListener('keydown', onKey);
    root.addEventListener('remove', () => window.removeEventListener('keydown', onKey), { once: true });

    const ff = focusables(dialogEl);
    (ff[0] || confirmBtn).focus();
  });
}

export function confirmDialog(message, { title = 'Confirm', danger = false } = {}) {
  return openDialog({
    title,
    body: `<p>${message}</p>`,
    confirmLabel: danger ? 'Delete' : 'Confirm',
    danger,
    onConfirm: async () => {},
  }).then((r) => r === 'confirm' || r === 'force');
}

/**
 * Build a dialog with custom footer — returns { el, bodyEl, close }
 */
export function createDialogShell(title, { wide = false } = {}) {
  const root = document.createElement('div');
  root.className = 'dialog-root';
  const wideCls = wide ? ' dialog--wide' : '';
  root.innerHTML = `
    <div class="dialog-backdrop" data-dismiss></div>
    <div class="dialog${wideCls}">
      <div class="dialog__handle"></div>
      <header class="dialog__header">
        <h2 class="dialog__title"></h2>
        <button type="button" class="btn btn-icon btn-ghost" data-dismiss aria-label="Close">
          <svg class="icon"><use href="#icon-x"></use></svg>
        </button>
      </header>
      <div class="dialog__body"></div>
      <footer class="dialog__footer"></footer>
    </div>
  `;
  root.querySelector('.dialog__title').textContent = title;
  const bodyEl = root.querySelector('.dialog__body');
  const footerEl = root.querySelector('.dialog__footer');
  let dirty = false;

  const close = () => {
    if (dirty && !window.confirm('Discard unsaved changes?')) return;
    root.classList.remove('is-open');
    document.body.style.overflow = '';
    setTimeout(() => root.remove(), 220);
  };

  root.querySelectorAll('[data-dismiss]').forEach((el) => el.addEventListener('click', close));
  window.addEventListener(
    'keydown',
    (e) => {
      if (e.key === 'Escape' && document.body.contains(root)) close();
    },
    { signal: undefined }
  );

  document.body.appendChild(root);
  document.body.style.overflow = 'hidden';
  requestAnimationFrame(() => root.classList.add('is-open'));

  return {
    el: root,
    bodyEl,
    footerEl,
    setDirty: (v) => {
      dirty = v;
    },
    close,
  };
}