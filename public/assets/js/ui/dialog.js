import { lockBodyScroll, unlockBodyScroll } from './scrollLock.js';

let openCount = 0;
let lastFocus = null;

function focusables(root) {
  return [...root.querySelectorAll('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])')].filter(
    (el) => !el.hasAttribute('disabled') && el.getAttribute('aria-hidden') !== 'true'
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

function restoreFocus(el) {
  if (el && typeof el.focus === 'function' && document.contains(el)) {
    try {
      el.focus({ preventScroll: true });
      return;
    } catch {
      /* ignore */
    }
  }
  const active = document.activeElement;
  if (active && active !== document.body && typeof active.blur === 'function') {
    active.blur();
  }
}

/**
 * @param {{
 *   title: string,
 *   body: string|HTMLElement,
 *   wide?: boolean,
 *   confirmLabel?: string,
 *   loadingLabel?: string,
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
    let busy = false;

    const close = (result) => {
      if (busy && result !== 'force') return;
      if (dirtyCheck() && result !== 'force') {
        if (!window.confirm('Discard unsaved changes?')) return;
      }
      root.classList.remove('is-open');
      window.removeEventListener('keydown', onKey);
      root.removeEventListener('touchmove', onTouchMove);
      openCount = Math.max(0, openCount - 1);
      unlockBodyScroll();
      root.remove();
      restoreFocus(lastFocus);
      resolve(result);
    };

    const wide = opts.wide ? ' dialog--wide' : '';
    root.innerHTML = `
      <div class="dialog-backdrop" data-dismiss></div>
      <div class="dialog${wide}">
        <div class="dialog__handle" aria-hidden="true"></div>
        <header class="dialog__header">
          <h2 class="dialog__title" tabindex="-1"></h2>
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
    lockBodyScroll();
    root.classList.add('is-open');

    const dialogEl = root.querySelector('.dialog');
    dialogEl.addEventListener('keydown', (e) => trapKey(e, dialogEl));

    // Allow scroll only inside dialog body; block background scroll chaining
    const onTouchMove = (e) => {
      const scrollBody = root.querySelector('.dialog__body');
      if (scrollBody && (e.target === scrollBody || scrollBody.contains(/** @type {Node} */ (e.target)))) {
        return;
      }
      e.preventDefault();
    };
    root.addEventListener('touchmove', onTouchMove, { passive: false });

    root.querySelectorAll('[data-dismiss]').forEach((el) => {
      el.addEventListener('click', () => close('cancel'));
    });
    cancelBtn.addEventListener('click', () => close('cancel'));

    const confirmLabelText = confirmBtn.textContent || 'Save';

    confirmBtn.addEventListener('click', async () => {
      if (opts.onConfirm) {
        if (busy) return;
        busy = true;
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
        confirmBtn.classList.add('is-loading');
        confirmBtn.innerHTML = `<span class="btn-spinner" aria-hidden="true"></span> ${
          opts.loadingLabel || 'Please wait…'
        }`;
        try {
          await opts.onConfirm();
          close('force');
        } catch (err) {
          busy = false;
          confirmBtn.disabled = false;
          cancelBtn.disabled = false;
          confirmBtn.classList.remove('is-loading');
          confirmBtn.textContent = confirmLabelText;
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

    // Focus title (not an input) so mobile keyboard does not open automatically
    const titleEl = root.querySelector('.dialog__title');
    titleEl?.focus?.({ preventScroll: true });

    // iOS sometimes still focuses the first text field — pull focus back once
    requestAnimationFrame(() => {
      const active = document.activeElement;
      if (
        active &&
        root.contains(active) &&
        (active.matches('input, textarea, select') || active.closest?.('.search-select__search'))
      ) {
        active.blur?.();
        titleEl?.focus?.({ preventScroll: true });
      }
    });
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
        <h2 class="dialog__title" tabindex="-1"></h2>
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
    unlockBodyScroll();
    root.remove();
  };

  root.querySelectorAll('[data-dismiss]').forEach((el) => el.addEventListener('click', close));
  root.querySelector('.dialog-backdrop')?.addEventListener(
    'touchmove',
    (e) => {
      e.preventDefault();
    },
    { passive: false }
  );

  document.body.appendChild(root);
  lockBodyScroll();
  root.classList.add('is-open');
  root.querySelector('.dialog__title')?.focus?.({ preventScroll: true });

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
