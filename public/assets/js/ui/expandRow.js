const IGNORE = 'a, button, input, select, textarea, label, [data-no-expand]';

/**
 * @param {HTMLElement} root — container holding .expand-card elements
 */
export function bindExpandRows(root) {
  root.querySelectorAll('.expand-card').forEach((card) => {
    if (card.dataset.expandBound) return;
    card.dataset.expandBound = '1';

    const summary = card.querySelector('.expand-card__summary');
    const toggle = card.querySelector('.expand-card__toggle');

    const flip = () => {
      const open = card.classList.toggle('is-expanded');
      card.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open && card.dataset.onExpand) {
        card.dispatchEvent(new CustomEvent('expand:open', { bubbles: true }));
      }
    };

    summary?.addEventListener('click', (e) => {
      if (e.target.closest(IGNORE)) return;
      flip();
    });

    toggle?.addEventListener('click', (e) => {
      e.stopPropagation();
      flip();
    });
  });
}

export function initExpandRow(card) {
  bindExpandRows(card.parentElement || document.body);
}