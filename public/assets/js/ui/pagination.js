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

  mount.innerHTML = `
    <div class="pagination" role="navigation" aria-label="Pagination">
      <button type="button" class="pagination__nav" data-prev ${current <= 1 ? 'disabled' : ''}>Previous</button>
      <div class="pagination__status">
        <span>Page</span>
        <input
          class="pagination__page-input"
          type="number"
          inputmode="numeric"
          min="1"
          max="${totalPages}"
          value="${current}"
          aria-label="Page number"
          data-page-input
        />
        <span>of ${totalPages.toLocaleString()}</span>
      </div>
      <button type="button" class="pagination__nav" data-next ${current >= totalPages ? 'disabled' : ''}>Next</button>
    </div>
  `;

  const goTo = (raw) => {
    let next = parseInt(String(raw), 10);
    if (!Number.isFinite(next)) next = current;
    next = Math.min(Math.max(1, next), totalPages);
    if (next !== current) state.onChange({ page: next, per_page: perPage });
    else {
      const input = mount.querySelector('[data-page-input]');
      if (input) input.value = String(current);
    }
  };

  mount.querySelector('[data-prev]')?.addEventListener('click', () => {
    if (current > 1) state.onChange({ page: current - 1, per_page: perPage });
  });
  mount.querySelector('[data-next]')?.addEventListener('click', () => {
    if (current < totalPages) state.onChange({ page: current + 1, per_page: perPage });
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
