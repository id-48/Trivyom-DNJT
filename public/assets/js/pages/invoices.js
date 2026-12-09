import { api, baseUrl, escapeHtml, formatMoney, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pagination.js';
import { bindExpandRows } from '../ui/expandRow.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { emptyStateHtml } from '../ui/emptyState.js';

/* cache-bust: core.js migration 2026-12-09 */
const root = document.querySelector('[data-page="invoices"]');
if (root) {
  const listEl = root.querySelector('[data-invoice-list]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  const filters = root.querySelectorAll('[data-status-filter]');

  let state = { ...readPaginationFromUrl(), status: readPaginationFromUrl().status || '' };
  let addOpening = false;
  const itemCache = new Map();

  function statusBadge(status) {
    return status === 'paid'
      ? '<span class="badge badge--paid">Paid</span>'
      : '<span class="badge badge--unpaid">Unpaid</span>';
  }

  async function load() {
    writePaginationToUrl(state);
    listEl.innerHTML = '<div class="skeleton skeleton-row"></div>'.repeat(2);
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      if (state.status) qs.set('status', state.status);
      const res = await api(`/api/invoices?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} invoices`;

      itemCache.clear();
      if (!rows.length) {
        listEl.className = '';
        listEl.innerHTML = `<div class="card">${emptyStateHtml({
          icon: 'file-text',
          title: 'No invoices',
          text: 'Upload a PDF to create one.',
        })}</div>`;
        paginationEl.innerHTML = '';
      } else {
        listEl.className = 'expand-list';
        listEl.innerHTML = rows.map((inv) => renderInvoiceCard(inv)).join('');
        bindExpandRows(listEl);
        wireAmountInputs(listEl);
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
      }
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  /** Collapsed: Auction, Client, Bidcard, Receipts, Buyers premium, Charges, Surcharge */
  function renderInvoiceCard(inv) {
    const pdfUrl = `${baseUrl().replace(/\/$/, '')}/invoices/${inv.id}/pdf`;
    const items = inv.items || [];
    items.forEach((item) => itemCache.set(String(item.id), { ...item, invoice_id: inv.id }));

    const lotsHtml =
      items.length === 0
        ? '<p class="text-muted text-sm">No lots matched.</p>'
        : `<div class="variant-list">${items.map((item) => renderLotVariant(item, inv.id)).join('')}</div>`;

    return `<article class="expand-card" data-invoice-id="${inv.id}" data-on-expand aria-expanded="false">
      <div class="expand-card__summary">
        <div class="expand-card__main">
          <div class="expand-card__title-row">
            <h3 class="expand-card__heading">Auction #${escapeHtml(String(inv.auction_no))}</h3>
            ${statusBadge(inv.status)}
          </div>
          <p class="expand-card__sub">${escapeHtml(inv.client_name || '—')} · Bidcard ${escapeHtml(inv.bidcard_no || '—')} · ${items.length} lots</p>
          <div class="expand-card__grid">
            <div class="expand-card__field"><div class="label">Receipts</div><div class="money">${formatMoney(inv.receipts_total)}</div></div>
            <div class="expand-card__field"><div class="label">Buyers premium</div><div class="money">${formatMoney(inv.buyers_premium_total)}</div></div>
            <div class="expand-card__field"><div class="label">Charges</div><div class="money">${formatMoney(inv.charges_total)}</div></div>
            <div class="expand-card__field"><div class="label">Surcharge</div><div class="money">${formatMoney(inv.surcharge_total)}</div></div>
          </div>
        </div>
        <div class="expand-card__actions" data-no-expand>
          <a class="btn btn-outline" href="${pdfUrl}" target="_blank" rel="noopener" data-no-expand>PDF</a>
          <button type="button" class="btn btn-outline" data-edit-status="${inv.id}" data-no-expand>Edit</button>
          <button type="button" class="btn btn-danger" data-delete-invoice="${inv.id}" data-no-expand>Delete</button>
        </div>
      </div>
      <button type="button" class="btn btn-icon btn-outline expand-card__toggle" aria-label="Toggle lots" data-no-expand>
        <svg class="icon"><use href="#icon-chevron-down"></use></svg>
      </button>
      <div class="expand-card__body">
        <div class="expand-card__inner">
          <div class="expand-card__content">
            <p class="variant-list__label">Lots</p>
            ${lotsHtml}
          </div>
        </div>
      </div>
    </article>`;
  }

  /**
   * Expanded lot row (variant style):
   * Lot no, Title, Company, Certificate (IGI), Amount INR textfield, Payment, Edit icon
   * Notes as chips under product
   */
  function renderLotVariant(item, invoiceId) {
    const notes = item.notes
      ? `<div class="variant-lot__chips"><span class="chip">${escapeHtml(item.notes)}</span></div>`
      : '';
    const amountVal = item.company_price != null && item.company_price !== '' ? String(item.company_price) : '';
    const paid = item.payment_status === 'paid';
    return `<div class="variant-lot" data-item-id="${item.id}" data-invoice-id="${invoiceId}">
      <div class="variant-lot__main">
        <div class="variant-lot__head">
          <strong class="variant-lot__lot">Lot ${escapeHtml(String(item.lot_no))}</strong>
          ${statusBadge(paid ? 'paid' : 'unpaid')}
        </div>
        <div class="variant-lot__title">${escapeHtml(item.title || '—')}</div>
        <div class="variant-lot__meta">
          <span class="chip chip--truncate">${escapeHtml(item.company_name || '—')}</span>
          <span class="text-sm text-muted">IGI ${escapeHtml(item.certificate_number || '—')}</span>
        </div>
        ${notes}
      </div>
      <div class="variant-lot__side" data-no-expand>
        <label class="variant-lot__amount">
          <span class="label">Amount (INR)</span>
          <input class="input input--amount" type="text" inputmode="decimal" pattern="[0-9]*\\.?[0-9]*"
            data-amount-item="${item.id}" value="${escapeHtml(amountVal)}"
            ${paid ? 'disabled' : ''} placeholder="0.00" />
        </label>
        <button type="button" class="btn btn-icon btn-outline" data-edit-item="${item.id}" data-invoice-id="${invoiceId}" aria-label="Edit lot">
          <svg class="icon"><use href="#icon-pencil"></use></svg>
        </button>
      </div>
    </div>`;
  }

  function wireAmountInputs(scope) {
    scope.querySelectorAll('[data-amount-item]').forEach((input) => {
      let timer;
      const save = async () => {
        const id = input.getAttribute('data-amount-item');
        let raw = String(input.value || '').trim().replace(/[^0-9.]/g, '');
        // keep only first decimal point
        const parts = raw.split('.');
        raw = parts.length > 1 ? `${parts[0]}.${parts.slice(1).join('')}` : parts[0];
        input.value = raw;
        try {
          await api(`/api/invoice-items/${id}`, {
            method: 'PATCH',
            json: { company_price: raw === '' ? null : raw },
          });
          const cached = itemCache.get(String(id));
          if (cached) cached.company_price = raw === '' ? null : raw;
        } catch (err) {
          toast(err.message, 'error');
        }
      };
      input.addEventListener('input', () => {
        input.value = String(input.value || '').replace(/[^0-9.]/g, '');
      });
      input.addEventListener('change', save);
      input.addEventListener('blur', () => {
        clearTimeout(timer);
        timer = setTimeout(save, 50);
      });
    });
  }

  listEl.addEventListener('click', async (e) => {
    const editItem = e.target.closest('[data-edit-item]');
    const editStatus = e.target.closest('[data-edit-status]');
    const delInv = e.target.closest('[data-delete-invoice]');

    if (editItem) {
      e.preventDefault();
      await openItemEdit(editItem.getAttribute('data-edit-item'), editItem.getAttribute('data-invoice-id'));
    }
    if (editStatus) {
      await openStatusDialog(editStatus.getAttribute('data-edit-status'));
    }
    if (delInv) {
      const id = delInv.getAttribute('data-delete-invoice');
      const ok = await confirmDialog('Delete this invoice and its PDF?', { title: 'Delete invoice', danger: true });
      if (!ok) return;
      try {
        await api(`/api/invoices/${id}`, { method: 'DELETE' });
        toast('Invoice deleted', 'success');
        load();
      } catch (err) {
        toast(err.message, 'error');
      }
    }
  });

  async function openItemEdit(itemId, invoiceId) {
    let item = itemCache.get(String(itemId));
    if (!item) {
      const res = await api(`/api/invoices/${invoiceId}/items`);
      item = (res.data.items || []).find((i) => String(i.id) === String(itemId));
    }
    if (!item) return;

    const form = document.createElement('form');
    form.innerHTML = `
      <p class="text-sm text-muted" style="margin-bottom:12px">
        <strong>Lot ${escapeHtml(String(item.lot_no))}</strong> · ${escapeHtml(item.title || '—')}<br/>
        Company: ${escapeHtml(item.company_name || '—')} · IGI ${escapeHtml(item.certificate_number || '—')}
      </p>
      <div class="field"><label class="field__label">Amount (INR)</label>
        <input class="input" name="company_price" inputmode="decimal" value="${escapeHtml(item.company_price ?? '')}" /></div>
      <div class="field"><label class="field__label">Notes</label>
        <textarea class="textarea" name="notes" placeholder="Shown as chip under product">${escapeHtml(item.notes || '')}</textarea></div>
    `;

    await openDialog({
      title: `Edit lot ${item.lot_no}`,
      body: form,
      onConfirm: async () => {
        const fd = new FormData(form);
        let price = String(fd.get('company_price') || '').trim().replace(/[^0-9.]/g, '');
        const notes = String(fd.get('notes') || '').trim();
        await api(`/api/invoice-items/${itemId}`, {
          method: 'PATCH',
          json: { company_price: price === '' ? null : price, notes: notes || null },
        });
        toast('Lot updated', 'success');
        load();
      },
    });
  }

  async function openStatusDialog(invoiceId) {
    const form = document.createElement('form');
    form.innerHTML = `
      <div class="field">
        <label class="field__label" for="inv-status">Status</label>
        <select class="select" id="inv-status" name="status">
          <option value="unpaid">Unpaid</option>
          <option value="paid">Paid</option>
        </select>
      </div>
    `;
    await openDialog({
      title: 'Edit invoice status',
      body: form,
      onConfirm: async () => {
        await api(`/api/invoices/${invoiceId}/status`, { method: 'PATCH', json: { status: form.status.value } });
        toast('Status updated', 'success');
        load();
      },
    });
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-add]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (addOpening) return;
    addOpening = true;
    openAddInvoiceDialog()
      .catch((err) => {
        console.error(err);
        toast(err?.message || 'Could not open Add Invoice', 'error');
      })
      .finally(() => {
        addOpening = false;
      });
  });

  async function openAddInvoiceDialog() {
    const shell = document.createElement('div');
    shell.innerHTML = `
      <div class="field"><label class="field__label">Auction *</label><div data-auction-select></div></div>
      <div class="field">
        <label class="field__label">Invoice PDF *</label>
        <div class="dropzone" data-pdf-drop tabindex="0">
          <svg class="icon" style="margin:0 auto 8px;color:var(--ink-3)"><use href="#icon-upload"></use></svg>
          <div>Drop PDF or click to browse</div>
          <div class="dropzone__file" data-pdf-name hidden></div>
          <input type="file" accept=".pdf,application/pdf" hidden />
        </div>
      </div>
      <div data-parse-status hidden></div>
      <div data-preview hidden></div>
      <div data-client-fields hidden></div>
    `;

    let auctionSelect = null;
    let previewData = null;
    let dirty = false;
    let parsing = false;

    const drop = shell.querySelector('[data-pdf-drop]');
    const pdfInput = drop.querySelector('input[type="file"]');
    const pdfName = shell.querySelector('[data-pdf-name]');
    const parseStatus = shell.querySelector('[data-parse-status]');
    const previewEl = shell.querySelector('[data-preview]');
    const clientHost = shell.querySelector('[data-client-fields]');

    try {
      auctionSelect = createSearchSelect(shell.querySelector('[data-auction-select]'), {
        placeholder: 'Select auction…',
        fetchUrl: (q) => `/api/auctions/options?q=${encodeURIComponent(q)}`,
        mapRow: (row) => ({
          id: row.id,
          label: `Auction #${row.auction_no}`,
          meta: `${Number(row.total_lots).toLocaleString()} lots`,
        }),
      });
      auctionSelect.load('').catch(() => {});
    } catch (err) {
      shell.querySelector('[data-auction-select]').innerHTML =
        `<p class="text-danger">${escapeHtml(err.message || 'Could not load auctions')}</p>`;
    }

    async function runParse() {
      const auctionId = auctionSelect?.getValue?.();
      if (!auctionId) {
        toast('Select an auction first', 'warn');
        return;
      }
      if (!pdfInput.files?.[0] || parsing) return;
      parsing = true;
      parseStatus.hidden = false;
      parseStatus.innerHTML = `<div class="parse-loading"><span class="btn-spinner" aria-hidden="true"></span> Processing PDF…</div>`;
      previewEl.hidden = true;
      clientHost.hidden = true;
      previewData = null;

      const fd = new FormData();
      fd.append('auction_id', String(auctionId));
      fd.append('pdf', pdfInput.files[0]);
      try {
        const res = await api('/api/invoices/parse', { method: 'POST', body: fd });
        previewData = res.data;
        parseStatus.hidden = true;
        previewEl.hidden = false;
        previewEl.innerHTML = renderPreview(previewData);
        if (previewData.sale_no && auctionSelect) {
          try {
            const match = await api(`/api/auctions/options?q=${previewData.sale_no}`);
            const hit = (match.data || []).find((a) => String(a.auction_no) === String(previewData.sale_no));
            if (hit) auctionSelect.setValue(hit.id);
          } catch {
            /* ignore */
          }
        }
        clientHost.hidden = false;
        renderClientFields(clientHost, previewData);
        dirty = true;
      } catch (err) {
        parseStatus.innerHTML = `<p class="text-danger">${escapeHtml(err.message)}</p>`;
        toast(err.message, 'error');
      } finally {
        parsing = false;
      }
    }

    drop.addEventListener('click', () => pdfInput.click());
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
        const dt = new DataTransfer();
        dt.items.add(f);
        pdfInput.files = dt.files;
        pdfName.hidden = false;
        pdfName.textContent = f.name;
        dirty = true;
        runParse();
      }
    });
    pdfInput.addEventListener('change', () => {
      if (pdfInput.files?.[0]) {
        pdfName.hidden = false;
        pdfName.textContent = pdfInput.files[0].name;
        dirty = true;
        runParse();
      }
    });

    await openDialog({
      title: 'Add invoice',
      wide: true,
      body: shell,
      confirmLabel: 'Save invoice',
      dirty: () => dirty,
      onConfirm: async () => {
        if (parsing) {
          toast('Still processing PDF…', 'warn');
          throw new Error('validation');
        }
        if (!previewData) {
          toast('Upload a PDF to process first', 'warn');
          throw new Error('validation');
        }
        const auctionId = auctionSelect?.getValue?.();
        if (!auctionId) {
          toast('Select an auction', 'error');
          throw new Error('validation');
        }
        const clientForm = shell.querySelector('[data-client-form]');
        if (!clientForm) {
          toast('Client details missing — re-upload PDF', 'error');
          throw new Error('validation');
        }
        const fd = new FormData(clientForm);
        fd.append('auction_id', String(auctionId));
        fd.append('tmp_token', previewData.tmp_token || '');
        fd.append('pdf_name', pdfInput.files?.[0]?.name || 'invoice.pdf');
        if (pdfInput.files?.[0]) fd.append('pdf', pdfInput.files[0]);
        await api('/api/invoices', { method: 'POST', body: fd });
        toast('Invoice saved', 'success');
        load();
      },
    });
  }

  function renderPreview(data) {
    const warnings =
      data.warnings?.length > 0
        ? `<ul class="warnings-list">${data.warnings.map((w) => `<li>${escapeHtml(w)}</li>`).join('')}</ul>`
        : '';
    const lots = (data.lots_preview || [])
      .map(
        (lot) => `<tr>
        <td>${lot.lot_no}</td>
        <td>${escapeHtml(lot.title || '—')}</td>
        <td class="money">${formatMoney(lot.invoice_amount)}</td>
        <td>${escapeHtml(lot.company_name || '—')}</td>
        <td class="money">${formatMoneyInr(lot.company_price)}</td>
        <td>${lot.found ? '<span class="badge badge--paid">Matched</span>' : '<span class="badge badge--unpaid">Missing</span>'}</td>
      </tr>`
      )
      .join('');
    return `
      <p class="text-sm text-muted">Bidcard ${escapeHtml(data.bidcard_no || '')} · Settlement ${formatMoney(data.settlement_amount)}</p>
      ${warnings}
      <div class="table-wrap" style="margin-top:8px">
        <table class="data-table lot-mini-table">
          <thead><tr><th>Lot</th><th>Title</th><th>Invoice</th><th>Company</th><th>Price</th><th>DB</th></tr></thead>
          <tbody>${lots}</tbody>
        </table>
      </div>
    `;
  }

  function renderClientFields(mount, data) {
    mount.innerHTML = `
      <form data-client-form>
        <div class="field"><label class="field__label">Bidcard</label><input class="input" name="bidcard_no" value="${escapeHtml(data.bidcard_no || '')}" /></div>
        <div class="field"><label class="field__label">Client name</label><input class="input" name="client_name" value="${escapeHtml(data.client_name || '')}" /></div>
        <div class="field"><label class="field__label">Email</label><input class="input" name="client_email" type="email" value="${escapeHtml(data.client_email || '')}" /></div>
        <div class="field"><label class="field__label">Phone</label><input class="input" name="client_phone" value="${escapeHtml(data.client_phone || '')}" /></div>
        <div class="field"><label class="field__label">Address</label><textarea class="textarea" name="client_address">${escapeHtml(data.client_address || '')}</textarea></div>
      </form>
    `;
  }

  filters.forEach((btn) => {
    btn.addEventListener('click', () => {
      filters.forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');
      state.status = btn.dataset.statusFilter || '';
      state.page = 1;
      load();
    });
  });
  if (state.status) {
    filters.forEach((b) => b.classList.toggle('is-active', b.dataset.statusFilter === state.status));
  }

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
