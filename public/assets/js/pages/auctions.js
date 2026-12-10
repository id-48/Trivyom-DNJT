import { api, escapeHtml, formatDate, formatInt, baseUrl } from '../core.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="auctions"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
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
      const res = await api(`/api/auctions?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${formatInt(meta.total || 0)} auctions`;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="6">${emptyStateHtml({
          icon: 'gavel',
          title: 'No auctions',
          text: 'Import an auction workbook to get started.',
        })}</td></tr>`;
      } else {
        const offset = ((meta.page || 1) - 1) * (meta.per_page || 10);
        tableBody.innerHTML = rows
          .map((row, i) => {
            const num = offset + i + 1;
            const fileUrl = `${baseUrl().replace(/\/$/, '')}/auctions/${row.id}/file`;
            return `<tr>
              <td data-label="#">${num}</td>
              <td data-label="Auction No">${escapeHtml(String(row.auction_no))}</td>
              <td data-label="Lots">${formatInt(row.total_lots)}</td>
              <td data-label="File"><a href="${fileUrl}" data-no-expand>${escapeHtml(row.file_name)}</a></td>
              <td data-label="Uploaded">${formatDate(row.created_at)}</td>
              <td data-label="Actions">
                <button type="button" class="btn btn-icon btn-danger-soft" data-delete="${row.id}" aria-label="Delete">
                  <svg class="icon"><use href="#icon-trash"></use></svg>
                </button>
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
    }
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-add]');
    if (!btn) return;
    e.preventDefault();
    openAddDialog().catch((err) => {
      if (err?.message && err.message !== 'validation') toast(err.message, 'error');
    });
  });

  async function openAddDialog() {
    const wrap = document.createElement('div');
    wrap.innerHTML = `
      <form data-auction-form>
        <div class="field">
          <label class="field__label" for="auc-no">Auction No *</label>
          <input class="input" id="auc-no" name="auction_no" inputmode="numeric" pattern="[0-9]*" required />
        </div>
        <div class="field">
          <label class="field__label">XLSX / CSV file *</label>
          <div class="dropzone" data-dropzone tabindex="0" role="button">
            <svg class="icon" style="margin:0 auto 8px;color:var(--ink-3)"><use href="#icon-upload"></use></svg>
            <div>Drop .xlsx or .csv, or click to browse</div>
            <div class="dropzone__file" data-file-label hidden></div>
            <input type="file" name="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" hidden />
          </div>
        </div>
        <div data-import-status hidden></div>
      </form>
    `;
    const form = wrap.querySelector('form');
    const drop = wrap.querySelector('[data-dropzone]');
    const fileInput = drop.querySelector('input[type="file"]');
    const fileLabel = wrap.querySelector('[data-file-label]');
    const importStatus = wrap.querySelector('[data-import-status]');
    let dirty = false;

    const showFile = (file) => {
      fileLabel.hidden = false;
      fileLabel.textContent = `${file.name} · ${(file.size / 1024).toFixed(1)} KB`;
    };

    drop.addEventListener('click', () => fileInput.click());
    drop.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        fileInput.click();
      }
    });
    drop.addEventListener('dragover', (e) => {
      e.preventDefault();
      drop.classList.add('is-dragover');
    });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-dragover'));
    drop.addEventListener('drop', (e) => {
      e.preventDefault();
      drop.classList.remove('is-dragover');
      const f = e.dataTransfer?.files?.[0];
      if (f) {
        fileInput.files = e.dataTransfer.files;
        showFile(f);
        dirty = true;
      }
    });
    fileInput.addEventListener('change', () => {
      if (fileInput.files?.[0]) {
        showFile(fileInput.files[0]);
        dirty = true;
      }
    });
    form.addEventListener('input', () => {
      dirty = true;
    });

    await openDialog({
      title: 'Add auction',
      body: wrap,
      confirmLabel: 'Import',
      loadingLabel: 'Importing…',
      dirty: () => dirty,
      onConfirm: async () => {
        const fd = new FormData(form);
        if (!fd.get('auction_no') || !fileInput.files?.[0]) {
          toast('Auction number and XLSX/CSV file are required', 'error');
          throw new Error('validation');
        }
        if (importStatus) {
          importStatus.hidden = false;
          importStatus.innerHTML = `<div class="parse-loading"><span class="btn-spinner" aria-hidden="true"></span> Uploading &amp; importing lots…</div>`;
        }
        try {
          const res = await api('/api/auctions', { method: 'POST', body: fd });
          toast(res.data?.message || 'Auction imported', 'success');
          load();
        } catch (err) {
          if (importStatus) {
            importStatus.hidden = false;
            importStatus.innerHTML = `<p class="text-danger">${escapeHtml(err.message || 'Import failed')}</p>`;
          }
          throw err;
        }
      },
    });
  }

  tableBody.addEventListener('click', async (e) => {
    const del = e.target.closest('[data-delete]');
    if (!del) return;
    const id = del.getAttribute('data-delete');
    const ok = await confirmDialog('Delete this auction and all its lots?', { title: 'Delete auction', danger: true });
    if (!ok) return;
    try {
      await api(`/api/auctions/${id}`, { method: 'DELETE' });
      toast('Auction deleted', 'success');
      load();
    } catch (err) {
      toast(err.message, 'error');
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