import { api, baseUrl, escapeHtml, formatMoney, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog, confirmDialog } from '../ui/dialog.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pager.js';
import { bindExpandRows } from '../ui/expandRow.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { emptyStateHtml } from '../ui/emptyState.js';
import { normalizeState, stateChip, stateMeta, stateSelectOptions } from '../lotState.js';
import { startBarcodeScanner } from '../ui/barcodeScan.js';

/* cache-bust: ordered default + html5 scanner 2026-12-10 */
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
      if (countEl) {
        const auctions = meta.total || 0;
        const invoices = meta.invoice_total != null ? meta.invoice_total : rows.length;
        countEl.textContent = `${Number(auctions).toLocaleString()} auctions · ${Number(invoices).toLocaleString()} invoices`;
      }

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
        listEl.className = 'expand-list auction-group-list';
        listEl.innerHTML = renderAuctionGroups(rows);
        bindAuctionGroups(listEl);
        bindExpandRows(listEl);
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

  function groupInvoicesByAuction(rows) {
    /** @type {Map<string, typeof rows>} */
    const map = new Map();
    for (const inv of rows) {
      const key = String(inv.auction_no ?? '');
      if (!map.has(key)) map.set(key, []);
      map.get(key).push(inv);
    }
    return [...map.entries()];
  }

  function renderAuctionGroups(rows) {
    return groupInvoicesByAuction(rows)
      .map(([auctionNo, invoices]) => {
        const paid = invoices.filter((i) => i.status === 'paid').length;
        const unpaid = invoices.length - paid;
        const lotCount = invoices.reduce((n, inv) => n + ((inv.items || []).length), 0);
        const unpaidClients = invoices
          .filter((inv) => inv.status !== 'paid')
          .map(
            (inv) =>
              `<span class="auction-group__client-unpaid"><span class="auction-group__client-name">${escapeHtml(
                inv.client_name || '—'
              )}</span><span class="badge badge--unpaid">Unpaid</span></span>`
          )
          .join('');
        const needsAmount = invoices.some((inv) =>
          (inv.items || []).some((item) => lotNeedsAmount(item))
        );
        const addAmountTag = needsAmount
          ? '<span class="chip auction-group__add-amount">Add amount</span>'
          : '';
        return `<section class="auction-group" data-auction-group aria-expanded="false">
          <header class="auction-group__head" data-auction-toggle>
            <div class="auction-group__main">
              <h3 class="auction-group__title">Auction #${escapeHtml(auctionNo)}</h3>
              <p class="auction-group__meta">${invoices.length} invoice${invoices.length === 1 ? '' : 's'} · ${lotCount} lots${
                paid ? ` · ${paid} paid` : ''
              }${unpaid ? ` · ${unpaid} unpaid` : ''}</p>
            </div>
            <div class="auction-group__end">
              <div class="auction-group__tags">
                ${unpaidClients}
                ${addAmountTag}
              </div>
              <button type="button" class="btn btn-icon btn-outline auction-group__toggle" aria-label="Toggle invoices" data-no-expand>
                <svg class="icon icon--sm"><use href="#icon-chevron-down"></use></svg>
              </button>
            </div>
          </header>
          <div class="auction-group__body">
            <div class="auction-group__invoices">
              ${invoices.map((inv) => renderInvoiceCard(inv)).join('')}
            </div>
          </div>
        </section>`;
      })
      .join('');
  }

  function bindAuctionGroups(rootEl) {
    rootEl.querySelectorAll('[data-auction-group]').forEach((group) => {
      if (group.dataset.groupBound) return;
      group.dataset.groupBound = '1';
      const head = group.querySelector('[data-auction-toggle]');
      const flip = (e) => {
        if (e?.target?.closest?.('a, button, input, select, textarea, [data-no-expand]')) {
          if (!e.target.closest('.auction-group__toggle')) return;
        }
        const open = group.classList.toggle('is-open');
        group.setAttribute('aria-expanded', open ? 'true' : 'false');
      };
      head?.addEventListener('click', flip);
    });
  }

  /** Invoice card inside an auction group */
  function renderInvoiceCard(inv) {
    const pdfUrl = `${baseUrl().replace(/\/$/, '')}/invoices/${inv.id}/pdf`;
    const items = inv.items || [];
    items.forEach((item) => itemCache.set(String(item.id), { ...item, invoice_id: inv.id }));

    const lotsHtml =
      items.length === 0
        ? '<p class="text-muted text-sm">No lots matched.</p>'
        : `<div class="variant-list">${items.map((item) => renderLotVariant(item, inv.id)).join('')}</div>`;

    const isUnpaid = inv.status !== 'paid';
    const receiptsLabel = isUnpaid ? 'Settlement' : 'Receipts';
    const receiptsValue = isUnpaid ? inv.settlement_amount : inv.receipts_total;
    const settlementChip =
      isUnpaid && inv.settlement_amount != null && String(inv.settlement_amount) !== ''
        ? `<span class="chip chip--money" title="Settlement Amount">${formatMoney(inv.settlement_amount)}</span>`
        : '';

    return `<article class="expand-card" data-invoice-id="${inv.id}" data-on-expand aria-expanded="false">
      <div class="expand-card__summary">
        <div class="expand-card__main">
          <div class="expand-card__title-row">
            <h3 class="expand-card__heading">${escapeHtml(inv.client_name || '—')}</h3>
            ${settlementChip}
            ${statusBadge(inv.status)}
          </div>
          <p class="expand-card__sub">Bidcard ${escapeHtml(inv.bidcard_no || '—')} · ${items.length} lots</p>
          <div class="expand-card__grid">
            <div class="expand-card__field"><div class="label">${receiptsLabel}</div><div class="money">${formatMoney(receiptsValue)}</div></div>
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
        <svg class="icon icon--sm"><use href="#icon-chevron-down"></use></svg>
      </button>
      <div class="expand-card__body">
        <div class="expand-card__inner">
          <div class="expand-card__content">
            <div class="variant-list__head">
              <p class="variant-list__label">Lots</p>
              ${
                items.length
                  ? `<button type="button" class="btn btn-icon btn-outline btn-icon--sm" data-master-edit="${inv.id}" data-no-expand aria-label="Edit all lots">
                      <svg class="icon"><use href="#icon-pencil"></use></svg>
                    </button>`
                  : ''
              }
            </div>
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
  function isGiftItem(item) {
    return (
      item?.auction_lot_id == null ||
      item?.auction_lot_id === '' ||
      String(item?.title || '') === 'Gift' ||
      Number(item?.lot_no) >= 900000
    );
  }

  function lotHeading(item) {
    return isGiftItem(item) ? 'Gift' : `Lot ${String(item.lot_no)}`;
  }

  /** Buy and later states keep the entered company amount visible. */
  function keepsBuyAmount(state) {
    const s = normalizeState(state);
    return s === 'buy' || s === 'ready_for_ship' || s === 'dispatched';
  }

  function amountNumber(item) {
    const n = Number(item?.company_price);
    return Number.isFinite(n) ? n : 0;
  }

  /** Add amount tag stays while the lot is still Ordered, Sent to Office, or Office Received. */
  function lotNeedsAmount(item) {
    const s = normalizeState(item?.fulfillment_state);
    return s === 'ordered' || s === 'sent_to_office' || s === 'office_received';
  }

  function renderLotVariant(item, invoiceId) {
    const notes = item.notes
      ? `<span class="chip variant-lot__note">${escapeHtml(item.notes)}</span>`
      : '';
    const paid = item.payment_status === 'paid';
    const cert = item.certificate_number
      ? `<span class="chip chip--cert">${escapeHtml(item.certificate_number)}</span>`
      : '';
    const fulfillment = normalizeState(item.fulfillment_state);
    const showAmount = keepsBuyAmount(fulfillment) || amountNumber(item) > 0;
    const gift = isGiftItem(item);
    const lotLabel = lotHeading(item);
    const amountDisplay = showAmount
      ? `<span class="variant-lot__amount money" aria-label="Amount">${escapeHtml(
          formatMoneyInr(amountNumber(item))
        )}</span>`
      : '';
    return `<div class="variant-lot" data-item-id="${item.id}" data-invoice-id="${invoiceId}" data-state="${fulfillment}">
      <div class="variant-lot__start">
        <strong class="variant-lot__lot">${escapeHtml(lotLabel)}</strong>
        <span class="variant-lot__title">${escapeHtml(gift ? 'Gift diamond' : item.title || '—')}</span>
        <span class="chip chip--company">${escapeHtml(item.company_name || '—')}</span>
        ${cert}
        ${notes}
        ${amountDisplay}
      </div>
      <div class="variant-lot__end" data-no-expand>
        ${stateChip(fulfillment)}
        ${statusBadge(paid ? 'paid' : 'unpaid')}
        <button type="button" class="btn btn-icon btn-outline btn-icon--sm" data-edit-item="${item.id}" data-invoice-id="${invoiceId}" aria-label="Edit lot">
          <svg class="icon"><use href="#icon-pencil"></use></svg>
        </button>
        <button type="button" class="btn btn-icon btn-danger-soft btn-icon--sm" data-delete-item="${item.id}" data-lot-no="${escapeHtml(String(item.lot_no))}" aria-label="Delete lot">
          <svg class="icon"><use href="#icon-trash"></use></svg>
        </button>
      </div>
    </div>`;
  }

  function buyAmountInput(buyBlock) {
    return buyBlock?.querySelector('input[name="company_price"], input[data-buy-price]');
  }

  function wireStateSelect(rootEl) {
    const wrap = rootEl.querySelector('[data-state-select]');
    if (!wrap) return;
    const select = wrap.querySelector('select');
    const dot = wrap.querySelector('[data-state-dot]');
    const buyBlock = rootEl.querySelector('[data-buy-amount]');
    let prev = normalizeState(select?.value || 'ordered');
    const sync = (fromChange = false) => {
      const next = normalizeState(select?.value || 'ordered');
      const meta = stateMeta(next);
      if (dot) dot.style.background = meta.color;
      if (buyBlock) {
        buyBlock.hidden = !keepsBuyAmount(next);
        const input = buyAmountInput(buyBlock);
        if (input) {
          input.readOnly = false;
          input.disabled = false;
          // Switching into Buy from an earlier state starts at 0; later states keep saved amount
          if (fromChange && next === 'buy' && !keepsBuyAmount(prev)) {
            input.value = '0';
          }
        }
      }
      prev = next;
    };
    select?.addEventListener('change', () => sync(true));
    sync(false);
  }

  function stateFieldHtml(selected, { buyAmount = '0' } = {}) {
    const cur = stateMeta(selected || 'ordered');
    const isBuy = keepsBuyAmount(selected);
    const amount = buyAmount === '' || buyAmount == null ? '0' : String(buyAmount);
    const buyField = `<div class="field" data-buy-amount ${isBuy ? '' : 'hidden'}>
        <label class="field__label">Amount</label>
        <input class="input" name="company_price" data-buy-price type="text" inputmode="decimal"
          autocomplete="off" value="${escapeHtml(isBuy ? amount : '0')}" placeholder="0"
          aria-label="Buy amount" />
      </div>`;
    return `<div class="field">
      <label class="field__label">State</label>
      <div class="state-select" data-state-select>
        <span class="state-chip__dot" data-state-dot style="background:${cur.color}"></span>
        <select class="select" name="fulfillment_state">${stateSelectOptions(selected || 'ordered')}</select>
      </div>
    </div>${buyField}`;
  }

  /** Buy amount: blank → 0 (never invoice price-base). */
  function parseBuyAmount(raw) {
    const cleaned = String(raw ?? '')
      .trim()
      .replace(/[^0-9.]/g, '');
    if (cleaned === '' || cleaned === '.') return '0';
    const parts = cleaned.split('.');
    return parts.length > 1 ? `${parts[0]}.${parts.slice(1).join('')}` : parts[0];
  }

  function assertDispatchAllowed(fulfillment, item) {
    if (fulfillment !== 'dispatched') return true;
    const hasTrack = String(item?.tracking_number || '').trim() !== '';
    if (hasTrack) return true;
    toast('Courier / tracking Delivery tab se set karo', 'warn');
    return false;
  }

  function wireAmountInputs(scope) {
    scope.querySelectorAll('[data-amount-item]').forEach((input) => {
      if (input.dataset.amountWired === '1') return;
      input.dataset.amountWired = '1';
      input.readOnly = false;
      input.disabled = false;
      let timer;
      const save = async () => {
        const id = input.getAttribute('data-amount-item');
        const raw = parseBuyAmount(input.value);
        input.value = raw;
        try {
          await api(`/api/invoice-items/${id}`, {
            method: 'PATCH',
            json: { company_price: raw },
          });
          const cached = itemCache.get(String(id));
          if (cached) cached.company_price = raw;
        } catch (err) {
          toast(err.message, 'error');
        }
      };
      // Expand-row clicks must not steal focus from Buy amount
      input.addEventListener('pointerdown', (e) => e.stopPropagation());
      input.addEventListener('click', (e) => e.stopPropagation());
      input.addEventListener('input', () => {
        input.value = String(input.value || '').replace(/[^0-9.]/g, '');
      });
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          clearTimeout(timer);
          save();
          input.blur();
        }
      });
      input.addEventListener('change', save);
      input.addEventListener('blur', () => {
        clearTimeout(timer);
        timer = setTimeout(save, 50);
      });
    });
  }

  listEl.addEventListener('click', async (e) => {
    const masterEdit = e.target.closest('[data-master-edit]');
    const editItem = e.target.closest('[data-edit-item]');
    const deleteItem = e.target.closest('[data-delete-item]');
    const editStatus = e.target.closest('[data-edit-status]');
    const delInv = e.target.closest('[data-delete-invoice]');

    if (masterEdit) {
      e.preventDefault();
      e.stopPropagation();
      await openMasterEdit(masterEdit.getAttribute('data-master-edit'));
      return;
    }
    if (deleteItem) {
      e.preventDefault();
      e.stopPropagation();
      const id = deleteItem.getAttribute('data-delete-item');
      const lotNo = deleteItem.getAttribute('data-lot-no') || '';
      const ok = await confirmDialog(`Delete lot ${lotNo} from this invoice?`, {
        title: 'Delete lot',
        danger: true,
      });
      if (!ok) return;
      try {
        await api(`/api/invoice-items/${id}`, { method: 'DELETE' });
        toast('Lot deleted', 'success');
        load();
      } catch (err) {
        toast(err.message, 'error');
      }
      return;
    }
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

  async function openMasterEdit(invoiceId) {
    let items = [...itemCache.values()].filter((i) => String(i.invoice_id) === String(invoiceId));
    if (!items.length) {
      const res = await api(`/api/invoices/${invoiceId}/items`);
      items = (res.data.items || []).map((i) => ({ ...i, invoice_id: invoiceId }));
      items.forEach((i) => itemCache.set(String(i.id), i));
    }
    items = items.slice().sort((a, b) => Number(a.lot_no) - Number(b.lot_no));
    if (!items.length) {
      toast('No lots to edit', 'warn');
      return;
    }

    const shell = document.createElement('div');
    shell.className = 'master-edit';
    shell.innerHTML = items
      .map((item) => {
        const fulfillment = normalizeState(item.fulfillment_state);
        // Already Buy → show saved user amount; otherwise Buy field starts at 0 (not invoice price)
        const buyAmount =
          keepsBuyAmount(fulfillment) &&
          item.company_price !== null &&
          item.company_price !== undefined &&
          String(item.company_price) !== ''
            ? String(item.company_price)
            : '0';
        const paid = item.payment_status === 'paid';
        return `<article class="master-edit__card" data-master-card data-item-id="${item.id}">
          <header class="master-edit__card-head">
            <strong>${escapeHtml(lotHeading(item))}</strong>
            <span class="text-sm text-muted">${escapeHtml(isGiftItem(item) ? 'Gift diamond' : item.title || '—')}${
              item.certificate_number ? ` · ${escapeHtml(item.certificate_number)}` : ''
            }</span>
          </header>
          <div class="field">
            <label class="field__label">Company</label>
            <div data-company-select></div>
          </div>
          ${stateFieldHtml(fulfillment, { buyAmount })}
          <div class="field">
            <label class="field__label">Payment</label>
            <select class="select" name="payment_status">
              <option value="unpaid" ${paid ? '' : 'selected'}>Unpaid</option>
              <option value="paid" ${paid ? 'selected' : ''}>Paid</option>
            </select>
          </div>
          <div class="field">
            <label class="field__label">Notes</label>
            <textarea class="textarea" name="notes" placeholder="Shown as chip under product">${escapeHtml(
              item.notes || ''
            )}</textarea>
          </div>
        </article>`;
      })
      .join('');

    /** @type {Map<string, ReturnType<typeof createSearchSelect>>} */
    const companySelects = new Map();
    shell.querySelectorAll('[data-master-card]').forEach((card) => {
      const id = card.getAttribute('data-item-id');
      const item = items.find((i) => String(i.id) === String(id));
      const mount = card.querySelector('[data-company-select]');
      const ss = createSearchSelect(mount, {
        placeholder: 'Select company…',
        fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
        mapRow: (row) => ({ id: row.id, label: row.name }),
      });
      if (item?.company_id && item?.company_name) {
        ss.setOptions([{ id: item.company_id, label: item.company_name }]);
        ss.setValue(item.company_id);
      }
      ss.load('').catch(() => {});
      companySelects.set(String(id), ss);
      wireStateSelect(card);
    });

    searchInput?.blur?.();

    await openDialog({
      title: 'Edit all lots',
      body: shell,
      wide: true,
      confirmLabel: 'Save all',
      loadingLabel: 'Saving…',
      dirty: () => true,
      onConfirm: async () => {
        const cards = [...shell.querySelectorAll('[data-master-card]')];
        for (const card of cards) {
          const id = card.getAttribute('data-item-id');
          const item = items.find((i) => String(i.id) === String(id));
          const fulfillment_state = normalizeState(
            String(card.querySelector('[name="fulfillment_state"]')?.value || 'ordered')
          );
          if (!assertDispatchAllowed(fulfillment_state, item)) {
            throw new Error('validation');
          }
          const notes = String(card.querySelector('[name="notes"]')?.value || '').trim();
          const payment_status = String(card.querySelector('[name="payment_status"]')?.value || 'unpaid');
          const payload = {
            company_id: companySelects.get(String(id))?.getValue() || null,
            notes: notes === '' ? null : notes,
            fulfillment_state,
            payment_status,
          };
          if (keepsBuyAmount(fulfillment_state)) {
            payload.company_price = parseBuyAmount(
              card.querySelector('[name="company_price"]')?.value
            );
          }
          await api(`/api/invoice-items/${id}`, { method: 'PATCH', json: payload });
        }
        toast('All lots updated', 'success');
        load();
      },
    });
  }

  function buyAmountForItem(item) {
    const fulfillment = normalizeState(item.fulfillment_state || 'ordered');
    if (
      keepsBuyAmount(fulfillment) &&
      item.company_price !== null &&
      item.company_price !== undefined &&
      String(item.company_price) !== ''
    ) {
      return String(item.company_price);
    }
    return '0';
  }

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
        <strong>${escapeHtml(lotHeading(item))}</strong> · ${escapeHtml(isGiftItem(item) ? 'Gift diamond' : item.title || '—')}
        ${item.certificate_number ? ` · ${escapeHtml(item.certificate_number)}` : ''}
      </p>
      <div class="field">
        <label class="field__label">Company</label>
        <div data-company-select></div>
      </div>
      ${stateFieldHtml(item.fulfillment_state || 'ordered', {
        buyAmount: buyAmountForItem(item),
      })}
      <div class="field"><label class="field__label">Notes</label>
        <textarea class="textarea" name="notes" placeholder="Shown as chip under product">${escapeHtml(item.notes || '')}</textarea></div>
    `;

    const companySelect = createSearchSelect(form.querySelector('[data-company-select]'), {
      placeholder: 'Select company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: row.name }),
    });

    if (item.company_id && item.company_name) {
      companySelect.setOptions([{ id: item.company_id, label: item.company_name }]);
      companySelect.setValue(item.company_id);
    }
    companySelect.load('').catch(() => {});
    wireStateSelect(form);

    // Keep keyboard closed until user taps a field
    searchInput?.blur?.();
    form.querySelectorAll('input, textarea, select').forEach((el) => {
      if (el instanceof HTMLElement) el.setAttribute('data-no-autofocus', '1');
    });

    await openDialog({
      title: `Edit ${lotHeading(item)}`,
      body: form,
      onConfirm: async () => {
        const fd = new FormData(form);
        const notes = String(fd.get('notes') || '').trim();
        const companyId = companySelect.getValue();
        const fulfillment_state = normalizeState(String(fd.get('fulfillment_state') || 'ordered'));
        if (!assertDispatchAllowed(fulfillment_state, item)) {
          throw new Error('validation');
        }
        const payload = {
          company_id: companyId || null,
          notes: notes === '' ? null : notes,
          fulfillment_state,
        };
        if (keepsBuyAmount(fulfillment_state)) {
          payload.company_price = parseBuyAmount(fd.get('company_price'));
        }
        await api(`/api/invoice-items/${itemId}`, {
          method: 'PATCH',
          json: payload,
        });
        toast('Lot updated', 'success');
        load();
      },
    });
  }

  async function openStateOnlyDialog(item) {
    const form = document.createElement('form');
    form.innerHTML = `
      <p class="text-sm text-muted" style="margin-bottom:12px">
        <strong>Lot ${escapeHtml(String(item.lot_no))}</strong> · ${escapeHtml(item.title || '—')}<br/>
        Cert ${escapeHtml(item.certificate_number || '—')} · Auction #${escapeHtml(String(item.auction_no || ''))}
      </p>
      ${stateFieldHtml(item.fulfillment_state || 'ordered', {
        buyAmount: buyAmountForItem(item),
      })}
    `;
    wireStateSelect(form);
    await openDialog({
      title: 'Update state',
      body: form,
      confirmLabel: 'Update',
      onConfirm: async () => {
        const fd = new FormData(form);
        const fulfillment_state = normalizeState(String(fd.get('fulfillment_state') || 'ordered'));
        if (!assertDispatchAllowed(fulfillment_state, item)) {
          throw new Error('validation');
        }
        const payload = { fulfillment_state };
        if (keepsBuyAmount(fulfillment_state)) {
          payload.company_price = parseBuyAmount(fd.get('company_price'));
        }
        await api(`/api/invoice-items/${item.id}`, {
          method: 'PATCH',
          json: payload,
        });
        toast('State updated', 'success');
        load();
      },
    });
  }

  async function openBarcodeScanner() {
    const shell = document.createElement('div');
    shell.innerHTML = `
      <p class="text-sm text-muted" style="margin-bottom:12px">Camera se barcode scan karo, ya number type karo.</p>
      <div class="barcode-scan" data-scan-mount>
        <p class="text-sm text-muted" data-scan-hint>Opening camera…</p>
      </div>
      <div class="field" style="margin-top:12px">
        <label class="field__label">Certificate number</label>
        <input class="input" data-cert-input inputmode="numeric" autocomplete="off" placeholder="Enter or scan certificate" />
      </div>
    `;

    const mount = shell.querySelector('[data-scan-mount]');
    const hint = shell.querySelector('[data-scan-hint]');
    const certInput = shell.querySelector('[data-cert-input]');
    /** @type {{ stop: () => Promise<void> } | null} */
    let session = null;
    /** @type {object|null} */
    let foundItem = null;

    const stopCamera = async () => {
      if (session) {
        await session.stop().catch(() => {});
        session = null;
      }
    };

    const lookup = async (raw) => {
      const cert = String(raw || '').trim();
      if (!cert) {
        toast('Certificate required', 'warn');
        throw new Error('validation');
      }
      try {
        const res = await api(`/api/invoice-items/by-certificate?certificate=${encodeURIComponent(cert)}`);
        return res.data;
      } catch (err) {
        toast(err.message || 'Invoice mein aesa koi lot nahi hai', 'error');
        throw new Error('validation');
      }
    };

    try {
      session = await startBarcodeScanner(mount, (code) => {
        certInput.value = code;
        const note = mount.querySelector('[data-scan-hint]') || hint;
        if (note) note.textContent = `Scanned: ${code}`;
      });
    } catch (err) {
      mount.innerHTML = `<p class="text-sm text-muted">${escapeHtml(
        err?.message || 'Camera open nahi hui'
      )}. Neeche number type kar sakte ho. Camera permission allow karo.</p>`;
    }

    try {
      const result = await openDialog({
        title: 'Scan barcode',
        body: shell,
        confirmLabel: 'Find lot',
        dirty: () => false,
        onConfirm: async () => {
          foundItem = await lookup(certInput.value);
        },
      });
      if ((result === 'confirm' || result === 'force') && foundItem) {
        await openStateOnlyDialog(foundItem);
      }
    } finally {
      await stopCamera();
    }
  }

  async function openStatusDialog(invoiceId) {
    const cached = [...itemCache.values()].find((i) => String(i.invoice_id) === String(invoiceId));
    // Prefer invoice row from DOM card if present
    const card = listEl.querySelector(`[data-invoice-id="${invoiceId}"]`);
    const currentPaid = card?.querySelector('.badge--paid') != null;
    const form = document.createElement('form');
    form.innerHTML = `
      <p class="text-sm text-muted" style="margin-bottom:12px">
        Mark <strong>Paid</strong> to move Settlement Amount into Receipts (Dashboard Total receipts).
      </p>
      <div class="field">
        <label class="field__label" for="inv-status">Status</label>
        <select class="select" id="inv-status" name="status">
          <option value="unpaid" ${currentPaid ? '' : 'selected'}>Unpaid</option>
          <option value="paid" ${currentPaid ? 'selected' : ''}>Paid</option>
        </select>
      </div>
    `;
    void cached;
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
    const scanBtn = e.target.closest('[data-barcode]');
    if (scanBtn) {
      e.preventDefault();
      e.stopPropagation();
      openBarcodeScanner().catch((err) => {
        if (err?.message && err.message !== 'validation') {
          toast(err.message || 'Scanner failed', 'error');
        }
      });
      return;
    }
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
    `;

    let auctionSelect = null;
    let previewData = null;
    let dirty = false;
    let parsing = false;

    const drop = shell.querySelector('[data-pdf-drop]');
    const pdfInput = drop.querySelector('input[type="file"]');
    const pdfName = shell.querySelector('[data-pdf-name]');
    const parseStatus = shell.querySelector('[data-parse-status]');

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
      previewData = null;

      const fd = new FormData();
      fd.append('auction_id', String(auctionId));
      fd.append('pdf', pdfInput.files[0]);
      try {
        const res = await api('/api/invoices/parse', { method: 'POST', body: fd });
        previewData = res.data;
        if (previewData.sale_no && auctionSelect) {
          try {
            const match = await api(`/api/auctions/options?q=${previewData.sale_no}`);
            const hit = (match.data || []).find((a) => String(a.auction_no) === String(previewData.sale_no));
            if (hit) auctionSelect.setValue(hit.id);
          } catch {
            /* ignore */
          }
        }
        parseStatus.hidden = false;
        parseStatus.innerHTML = `<p class="text-sm text-success">PDF ready. Click Save invoice.</p>`;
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
        const fd = new FormData();
        fd.append('auction_id', String(auctionId));
        fd.append('tmp_token', previewData.tmp_token || '');
        fd.append('pdf_name', pdfInput.files?.[0]?.name || 'invoice.pdf');
        fd.append('bidcard_no', previewData.bidcard_no || '');
        fd.append('client_name', previewData.client_name || '');
        fd.append('client_email', previewData.client_email || '');
        fd.append('client_phone', previewData.client_phone || '');
        fd.append('client_address', previewData.client_address || '');
        if (pdfInput.files?.[0]) fd.append('pdf', pdfInput.files[0]);
        const saved = await api('/api/invoices', { method: 'POST', body: fd });
        toast(saved?.data?.replaced ? 'Invoice replaced with updated data' : 'Invoice saved', 'success');
        load();
      },
    });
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
