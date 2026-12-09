import { api, baseUrl, escapeHtml, formatMoney } from '../api.js';
import { toast } from '../ui/toast.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pagination.js';
import { bindExpandRows } from '../ui/expandRow.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="invoices"]');
if (root) {
  const listEl = root.querySelector('[data-invoice-list]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  // Button lives in page header (outside [data-page])
  const addBtn = document.querySelector('[data-add]');
  const filters = root.querySelectorAll('[data-status-filter]');

  let state = { ...readPaginationFromUrl(), status: readPaginationFromUrl().status || '' };
  const loadedItems = new Map();

  function statusBadge(status) {
    return status === 'paid'
      ? '<span class="badge badge--paid">Paid</span>'
      : '<span class="badge badge--unpaid">Unpaid</span>';
  }

  async function load() {
    writePaginationToUrl(state);
    listEl.innerHTML = '<div class="skeleton skeleton-row"></div>'.repeat(3);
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
        listEl.className = 'expand-list';
        listEl.innerHTML = rows.map((inv) => renderInvoiceCard(inv)).join('');
        bindExpandRows(listEl);
        listEl.querySelectorAll('.expand-card').forEach((card) => {
          card.addEventListener('expand:open', () => {
            const id = card.dataset.invoiceId;
            loadInvoiceItems(id, card);
          });
        });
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

  function renderInvoiceCard(inv) {
    return `<article class="expand-card" data-invoice-id="${inv.id}" data-on-expand aria-expanded="false">
      <div class="expand-card__summary">
        <div class="expand-card__main">
          <div class="expand-card__grid">
            <div class="expand-card__field"><div class="label">Auction</div><div>#${escapeHtml(String(inv.auction_no))}</div></div>
            <div class="expand-card__field"><div class="label">Client</div><div>${escapeHtml(inv.client_name)}</div></div>
            <div class="expand-card__field"><div class="label">Receipts</div><div class="money">${formatMoney(inv.receipts_total)}</div></div>
            <div class="expand-card__field"><div class="label">Status</div><div>${statusBadge(inv.status)}</div></div>
          </div>
        </div>
        <div class="expand-card__actions" data-no-expand>
          <button type="button" class="btn btn-icon btn-ghost" data-edit-status="${inv.id}" aria-label="Edit status">
            <svg class="icon"><use href="#icon-pencil"></use></svg>
          </button>
          <button type="button" class="btn btn-icon btn-danger-soft" data-delete-invoice="${inv.id}" aria-label="Delete">
            <svg class="icon"><use href="#icon-trash"></use></svg>
          </button>
        </div>
      </div>
      <button type="button" class="btn btn-icon btn-outline expand-card__toggle expand-card__chevron" aria-label="Toggle details" data-no-expand>
        <svg class="icon expand-card__chevron"><use href="#icon-chevron-down"></use></svg>
      </button>
      <div class="expand-card__body">
        <div class="expand-card__inner">
          <div class="expand-card__content" data-items-host>
            <div class="skeleton skeleton-row"></div>
          </div>
        </div>
      </div>
    </article>`;
  }

  async function loadInvoiceItems(invoiceId, card) {
    const key = String(invoiceId);
    if (loadedItems.has(key)) return;
    const host = card.querySelector('[data-items-host]');
    try {
      const res = await api(`/api/invoices/${invoiceId}/items`);
      loadedItems.set(key, res.data);
      host.innerHTML = renderItemsPanel(res.data);
      wireItemActions(host, invoiceId);
    } catch (err) {
      host.innerHTML = `<p class="text-danger">${escapeHtml(err.message)}</p>`;
    }
  }

  function renderItemsPanel(data) {
    const inv = data.invoice;
    const items = data.items || [];
    const pdfUrl = `${baseUrl().replace(/\/$/, '')}/invoices/${inv.id}/pdf`;

    const rows =
      items.length === 0
        ? '<p class="text-muted">No line items.</p>'
        : `<div class="table-wrap"><table class="data-table data-table--responsive lot-items-table">
        <thead><tr>
          <th>Lot</th><th>Title</th><th>Description</th><th>Invoice</th><th>Company</th><th>Cert</th><th>Price</th><th>Payment</th><th></th>
        </tr></thead>
        <tbody>${items.map((item) => renderItemRow(item)).join('')}</tbody>
      </table></div>`;

    return `
      ${rows}
      <dl class="invoice-footer-totals">
        <div><dt>Lot total</dt><dd class="money">${formatMoney(inv.lot_total)}</dd></div>
        <div><dt>Buyers premium</dt><dd class="money">${formatMoney(inv.buyers_premium_total)}</dd></div>
        <div><dt>Charges</dt><dd class="money">${formatMoney(inv.charges_total)}</dd></div>
        <div><dt>Receipts</dt><dd class="money">${formatMoney(inv.receipts_total)}</dd></div>
        <div><dt>Surcharge</dt><dd class="money">${formatMoney(inv.surcharge_total)}</dd></div>
        <div><dt>Balance</dt><dd class="money">${formatMoney(inv.customer_balance)}</dd></div>
      </dl>
      <a class="btn btn-outline" style="margin-top:12px" href="${pdfUrl}" target="_blank" rel="noopener" data-no-expand>View PDF</a>
    `;
  }

  function renderItemRow(item) {
    const pay =
      item.payment_status === 'paid'
        ? '<span class="badge badge--paid">Paid</span>'
        : '<span class="badge badge--unpaid">Unpaid</span>';
    const notes = item.notes ? `<div class="chip" style="margin-top:6px">${escapeHtml(item.notes)}</div>` : '';
    return `<tr data-item-id="${item.id}">
      <td data-label="Lot">${escapeHtml(String(item.lot_no))}</td>
      <td data-label="Title">${escapeHtml(item.title || '—')}</td>
      <td data-label="Description">
        <div class="lot-desc" data-desc>${escapeHtml(item.description || '—')}</div>
        ${item.description && item.description.length > 80 ? '<button type="button" class="btn btn-ghost text-sm" data-more-desc data-no-expand>more</button>' : ''}
      </td>
      <td data-label="Invoice" class="money">${formatMoney(item.invoice_amount)}</td>
      <td data-label="Company">
        <span class="chip chip--truncate">${escapeHtml(item.company_name || '—')}</span>
        <button type="button" class="btn btn-ghost text-sm" data-change-company="${item.id}" data-no-expand>Change</button>
      </td>
      <td data-label="Cert">${escapeHtml(item.certificate_number || '—')}</td>
      <td data-label="Price" class="money">${formatMoney(item.company_price)}</td>
      <td data-label="Payment">${pay}</td>
      <td data-label="">
        <button type="button" class="btn btn-icon btn-ghost" data-edit-item="${item.id}" data-no-expand aria-label="Edit lot">
          <svg class="icon"><use href="#icon-pencil"></use></svg>
        </button>
      </td>
    </tr>${notes ? `<tr><td colspan="9">${notes}</td></tr>` : ''}`;
  }

  function wireItemActions(host, invoiceId) {
    host.querySelectorAll('[data-more-desc]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const desc = btn.previousElementSibling;
        desc?.classList.toggle('is-expanded');
        btn.textContent = desc?.classList.contains('is-expanded') ? 'less' : 'more';
      });
    });

    host.querySelectorAll('[data-edit-item]').forEach((btn) => {
      btn.addEventListener('click', () => openItemEdit(btn.getAttribute('data-edit-item'), invoiceId, host));
    });

    host.querySelectorAll('[data-change-company]').forEach((btn) => {
      btn.addEventListener('click', () => openCompanyQuickChange(btn.getAttribute('data-change-company'), invoiceId, host));
    });
  }

  async function openCompanyQuickChange(itemId, invoiceId, host) {
    const body = document.createElement('div');
    body.innerHTML = '<div data-co-select></div>';
    let select = createSearchSelect(body.querySelector('[data-co-select]'), {
      placeholder: 'Select company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: row.name }),
    });
    await select.load('');
    await openDialog({
      title: 'Change company',
      body,
      onConfirm: async () => {
        const companyId = select.getValue();
        if (!companyId) {
          toast('Select a company', 'error');
          throw new Error('validation');
        }
        await api(`/api/invoice-items/${itemId}`, { method: 'PATCH', json: { company_id: companyId } });
        toast('Company updated', 'success');
        loadedItems.delete(String(invoiceId));
        const card = root.querySelector(`[data-invoice-id="${invoiceId}"]`);
        if (card) loadInvoiceItems(invoiceId, card);
        else load();
      },
    });
  }

  async function openItemEdit(itemId, invoiceId, host) {
    const res = await api(`/api/invoices/${invoiceId}/items`);
    const item = (res.data.items || []).find((i) => String(i.id) === String(itemId));
    if (!item) return;

    const form = document.createElement('form');
    form.innerHTML = `
      <div class="field"><label class="field__label">Certificate</label>
        <input class="input" name="certificate_number" value="${escapeHtml(item.certificate_number || '')}" /></div>
      <div class="field"><label class="field__label">Company price</label>
        <input class="input" name="company_price" inputmode="decimal" value="${escapeHtml(item.company_price ?? '')}" /></div>
      <div class="field"><label class="field__label">Payment status</label>
        <select class="select" name="payment_status">
          <option value="unpaid"${item.payment_status === 'unpaid' ? ' selected' : ''}>Unpaid</option>
          <option value="paid"${item.payment_status === 'paid' ? ' selected' : ''}>Paid</option>
        </select></div>
      <div class="field"><label class="field__label">Notes</label>
        <textarea class="textarea" name="notes">${escapeHtml(item.notes || '')}</textarea></div>
      <div class="field"><label class="field__label">Company</label><div data-co-select></div></div>
    `;
    const select = createSearchSelect(form.querySelector('[data-co-select]'), {
      placeholder: 'Company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: row.name }),
    });
    if (item.company_id) await select.load('');

    await openDialog({
      title: `Edit lot ${item.lot_no}`,
      body: form,
      onConfirm: async () => {
        const fd = new FormData(form);
        const payload = Object.fromEntries(fd.entries());
        const cid = select.getValue();
        if (cid) payload.company_id = cid;
        await api(`/api/invoice-items/${itemId}`, { method: 'PATCH', json: payload });
        toast('Lot updated', 'success');
        loadedItems.delete(String(invoiceId));
        const card = root.querySelector(`[data-invoice-id="${invoiceId}"]`);
        const innerHost = card?.querySelector('[data-items-host]');
        if (innerHost) {
          loadedItems.delete(String(invoiceId));
          await loadInvoiceItems(invoiceId, card);
        }
      },
    });
  }

  listEl.addEventListener('click', async (e) => {
    const editStatus = e.target.closest('[data-edit-status]');
    const delInv = e.target.closest('[data-delete-invoice]');
    if (editStatus) {
      const id = editStatus.getAttribute('data-edit-status');
      await openStatusDialog(id);
    }
    if (delInv) {
      const id = delInv.getAttribute('data-delete-invoice');
      const ok = await confirmDialog('Delete this invoice and its PDF?', { title: 'Delete invoice', danger: true });
      if (!ok) return;
      try {
        await api(`/api/invoices/${id}`, { method: 'DELETE' });
        toast('Invoice deleted', 'success');
        loadedItems.delete(id);
        load();
      } catch (err) {
        toast(err.message, 'error');
      }
    }
  });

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
        const status = form.status.value;
        await api(`/api/invoices/${invoiceId}/status`, { method: 'PATCH', json: { status } });
        toast('Status updated', 'success');
        load();
      },
    });
  }

  addBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    openAddInvoiceDialog().catch((err) => {
      if (err?.message && err.message !== 'validation') toast(err.message, 'error');
    });
  });

  async function openAddInvoiceDialog() {
    const shell = document.createElement('div');
    shell.innerHTML = `
      <div class="steps">
        <div class="steps__item is-active" data-step-ind="1"></div>
        <div class="steps__item" data-step-ind="2"></div>
      </div>
      <div data-step="1">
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
        <button type="button" class="btn btn-outline" data-read-pdf>Read PDF</button>
        <div data-preview hidden></div>
      </div>
      <div data-step="2" hidden>
        <div data-client-fields></div>
        <button type="button" class="btn btn-ghost text-sm" data-back-step>← Back</button>
      </div>
    `;

    const auctionSelect = createSearchSelect(shell.querySelector('[data-auction-select]'), {
      placeholder: 'Select auction…',
      fetchUrl: (q) => `/api/auctions/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({
        id: row.id,
        label: `Auction #${row.auction_no}`,
        meta: `${Number(row.total_lots).toLocaleString()} lots`,
      }),
    });
    // Prefetch in background — do not block dialog open
    auctionSelect.load('').catch(() => {});

    const drop = shell.querySelector('[data-pdf-drop]');
    const pdfInput = drop.querySelector('input[type="file"]');
    const pdfName = shell.querySelector('[data-pdf-name]');
    drop.addEventListener('click', () => pdfInput.click());
    pdfInput.addEventListener('change', () => {
      if (pdfInput.files?.[0]) {
        pdfName.hidden = false;
        pdfName.textContent = pdfInput.files[0].name;
      }
    });

    let previewData = null;
    let dirty = false;

    shell.querySelector('[data-read-pdf]')?.addEventListener('click', async () => {
      const auctionId = auctionSelect.getValue();
      if (!auctionId || !pdfInput.files?.[0]) {
        toast('Select auction and PDF first', 'warn');
        return;
      }
      const fd = new FormData();
      fd.append('auction_id', String(auctionId));
      fd.append('pdf', pdfInput.files[0]);
      try {
        const res = await api('/api/invoices/parse', { method: 'POST', body: fd });
        previewData = res.data;
        const prev = shell.querySelector('[data-preview]');
        prev.hidden = false;
        prev.innerHTML = renderPreview(previewData);
        if (previewData.sale_no) {
          const match = await api(`/api/auctions/options?q=${previewData.sale_no}`);
          const hit = (match.data || []).find((a) => String(a.auction_no) === String(previewData.sale_no));
          if (hit) auctionSelect.setValue(hit.id);
        }
        showStep(2);
        renderClientFields(shell.querySelector('[data-client-fields]'), previewData);
        dirty = true;
      } catch (err) {
        toast(err.message, 'error');
      }
    });

    function showStep(n) {
      shell.querySelector('[data-step="1"]').hidden = n !== 1;
      shell.querySelector('[data-step="2"]').hidden = n !== 2;
      shell.querySelectorAll('[data-step-ind]').forEach((el, i) => {
        el.classList.toggle('is-active', i + 1 === n);
        el.classList.toggle('is-done', i + 1 < n);
      });
    }

    shell.querySelector('[data-back-step]')?.addEventListener('click', () => showStep(1));

    await openDialog({
      title: 'Add invoice',
      wide: true,
      body: shell,
      confirmLabel: 'Save invoice',
      dirty: () => dirty,
      onConfirm: async () => {
        if (!previewData) {
          toast('Read the PDF first', 'warn');
          throw new Error('validation');
        }
        const auctionId = auctionSelect.getValue();
        const clientForm = shell.querySelector('[data-client-form]');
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
        <td>${lot.found ? '<span class="badge badge--paid">Found</span>' : '<span class="badge badge--unpaid">Missing</span>'}</td>
      </tr>`
      )
      .join('');
    return `
      <p class="text-sm text-muted">Bidcard ${escapeHtml(data.bidcard_no || '')} · Settlement ${formatMoney(data.settlement_amount)}</p>
      ${warnings}
      <table class="lot-mini-table preview-lots-table"><thead><tr><th>Lot</th><th>Title</th><th>Amount</th><th>Company</th><th>DB</th></tr></thead><tbody>${lots}</tbody></table>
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