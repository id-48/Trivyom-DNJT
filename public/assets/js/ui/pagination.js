/**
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

  const chevron = (dir) => {
    if (dir === 'left') {
      return `<svg class="pagination__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6 9 12l6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    }
    if (dir === 'right') {
      return `<svg class="pagination__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    }
    if (dir === 'first') {
      return `<svg class="pagination__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 6 5 12l6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M19 6 13 12l6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    }
    return `<svg class="pagination__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="m13 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
  };

  mount.innerHTML = `
    <div class="pagination" role="navigation" aria-label="Pagination">
      <div class="pagination__group">
        <button type="button" class="pagination__btn" data-first aria-label="First page" ${atStart ? 'disabled' : ''}>${chevron('first')}</button>
        <button type="button" class="pagination__btn" data-prev aria-label="Previous page" ${atStart ? 'disabled' : ''}>${chevron('left')}</button>
      </div>
      <div class="pagination__status">
        <span>Page</span>
        <input
          class="pagination__page-input"
          type="text"
          inputmode="numeric"
          pattern="[0-9]*"
          value="${current}"
          aria-label="Page number"
          data-page-input
        />
        <span>of ${totalPages.toLocaleString()}</span>
      </div>
      <div class="pagination__group">
        <button type="button" class="pagination__btn" data-next aria-label="Next page" ${atEnd ? 'disabled' : ''}>${chevron('right')}</button>
        <button type="button" class="pagination__btn" data-last aria-label="Last page" ${atEnd ? 'disabled' : ''}>${chevron('last')}</button>
      </div>
    </div>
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
  input?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      goTo(input.value);
      input.blur();
    }
  });
  input?.addEventListener('change', () => goTo(input.value));
  input?.addEventListener('blur', () => {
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
