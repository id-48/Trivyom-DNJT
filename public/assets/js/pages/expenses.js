import { api, escapeHtml, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { renderPagination, readPaginationFromUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';
import { formatIst } from '../lotState.js';

const root = document.querySelector('[data-page="expenses"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  const personSelect = root.querySelector('[data-person-filter]');
  const categorySelect = root.querySelector('[data-category-filter]');

  const url = new URL(window.location.href);
  let state = {
    ...readPaginationFromUrl(),
    person_id: url.searchParams.get('person_id') || '',
    category_id: url.searchParams.get('category_id') || '',
  };

  function writeUrl() {
    const u = new URL(window.location.href);
    u.searchParams.set('page', String(state.page));
    u.searchParams.set('per_page', String(state.per_page));
    if (state.q) u.searchParams.set('q', state.q);
    else u.searchParams.delete('q');
    if (state.person_id) u.searchParams.set('person_id', state.person_id);
    else u.searchParams.delete('person_id');
    if (state.category_id) u.searchParams.set('category_id', state.category_id);
    else u.searchParams.delete('category_id');
    window.history.replaceState({}, '', u);
  }

  function fillSelect(select, items, placeholder, selected) {
    if (!select) return;
    const current = String(selected || '');
    const options = [`<option value="">${escapeHtml(placeholder)}</option>`];
    (items || []).forEach((item) => {
      const id = String(item.id ?? '');
      const sel = id === current ? ' selected' : '';
      options.push(`<option value="${escapeHtml(id)}"${sel}>${escapeHtml(item.name || '')}</option>`);
    });
    select.innerHTML = options.join('');
  }

  function formatBalance(value) {
    const n = Number(value);
    if (Number.isNaN(n)) return '—';
    const formatted = Math.abs(n).toLocaleString('en-IN', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
    return `${n < 0 ? '-' : ''}₹${formatted}`;
  }

  function renderBalance(meta) {
    const card = document.querySelector('[data-balance-card]');
    const valueEl = document.querySelector('[data-balance-value]');
    const nameEl = document.querySelector('[data-balance-name]');
    if (!card || !valueEl) return;
    if (!state.person_id || meta.available_balance === undefined || meta.available_balance === null) {
      card.hidden = true;
      return;
    }
    const amount = Number(meta.available_balance);
    card.hidden = false;
    valueEl.textContent = formatBalance(meta.available_balance);
    valueEl.classList.toggle('is-negative', amount < 0);
    valueEl.classList.toggle('is-positive', amount >= 0);
    if (nameEl) nameEl.textContent = meta.person_name ? `Ledger for ${meta.person_name}` : '';
  }

  function renderCategoryTotal(meta) {
    const card = document.querySelector('[data-category-card]');
    const valueEl = document.querySelector('[data-category-value]');
    const nameEl = document.querySelector('[data-category-name]');
    if (!card || !valueEl) return;
    if (!state.category_id || meta.category_total === undefined || meta.category_total === null) {
      card.hidden = true;
      return;
    }
    card.hidden = false;
    valueEl.textContent = formatMoneyInr(meta.category_total);
    valueEl.classList.remove('is-negative', 'is-positive');
    if (nameEl) {
      const category = meta.category_name || '';
      const person = state.person_id && meta.person_name ? meta.person_name : '';
      if (category && person) nameEl.textContent = `${category} for ${person}`;
      else if (category) nameEl.textContent = `Total for ${category}`;
      else nameEl.textContent = '';
    }
  }

  function imageCell(row) {
    if (row.image_url) {
      return `<a class="expense-thumb-link" href="${escapeHtml(row.image_url)}" target="_blank" rel="noopener noreferrer">
        <img class="expense-thumb" src="${escapeHtml(row.image_url)}" alt="" loading="lazy">
      </a>`;
    }
    return `<div class="expense-thumb expense-thumb--empty" aria-label="No Image">No Image</div>`;
  }

  async function loadFilters() {
    const res = await api('/api/expenses/filters');
    const data = res.data || {};
    fillSelect(personSelect, data.persons || [], 'All names', state.person_id);
    fillSelect(categorySelect, data.categories || [], 'All categories', state.category_id);
  }

  async function load() {
    writeUrl();
    tableBody.innerHTML = `<tr><td colspan="7"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      if (state.person_id) qs.set('person_id', state.person_id);
      if (state.category_id) qs.set('category_id', state.category_id);
      const res = await api(`/api/expenses?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} entries`;
      renderBalance(meta);
      renderCategoryTotal(meta);

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="7">${emptyStateHtml({
          icon: 'receipt',
          title: 'No expenses',
          text: 'Check entries from all names will appear here.',
        })}</td></tr>`;
      } else {
        tableBody.innerHTML = rows
          .map(
            (row) => `<tr>
              <td data-label="#">${escapeHtml(String(row.id || '—'))}</td>
              <td data-label="Image">${imageCell(row)}</td>
              <td data-label="Name"><strong>${escapeHtml(row.person_name || '—')}</strong></td>
              <td data-label="Category"><span class="chip chip--truncate">${escapeHtml(row.category_name || '—')}</span></td>
              <td data-label="Description">${escapeHtml(row.notes || '—')}</td>
              <td data-label="Amount" class="money">${formatMoneyInr(row.amount)}</td>
              <td data-label="Time">${escapeHtml(formatIst(row.created_at))}</td>
            </tr>`
          )
          .join('');
      }

      renderPagination(paginationEl, {
        page: meta.page || state.page,
        perPage: meta.per_page || state.per_page,
        total: meta.total || 0,
        pages: meta.pages || 1,
        onChange: (next) => {
          state = { ...state, ...next };
          load();
        },
      });
    } catch (err) {
      renderBalance({});
      renderCategoryTotal({});
      toast(err.message, 'error');
      tableBody.innerHTML = `<tr><td colspan="7">${emptyStateHtml({
        icon: 'receipt',
        title: 'Could not load expenses',
        text: err.message || 'Try again in a moment.',
      })}</td></tr>`;
    }
  }

  personSelect?.addEventListener('change', () => {
    state.person_id = personSelect.value;
    state.page = 1;
    load();
  });
  categorySelect?.addEventListener('change', () => {
    state.category_id = categorySelect.value;
    state.page = 1;
    load();
  });

  let searchDebounce;
  searchInput?.addEventListener('input', () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
      state.q = searchInput.value.trim();
      state.page = 1;
      load();
    }, 300);
  });
  if (state.q && searchInput) searchInput.value = state.q;

  loadFilters()
    .catch((err) => toast(err.message, 'error'))
    .finally(() => load());
}
