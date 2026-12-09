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
  const from = (page - 1) * perPage + 1;
  const to = Math.min(page * perPage, total);
  const perId = `per-page-${Math.random().toString(36).slice(2, 8)}`;

  const pageButtons = [];
  const addPage = (p) => {
    pageButtons.push(
      `<button type="button" class="pagination__page${p === page ? ' is-active' : ''}" data-page="${p}" ${p === page ? 'aria-current="page"' : ''}>${p}</button>`
    );
  };

  if (pages <= 7) {
    for (let p = 1; p <= pages; p++) addPage(p);
  } else {
    addPage(1);
    if (page > 3) pageButtons.push('<span class="pagination__ellipsis">…</span>');
    for (let p = Math.max(2, page - 1); p <= Math.min(pages - 1, page + 1); p++) addPage(p);
    if (page < pages - 2) pageButtons.push('<span class="pagination__ellipsis">…</span>');
    addPage(pages);
  }

  mount.innerHTML = `
    <div class="pagination">
      <span class="pagination__meta">Showing ${from}–${to} of ${total.toLocaleString()}</span>
      <div class="pagination__controls">
        <div class="pagination__per">
          <label class="pagination__per-label" for="${perId}">Rows</label>
          <div class="pagination__select-wrap">
            <select id="${perId}" class="pagination__select" data-per>
              ${[10, 25, 50]
                .map((n) => `<option value="${n}"${n === perPage ? ' selected' : ''}>${n}</option>`)
                .join('')}
            </select>
          </div>
        </div>
        <div class="pagination__pages">
          <button type="button" class="pagination__page" data-prev ${page <= 1 ? 'disabled' : ''}>Prev</button>
          ${pageButtons.join('')}
          <button type="button" class="pagination__page" data-next ${page >= pages ? 'disabled' : ''}>Next</button>
        </div>
      </div>
    </div>
  `;

  mount.querySelector('[data-prev]')?.addEventListener('click', () => {
    if (page > 1) state.onChange({ page: page - 1, per_page: perPage });
  });
  mount.querySelector('[data-next]')?.addEventListener('click', () => {
    if (page < pages) state.onChange({ page: page + 1, per_page: perPage });
  });
  mount.querySelector('[data-per]')?.addEventListener('change', (e) => {
    const v = parseInt(e.target.value, 10);
    state.onChange({ page: 1, per_page: v });
  });
  mount.querySelectorAll('[data-page]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const p = parseInt(btn.getAttribute('data-page'), 10);
      if (p !== page) state.onChange({ page: p, per_page: perPage });
    });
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
