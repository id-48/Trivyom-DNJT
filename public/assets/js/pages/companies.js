import { api, escapeHtml, formatInt } from '../api.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pagination.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="companies"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  // Button lives in page header (outside [data-page])
  const addBtn = document.querySelector('[data-add]');

  let state = readPaginationFromUrl();

  async function load() {
    writePaginationToUrl(state);
    tableBody.innerHTML = `<tr><td colspan="6"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      const res = await api(`/api/companies?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${formatInt(meta.total || 0)} companies`;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="6">${emptyStateHtml({
          icon: 'building',
          title: 'No companies',
          text: 'Add your first supplier company.',
        })}</td></tr>`;
      } else {
        const offset = ((meta.page || 1) - 1) * (meta.per_page || 10);
        tableBody.innerHTML = rows
          .map((row, i) => {
            const num = offset + i + 1;
            return `<tr>
              <td data-label="#">${num}</td>
              <td data-label="Name"><span class="chip chip--truncate">${escapeHtml(row.name)}</span></td>
              <td data-label="Phone">${escapeHtml(row.phone || '—')}</td>
              <td data-label="Email">${escapeHtml(row.email || '—')}</td>
              <td data-label="Lots">${formatInt(row.lots_count)}</td>
              <td data-label="Actions">
                <div class="data-table__actions" data-no-expand>
                  <button type="button" class="btn btn-icon btn-ghost" data-edit="${row.id}" aria-label="Edit">
                    <svg class="icon"><use href="#icon-pencil"></use></svg>
                  </button>
                  <button type="button" class="btn btn-icon btn-danger-soft" data-delete="${row.id}" aria-label="Delete">
                    <svg class="icon"><use href="#icon-trash"></use></svg>
                  </button>
                </div>
              </td>
            </tr>`;
          })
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
      toast(err.message, 'error');
      tableBody.innerHTML = `<tr><td colspan="6" class="text-danger">${escapeHtml(err.message)}</td></tr>`;
    }
  }

  function companyForm(row = {}) {
    const form = document.createElement('form');
    form.innerHTML = `
      <div class="field">
        <label class="field__label" for="co-name">Name *</label>
        <input class="input" id="co-name" name="name" required value="${escapeHtml(row.name || '')}" />
      </div>
      <div class="field">
        <label class="field__label" for="co-phone">Phone</label>
        <input class="input" id="co-phone" name="phone" value="${escapeHtml(row.phone || '')}" />
      </div>
      <div class="field">
        <label class="field__label" for="co-email">Email</label>
        <input class="input" id="co-email" name="email" type="email" value="${escapeHtml(row.email || '')}" />
      </div>
      <div class="field">
        <label class="field__label" for="co-address">Address</label>
        <textarea class="textarea" id="co-address" name="address">${escapeHtml(row.address || '')}</textarea>
      </div>
    `;
    return form;
  }

  async function openCompanyDialog(row = null) {
    const isEdit = Boolean(row);
    const form = companyForm(row || {});
    let dirty = false;
    form.addEventListener('input', () => {
      dirty = true;
    });
    await openDialog({
      title: isEdit ? 'Edit company' : 'Add company',
      body: form,
      dirty: () => dirty,
      onConfirm: async () => {
        const fd = new FormData(form);
        const payload = Object.fromEntries(fd.entries());
        if (!payload.name?.trim()) {
          toast('Name is required', 'error');
          throw new Error('validation');
        }
        if (isEdit) {
          await api(`/api/companies/${row.id}`, { method: 'PUT', json: payload });
          toast('Company updated', 'success');
        } else {
          await api('/api/companies', { method: 'POST', json: payload });
          toast('Company added', 'success');
        }
        load();
      },
    });
  }

  addBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    openCompanyDialog().catch((err) => {
      if (err?.message && err.message !== 'validation') toast(err.message, 'error');
    });
  });

  tableBody.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-delete]');
    if (edit) {
      const id = edit.getAttribute('data-edit');
      const qs = new URLSearchParams({ page: '1', per_page: '50', q: '' });
      const res = await api(`/api/companies?${qs}`);
      const row = (res.data || []).find((r) => String(r.id) === id);
      if (row) openCompanyDialog(row);
    }
    if (del) {
      const id = del.getAttribute('data-delete');
      const ok = await confirmDialog('Delete this company?', { title: 'Delete company', danger: true });
      if (!ok) return;
      try {
        await api(`/api/companies/${id}`, { method: 'DELETE' });
        toast('Company deleted', 'success');
        load();
      } catch (err) {
        toast(err.message, 'error');
      }
    }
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
  if (state.q) searchInput.value = state.q;

  load();
}