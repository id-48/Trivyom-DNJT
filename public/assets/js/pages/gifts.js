import { api, escapeHtml, formatDate, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { renderPagination, readPaginationFromUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="gifts"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const tableHead = root.querySelector('[data-table-head]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  const shapeFilter = root.querySelector('[data-shape-filter]');
  const stockSummaries = root.querySelector('[data-stock-summaries]');
  const addLabel = document.querySelector('[data-add-label]');
  const url = new URL(window.location.href);
  let state = {
    ...readPaginationFromUrl(),
    tab: url.searchParams.get('tab') === 'stock' ? 'stock' : 'gift',
    shape_id: url.searchParams.get('shape_id') || '',
  };

  let currentRows = [];

  function colspan() {
    return state.tab === 'stock' ? 8 : 7;
  }

  function actionsHtml(row) {
    return `<td data-label="Actions">
      <div class="data-table__actions">
        <button type="button" class="btn btn-icon btn-outline btn-icon--sm" data-edit="${row.id}" aria-label="Edit">
          <svg class="icon"><use href="#icon-pencil"></use></svg>
        </button>
        <button type="button" class="btn btn-icon btn-danger-soft btn-icon--sm" data-delete="${row.id}" aria-label="Delete">
          <svg class="icon"><use href="#icon-trash"></use></svg>
        </button>
      </div>
    </td>`;
  }

  function formatCarat(value) {
    const n = Number(value);
    if (Number.isNaN(n)) return '—';
    return `${n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 3 })} ct`;
  }

  function writeUrl() {
    const u = new URL(window.location.href);
    u.searchParams.set('page', String(state.page));
    u.searchParams.set('per_page', String(state.per_page));
    if (state.q) u.searchParams.set('q', state.q);
    else u.searchParams.delete('q');
    if (state.tab === 'stock') u.searchParams.set('tab', 'stock');
    else u.searchParams.delete('tab');
    if (state.tab === 'stock' && state.shape_id) u.searchParams.set('shape_id', state.shape_id);
    else u.searchParams.delete('shape_id');
    window.history.replaceState({}, '', u);
  }

  function fillShapeFilter(items) {
    if (!shapeFilter) return;
    const current = String(state.shape_id || '');
    const options = ['<option value="">All shapes</option>'];
    (items || []).forEach((item) => {
      const id = String(item.id ?? '');
      const sel = id === current ? ' selected' : '';
      options.push(`<option value="${escapeHtml(id)}"${sel}>${escapeHtml(item.name || '')}</option>`);
    });
    shapeFilter.innerHTML = options.join('');
  }

  function renderStockSummaries(meta) {
    const totalCard = document.querySelector('[data-total-carat-card]');
    const totalValue = document.querySelector('[data-total-carat-value]');
    const shapeCard = document.querySelector('[data-shape-carat-card]');
    const shapeValue = document.querySelector('[data-shape-carat-value]');
    const shapeName = document.querySelector('[data-shape-carat-name]');
    const filtered = state.tab === 'stock' && Boolean(state.shape_id);
    if (stockSummaries) stockSummaries.hidden = !filtered;
    if (totalCard) totalCard.hidden = !filtered;
    if (totalValue && filtered) totalValue.textContent = formatCarat(meta.total_carat ?? 0);
    if (!shapeCard || !shapeValue) return;
    if (!filtered || meta.shape_carat === undefined || meta.shape_carat === null) {
      shapeCard.hidden = true;
      return;
    }
    shapeCard.hidden = false;
    shapeValue.textContent = formatCarat(meta.shape_carat);
    if (shapeName) shapeName.textContent = meta.shape_name ? `Total for ${meta.shape_name}` : '';
  }

  function paintChrome() {
    root.querySelectorAll('[data-tab]').forEach((btn) => {
      const active = btn.getAttribute('data-tab') === state.tab;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    if (addLabel) addLabel.textContent = state.tab === 'stock' ? 'Add Stock' : 'Add Gift';
    if (searchInput) {
      searchInput.placeholder = state.tab === 'stock'
        ? 'Search company, shape, notes, carat…'
        : 'Search client, company, auction…';
    }
    if (shapeFilter) shapeFilter.hidden = state.tab !== 'stock';
    if (stockSummaries) stockSummaries.hidden = state.tab !== 'stock' || !state.shape_id;
    if (tableHead) {
      tableHead.innerHTML = state.tab === 'stock'
        ? `<tr>
            <th>#</th>
            <th>Company</th>
            <th>Shape</th>
            <th>Amount</th>
            <th>Carat</th>
            <th>Notes</th>
            <th>Date</th>
            <th>Actions</th>
          </tr>`
        : `<tr>
            <th>Auction</th>
            <th>Client</th>
            <th>Company</th>
            <th>Amount</th>
            <th>Notes</th>
            <th>Date</th>
            <th>Actions</th>
          </tr>`;
    }
  }

  async function loadShapes() {
    const res = await api('/api/stocks/shapes');
    fillShapeFilter(res.data || []);
  }

  async function load() {
    writeUrl();
    paintChrome();
    tableBody.innerHTML = `<tr><td colspan="${colspan()}"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      if (state.tab === 'stock' && state.shape_id) qs.set('shape_id', state.shape_id);
      const path = state.tab === 'stock' ? '/api/stocks' : '/api/gifts';
      const res = await api(`${path}?${qs}`);
      const rows = res.data || [];
      currentRows = rows;
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      const noun = state.tab === 'stock' ? 'stock entries' : 'gifts';
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} ${noun}`;
      if (state.tab === 'stock') renderStockSummaries(meta);
      else if (stockSummaries) stockSummaries.hidden = true;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="${colspan()}">${emptyStateHtml({
          icon: 'gift',
          title: state.tab === 'stock' ? 'No stock' : 'No gifts',
          text: state.tab === 'stock'
            ? 'Add stock for a company with shape, amount, carat, and notes.'
            : 'Add a gift linked to an auction client and company.',
        })}</td></tr>`;
      } else if (state.tab === 'stock') {
        const offset = ((meta.page || 1) - 1) * (meta.per_page || 10);
        tableBody.innerHTML = rows
          .map(
            (row, i) => `<tr>
              <td data-label="#">${offset + i + 1}</td>
              <td data-label="Company"><span class="chip chip--truncate">${escapeHtml(row.company_name || '—')}</span></td>
              <td data-label="Shape"><span class="chip chip--truncate">${escapeHtml(row.shape_name || '—')}</span></td>
              <td data-label="Amount" class="money">${formatMoneyInr(row.amount)}</td>
              <td data-label="Carat">${escapeHtml(formatCarat(row.carat))}</td>
              <td data-label="Notes">${escapeHtml(row.notes || '—')}</td>
              <td data-label="Date">${escapeHtml(formatDate(row.created_at))}</td>
              ${actionsHtml(row)}
            </tr>`
          )
          .join('');
      } else {
        tableBody.innerHTML = rows
          .map(
            (row) => `<tr>
              <td data-label="Auction">#${escapeHtml(String(row.auction_no))}</td>
              <td data-label="Client">
                <strong>${escapeHtml(row.client_name || '—')}</strong>
                ${row.bidcard_no ? `<div class="text-sm text-muted">Bidcard ${escapeHtml(row.bidcard_no)}</div>` : ''}
              </td>
              <td data-label="Company"><span class="chip chip--truncate">${escapeHtml(row.company_name || '—')}</span></td>
              <td data-label="Amount" class="money">${formatMoneyInr(row.amount)}</td>
              <td data-label="Notes">${escapeHtml(row.notes || '—')}</td>
              <td data-label="Date">${escapeHtml(formatDate(row.created_at))}</td>
              ${actionsHtml(row)}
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
      if (state.tab === 'stock') renderStockSummaries({});
      toast(err.message, 'error');
    }
  }

  function bindDecimalInput(input) {
    input?.addEventListener('input', () => {
      let next = String(input.value || '').replace(/[^0-9.]/g, '');
      const firstDot = next.indexOf('.');
      if (firstDot !== -1) {
        next = next.slice(0, firstDot + 1) + next.slice(firstDot + 1).replace(/\./g, '');
      }
      input.value = next;
    });
  }

  async function openGiftDialog(row = null) {
    const isEdit = Boolean(row);
    const wrap = document.createElement('div');
    wrap.innerHTML = `
      <form data-gift-form>
        <div class="field">
          <label class="field__label">Auction *</label>
          <div data-auction-select></div>
        </div>
        <div class="field">
          <label class="field__label">Client *</label>
          <div data-client-select></div>
        </div>
        <div class="field">
          <label class="field__label">Company *</label>
          <div data-company-select></div>
        </div>
        <div class="field">
          <label class="field__label">Amount *</label>
          <input class="input" name="amount" inputmode="decimal" autocomplete="off" placeholder="0.00" value="${escapeHtml(row?.amount || '')}" />
        </div>
        <div class="field">
          <label class="field__label">Notes</label>
          <textarea class="textarea" name="notes" placeholder="Optional notes">${escapeHtml(row?.notes || '')}</textarea>
        </div>
      </form>
    `;
    const form = wrap.querySelector('form');
    bindDecimalInput(form.querySelector('[name="amount"]'));

    let selectedClient = null;
    let filling = false;

    const auctionSelect = createSearchSelect(wrap.querySelector('[data-auction-select]'), {
      placeholder: 'Select auction…',
      fetchUrl: (q) => `/api/auctions/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: `Auction #${row.auction_no}` }),
      onChange: () => {
        if (filling) return;
        selectedClient = null;
        clientSelect.setValue(null);
        clientSelect.load('').catch(() => {});
      },
    });

    const clientSelect = createSearchSelect(wrap.querySelector('[data-client-select]'), {
      placeholder: 'Select client…',
      fetchUrl: (q) => {
        const auctionId = auctionSelect.getValue();
        if (!auctionId) return `/api/gifts/clients?auction_id=0&q=${encodeURIComponent(q)}`;
        return `/api/gifts/clients?auction_id=${encodeURIComponent(String(auctionId))}&q=${encodeURIComponent(q)}`;
      },
      mapRow: (item) => ({
        id: item.id,
        label: `${item.client_name}${item.bidcard_no ? ` · Bidcard ${item.bidcard_no}` : ''}`,
        meta: item.bidcard_no ? `Bidcard ${item.bidcard_no}` : '',
        client_name: item.client_name,
        bidcard_no: item.bidcard_no,
      }),
      onChange: (opt) => {
        selectedClient = opt;
      },
    });

    const companySelect = createSearchSelect(wrap.querySelector('[data-company-select]'), {
      placeholder: 'Select company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (item) => ({ id: item.id, label: item.name }),
    });

    filling = true;
    await Promise.all([
      auctionSelect.load(''),
      companySelect.load(''),
    ]);
    if (isEdit) {
      await auctionSelect.setValue(row.auction_id);
      await clientSelect.load('');
      await clientSelect.setValue(row.invoice_id);
      if (!selectedClient?.client_name) {
        selectedClient = {
          id: row.invoice_id,
          client_name: row.client_name,
          bidcard_no: row.bidcard_no,
          label: row.client_name,
        };
      }
      await companySelect.setValue(row.company_id);
    }
    filling = false;

    await openDialog({
      title: isEdit ? 'Edit Gift' : 'Add Gift',
      body: wrap,
      confirmLabel: 'Save',
      loadingLabel: 'Saving…',
      onConfirm: async () => {
        const auctionId = auctionSelect.getValue();
        const companyId = companySelect.getValue();
        const clientOpt = selectedClient || clientSelect.getOption?.();
        const amount = String(form.amount.value || '').trim().replace(/[^0-9.]/g, '');
        const notes = String(form.notes.value || '').trim();

        if (!auctionId) {
          toast('Select an auction', 'error');
          throw new Error('validation');
        }
        if (!clientOpt?.id) {
          toast('Select a client', 'error');
          throw new Error('validation');
        }
        if (!companyId) {
          toast('Select a company', 'error');
          throw new Error('validation');
        }
        if (!amount || Number(amount) <= 0) {
          toast('Enter a valid amount', 'error');
          throw new Error('validation');
        }

        const payload = {
          auction_id: Number(auctionId),
          invoice_id: Number(clientOpt.id),
          client_name: clientOpt.client_name || String(clientOpt.label || '').split(' · ')[0],
          bidcard_no: clientOpt.bidcard_no || null,
          company_id: Number(companyId),
          amount,
          notes: notes || null,
        };
        if (isEdit) {
          await api(`/api/gifts/${row.id}`, { method: 'PUT', json: payload });
          toast('Gift updated', 'success');
        } else {
          await api('/api/gifts', { method: 'POST', json: payload });
          toast('Gift saved — invoice me diamond entry add ho gayi', 'success');
        }
        load();
      },
    });
  }

  async function openAddShape() {
    const wrap = document.createElement('div');
    wrap.innerHTML = `
      <form data-shape-form>
        <div class="field">
          <label class="field__label">Shape *</label>
          <input class="input" name="name" autocomplete="off" placeholder="Round, Pear, Oval…" />
        </div>
      </form>
    `;
    const form = wrap.querySelector('form');
    let created = null;
    await openDialog({
      title: 'Add Shape',
      body: wrap,
      confirmLabel: 'Save',
      loadingLabel: 'Saving…',
      onConfirm: async () => {
        const name = String(form.name.value || '').trim();
        if (!name) {
          toast('Enter a shape name', 'error');
          throw new Error('validation');
        }
        const res = await api('/api/stocks/shapes', {
          method: 'POST',
          json: { name },
        });
        created = res.data || null;
        toast('Shape saved', 'success');
      },
    });
    return created;
  }

  async function openStockDialog(row = null) {
    const isEdit = Boolean(row);
    const wrap = document.createElement('div');
    wrap.innerHTML = `
      <form data-stock-form>
        <div class="field">
          <label class="field__label">Company *</label>
          <div data-company-select></div>
        </div>
        <div class="field">
          <label class="field__label">Shape *</label>
          <div class="field-with-action">
            <div data-shape-select></div>
            <button type="button" class="btn btn-icon btn-outline" data-add-shape aria-label="Add shape">
              <svg class="icon" aria-hidden="true"><use href="#icon-plus"></use></svg>
            </button>
          </div>
        </div>
        <div class="field">
          <label class="field__label">Amount *</label>
          <input class="input" name="amount" inputmode="decimal" autocomplete="off" placeholder="0.00" value="${escapeHtml(row?.amount || '')}" />
        </div>
        <div class="field">
          <label class="field__label">Total carat *</label>
          <input class="input" name="carat" inputmode="decimal" autocomplete="off" placeholder="0.00" value="${escapeHtml(row?.carat || '')}" />
        </div>
        <div class="field">
          <label class="field__label">Notes</label>
          <textarea class="textarea" name="notes" placeholder="Optional notes">${escapeHtml(row?.notes || '')}</textarea>
        </div>
      </form>
    `;
    const form = wrap.querySelector('form');
    bindDecimalInput(form.querySelector('[name="amount"]'));
    bindDecimalInput(form.querySelector('[name="carat"]'));

    const companySelect = createSearchSelect(wrap.querySelector('[data-company-select]'), {
      placeholder: 'Select company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (item) => ({ id: item.id, label: item.name }),
    });
    const shapeSelect = createSearchSelect(wrap.querySelector('[data-shape-select]'), {
      placeholder: 'Select shape…',
      fetchUrl: (q) => `/api/stocks/shapes?q=${encodeURIComponent(q)}`,
      mapRow: (item) => ({ id: item.id, label: item.name }),
    });
    await Promise.all([
      companySelect.load(''),
      shapeSelect.load(''),
    ]);
    if (isEdit) {
      await companySelect.setValue(row.company_id);
      if (row.shape_id) await shapeSelect.setValue(row.shape_id);
    }

    form.querySelector('[data-add-shape]')?.addEventListener('click', async () => {
      try {
        const created = await openAddShape();
        if (created?.id) {
          await shapeSelect.load('');
          await shapeSelect.setValue(created.id);
          await loadShapes();
        }
      } catch (err) {
        if (err?.message && err.message !== 'validation') toast(err.message, 'error');
      }
    });

    await openDialog({
      title: isEdit ? 'Edit Stock' : 'Add Stock',
      body: wrap,
      confirmLabel: 'Save',
      loadingLabel: 'Saving…',
      onConfirm: async () => {
        const companyId = companySelect.getValue();
        const shapeId = shapeSelect.getValue();
        const amount = String(form.amount.value || '').trim().replace(/[^0-9.]/g, '');
        const carat = String(form.carat.value || '').trim().replace(/[^0-9.]/g, '');
        const notes = String(form.notes.value || '').trim();

        if (!companyId) {
          toast('Select a company', 'error');
          throw new Error('validation');
        }
        if (!shapeId) {
          toast('Select a shape', 'error');
          throw new Error('validation');
        }
        if (!amount || Number(amount) <= 0) {
          toast('Enter a valid amount', 'error');
          throw new Error('validation');
        }
        if (!carat || Number(carat) <= 0) {
          toast('Enter total carat', 'error');
          throw new Error('validation');
        }

        const payload = {
          company_id: Number(companyId),
          shape_id: Number(shapeId),
          amount,
          carat,
          notes: notes || null,
        };
        if (isEdit) {
          await api(`/api/stocks/${row.id}`, { method: 'PUT', json: payload });
          toast('Stock updated', 'success');
        } else {
          await api('/api/stocks', { method: 'POST', json: payload });
          toast('Stock saved — company settlement me diamond entry add ho gayi', 'success');
        }
        await loadShapes();
        load();
      },
    });
  }

  document.addEventListener('click', (e) => {
    const tabBtn = e.target.closest('[data-tab]');
    if (tabBtn && root.contains(tabBtn)) {
      const next = tabBtn.getAttribute('data-tab') === 'stock' ? 'stock' : 'gift';
      if (next !== state.tab) {
        state.tab = next;
        state.page = 1;
        state.q = '';
        if (searchInput) searchInput.value = '';
        if (next !== 'stock') state.shape_id = '';
        const after = next === 'stock'
          ? loadShapes().catch((err) => toast(err.message, 'error'))
          : Promise.resolve();
        after.finally(() => load());
      }
      return;
    }
    const btn = e.target.closest('[data-add]');
    if (!btn) return;
    e.preventDefault();
    const open = state.tab === 'stock' ? openStockDialog : openGiftDialog;
    open().catch((err) => {
      if (err?.message && err.message !== 'validation') toast(err.message, 'error');
    });
  });

  tableBody.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-delete]');
    if (edit) {
      const id = edit.getAttribute('data-edit');
      const row = currentRows.find((item) => String(item.id) === String(id));
      if (!row) return;
      if (row.payment_status === 'paid') {
        toast(state.tab === 'stock'
          ? 'This stock is already settled and cannot be edited'
          : 'This gift is already settled and cannot be edited', 'error');
        return;
      }
      const open = state.tab === 'stock' ? openStockDialog : openGiftDialog;
      open(row).catch((err) => {
        if (err?.message && err.message !== 'validation') toast(err.message, 'error');
      });
      return;
    }
    if (!del) return;
    const id = del.getAttribute('data-delete');
    const row = currentRows.find((item) => String(item.id) === String(id));
    if (row?.payment_status === 'paid') {
      toast(state.tab === 'stock'
        ? 'This stock is already settled and cannot be deleted'
        : 'This gift is already settled and cannot be deleted', 'error');
      return;
    }
    const noun = state.tab === 'stock' ? 'stock' : 'gift';
    const ok = await confirmDialog(`Delete this ${noun}?`, {
      title: state.tab === 'stock' ? 'Delete stock' : 'Delete gift',
      danger: true,
    });
    if (!ok) return;
    try {
      await api(state.tab === 'stock' ? `/api/stocks/${id}` : `/api/gifts/${id}`, { method: 'DELETE' });
      toast(state.tab === 'stock' ? 'Stock deleted' : 'Gift deleted', 'success');
      if (state.tab === 'stock') await loadShapes();
      load();
    } catch (err) {
      toast(err.message, 'error');
    }
  });

  shapeFilter?.addEventListener('change', () => {
    state.shape_id = shapeFilter.value;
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

  paintChrome();
  const boot = state.tab === 'stock' ? loadShapes().catch((err) => toast(err.message, 'error')) : Promise.resolve();
  boot.finally(() => load());
}
