import { api, baseUrl, escapeHtml, formatMoney, formatMoneyInr } from '../api.js';
import { toast } from '../ui/toast.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pagination.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="invoices"]');
if (root) {
  const listEl = root.querySelector('[data-invoice-list]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  const filters = root.querySelectorAll('[data-status-filter]');

  let state = { ...readPaginationFromUrl(), status: readPaginationFromUrl().status || '' };
  let addOpening = false;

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

      if (!rows.length) {
        listEl.className = '';
        listEl.innerHTML = `<div class="card">${emptyStateHtml({
          icon: 'file-text',
          title: 'No invoices',
          text: 'Upload a PDF to create one.',
        })}</div>`;
        paginationEl.innerHTML = '';
      } else {
        listEl.className = 'invoice-list';
        listEl.innerHTML = rows.map((inv) => renderInvoiceBlock(inv)).join('');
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

  function renderInvoiceBlock(inv) {
    const pdfUrl = `${baseUrl().replace(/\/$/, '')}/invoices/${inv.id}/pdf`;
    const items = inv.items || [];
    const rows =
      items.length === 0
        ? `<tr><td colspan="8"><p class="text-muted" style="padding:12px">No line items.</p></td></tr>`
        : items.map((item) => renderItemRow(item)).join('');

    return `<article class="invoice-block" data-invoice-id="${inv.id}">
      <header class="invoice-block__head">
        <div class="invoice-block__meta">
          <span><strong>Auction</strong> #${escapeHtml(String(inv.auction_no))}</span>
          <span><strong>Client</strong> ${escapeHtml(inv.client_name || '—')}</span>
          <span><strong>Bidcard</strong> ${escapeHtml(inv.bidcard_no || '—')}</span>
          <span class="money"><strong>Receipts</strong> ${formatMoney(inv.receipts_total)}</span>
          ${statusBadge(inv.status)}
        </div>
        <div class="invoice-block__actions">
          <a class="btn btn-outline" href="${pdfUrl}" target="_blank" rel="noopener">PDF</a>
          <button type="button" class="btn btn-outline" data-edit-status="${inv.id}">Status</button>
          <button type="button" class="btn btn-danger" data-delete-invoice="${inv.id}">Delete</button>
        </div>
      </header>
      <div class="table-wrap">
        <table class="data-table data-table--responsive">
          <thead>
            <tr>
              <th>Lot</th>
              <th>Title / Description</th>
              <th>Invoice</th>
              <th>Company</th>
              <th>Certificate</th>
              <th>Price</th>
              <th>Payment</th>
              <th></th>
            </tr>
          </thead>
          <tbody>${rows}</tbody>
        </table>
      </div>
      <footer class="invoice-block__footer">
        <span>Lot total <span class="money">${formatMoney(inv.lot_total)}</span></span>
        <span>Buyers premium <span class="money">${formatMoney(inv.buyers_premium_total)}</span></span>
        <span>Charges <span class="money">${formatMoney(inv.charges_total)}</span></span>
        <span>Surcharge <span class="money">${formatMoney(inv.surcharge_total)}</span></span>
        <span>Balance <span class="money">${formatMoney(inv.customer_balance)}</span></span>
      </footer>
    </article>`;
  }

  function renderItemRow(item) {
    const pay = statusBadge(item.payment_status === 'paid' ? 'paid' : 'unpaid');
    const notes = item.notes
      ? `<div class="invoice-block__notes"><span class="chip">${escapeHtml(item.notes)}</span></div>`
      : '';
    return `<tr data-item-id="${item.id}">
      <td data-label="Lot">${escapeHtml(String(item.lot_no))}</td>
      <td data-label="Title / Description">
        <div class="invoice-block__product">
          <strong>${escapeHtml(item.title || '—')}</strong>
          <div class="lot-desc">${escapeHtml(item.description || '')}</div>
          ${notes}
        </div>
      </td>
      <td data-label="Invoice" class="money">${formatMoney(item.invoice_amount)}</td>
      <td data-label="Company"><span class="chip chip--truncate">${escapeHtml(item.company_name || '—')}</span></td>
      <td data-label="Certificate">${escapeHtml(item.certificate_number || '—')}</td>
      <td data-label="Price" class="money">${formatMoneyInr(item.company_price)}</td>
      <td data-label="Payment">${pay}</td>
      <td data-label="">
        <button type="button" class="btn btn-outline" data-edit-item="${item.id}" data-invoice-id="${item.invoice_id}">Edit</button>
      </td>
    </tr>`;
  }

  listEl.addEventListener('click', async (e) => {
    const editItem = e.target.closest('[data-edit-item]');
    const editStatus = e.target.closest('[data-edit-status]');
    const delInv = e.target.closest('[data-delete-invoice]');

    if (editItem) {
      const itemId = editItem.getAttribute('data-edit-item');
      const invoiceId = editItem.getAttribute('data-invoice-id');
      await openItemEdit(itemId, invoiceId);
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
    const res = await api(`/api/invoices/${invoiceId}/items`);
    const item = (res.data.items || []).find((i) => String(i.id) === String(itemId));
    if (!item) return;

    const form = document.createElement('form');
    form.innerHTML = `
      <div class="field"><label class="field__label">Company</label><div data-co-select></div></div>
      <div class="field"><label class="field__label">Certificate Number</label>
        <input class="input" name="certificate_number" value="${escapeHtml(item.certificate_number || '')}" /></div>
      <div class="field"><label class="field__label">Price (INR)</label>
        <input class="input" name="company_price" inputmode="decimal" value="${escapeHtml(item.company_price ?? '')}" /></div>
      <div class="field"><label class="field__label">Payment status</label>
        <select class="select" name="payment_status">
          <option value="unpaid"${item.payment_status === 'unpaid' ? ' selected' : ''}>Unpaid</option>
          <option value="paid"${item.payment_status === 'paid' ? ' selected' : ''}>Paid</option>
        </select></div>
      <div class="field"><label class="field__label">Notes</label>
        <textarea class="textarea" name="notes">${escapeHtml(item.notes || '')}</textarea></div>
    `;
    const select = createSearchSelect(form.querySelector('[data-co-select]'), {
      placeholder: 'Company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: row.name }),
      options: item.company_id
        ? [{ id: item.company_id, label: item.company_name || `Company #${item.company_id}` }]
        : [],
      value: item.company_id || null,
    });
    select.load('').catch(() => {});

    await openDialog({
      title: `Edit lot ${item.lot_no}`,
      body: form,
      onConfirm: async () => {
        const fd = new FormData(form);
        const payload = Object.fromEntries(fd.entries());
        const cid = select.getValue();
        payload.company_id = cid || null;
        await api(`/api/invoice-items/${itemId}`, { method: 'PATCH', json: payload });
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
            /* ignore match errors */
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
