/**
 * Shared pager: « <  Page [n] of N  > »
 * @param {HTMLElement} mount
 * @param {{
 *   page: number,
 *   perPage: number,
 *   total: number,
 *   pages: number,
 *   onChange: (state: { page: number, per_page: number }) => void,
 * }} state
 */
export function renderPagination(mount, state) {
  const { page, perPage, total, pages } = state;
  if (total === 0) {
    mount.innerHTML = '';
    return;
  }

  const totalPages = Math.max(1, pages || 1);
  const current = Math.min(Math.max(1, page), totalPages);
  const atStart = current <= 1;
  const atEnd = current >= totalPages;

  const icon = (kind) => {
    const common = 'class="pager__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    if (kind === 'first') {
      return `<svg ${common}><polyline points="11 17 6 12 11 7"/><polyline points="18 17 13 12 18 7"/></svg>`;
    }
    if (kind === 'prev') {
      return `<svg ${common}><polyline points="15 18 9 12 15 6"/></svg>`;
    }
    if (kind === 'next') {
      return `<svg ${common}><polyline points="9 18 15 12 9 6"/></svg>`;
    }
    return `<svg ${common}><polyline points="13 17 18 12 13 7"/><polyline points="6 17 11 12 6 7"/></svg>`;
  };

  mount.innerHTML = `
    <nav class="pager" aria-label="Pagination">
      <div class="pager__status">
        <span class="pager__label">Page</span>
        <input class="pager__input" type="text" inputmode="numeric" pattern="[0-9]*" value="${current}" aria-label="Page number" data-page-input readonly />
        <span class="pager__label pager__of">of ${totalPages.toLocaleString()}</span>
      </div>
      <div class="pager__navs">
        <div class="pager__group">
          <button type="button" class="pager__btn" data-first aria-label="First page" ${atStart ? 'disabled' : ''}>${icon('first')}</button>
          <button type="button" class="pager__btn" data-prev aria-label="Previous page" ${atStart ? 'disabled' : ''}>${icon('prev')}</button>
        </div>
        <div class="pager__group">
          <button type="button" class="pager__btn" data-next aria-label="Next page" ${atEnd ? 'disabled' : ''}>${icon('next')}</button>
          <button type="button" class="pager__btn" data-last aria-label="Last page" ${atEnd ? 'disabled' : ''}>${icon('last')}</button>
        </div>
      </div>
    </nav>
  `;

  const goTo = (raw) => {
    let next = parseInt(String(raw).replace(/[^\d]/g, ''), 10);
    if (!Number.isFinite(next)) next = current;
    next = Math.min(Math.max(1, next), totalPages);
    if (next !== current) state.onChange({ page: next, per_page: perPage });
    else {
      const input = mount.querySelector('[data-page-input]');
      if (input) input.value = String(current);
    }
  };

  mount.querySelector('[data-first]')?.addEventListener('click', () => {
    if (!atStart) state.onChange({ page: 1, per_page: perPage });
  });
  mount.querySelector('[data-prev]')?.addEventListener('click', () => {
    if (!atStart) state.onChange({ page: current - 1, per_page: perPage });
  });
  mount.querySelector('[data-next]')?.addEventListener('click', () => {
    if (!atEnd) state.onChange({ page: current + 1, per_page: perPage });
  });
  mount.querySelector('[data-last]')?.addEventListener('click', () => {
    if (!atEnd) state.onChange({ page: totalPages, per_page: perPage });
  });

  const input = mount.querySelector('[data-page-input]');
  // Keep readonly until user explicitly taps — stops mobile keyboard/autofocus jumps
  input?.addEventListener('pointerdown', () => {
    input.removeAttribute('readonly');
  });
  input?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      goTo(input.value);
      input.blur();
    }
  });
  input?.addEventListener('change', () => goTo(input.value));
  input?.addEventListener('blur', () => {
    input.setAttribute('readonly', 'readonly');
    if (String(input.value) !== String(current)) goTo(input.value);
    else input.value = String(current);
  });
}

export function readPaginationFromUrl(defaults = { page: 1, per_page: 10 }) {
  const u = new URL(window.location.href);
  const page = Math.max(1, parseInt(u.searchParams.get('page') || String(defaults.page), 10) || defaults.page);
  let per = parseInt(u.searchParams.get('per_page') || String(defaults.per_page), 10);
  if (![10, 25, 50].includes(per)) per = defaults.per_page;
  const q = u.searchParams.get('q') || '';
  const status = u.searchParams.get('status') || '';
  return { page, per_page: per, q, status };
}

export function writePaginationToUrl({ page, per_page, q, status }) {
  const u = new URL(window.location.href);
  u.searchParams.set('page', String(page));
  u.searchParams.set('per_page', String(per_page));
  if (q) u.searchParams.set('q', q);
  else u.searchParams.delete('q');
  if (status) u.searchParams.set('status', status);
  else u.searchParams.delete('status');
  window.history.replaceState({}, '', u);
}
