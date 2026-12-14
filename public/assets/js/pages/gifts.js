import { api, escapeHtml, formatDate, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog } from '../ui/dialog.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="gifts"]');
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
      const res = await api(`/api/gifts?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} gifts`;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="6">${emptyStateHtml({
          icon: 'gift',
          title: 'No gifts',
          text: 'Add a gift linked to an auction client and company.',
        })}</td></tr>`;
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
      toast(err.message, 'error');
    }
  }

  async function openAddGift() {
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
          <input class="input" name="amount" inputmode="decimal" autocomplete="off" placeholder="0.00" />
        </div>
        <div class="field">
          <label class="field__label">Notes</label>
          <textarea class="textarea" name="notes" placeholder="Optional notes"></textarea>
        </div>
      </form>
    `;
    const form = wrap.querySelector('form');
    const amountInput = form.querySelector('[name="amount"]');
    amountInput.addEventListener('input', () => {
      amountInput.value = String(amountInput.value || '').replace(/[^0-9.]/g, '');
    });

    let selectedClient = null;

    const auctionSelect = createSearchSelect(wrap.querySelector('[data-auction-select]'), {
      placeholder: 'Select auction…',
      fetchUrl: (q) => `/api/auctions/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: `Auction #${row.auction_no}` }),
      onChange: () => {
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
      mapRow: (row) => ({
        id: row.id,
        label: `${row.client_name}${row.bidcard_no ? ` · Bidcard ${row.bidcard_no}` : ''}`,
        meta: row.bidcard_no ? `Bidcard ${row.bidcard_no}` : '',
        client_name: row.client_name,
        bidcard_no: row.bidcard_no,
      }),
      onChange: (opt) => {
        selectedClient = opt;
      },
    });

    const companySelect = createSearchSelect(wrap.querySelector('[data-company-select]'), {
      placeholder: 'Select company…',
      fetchUrl: (q) => `/api/companies/options?q=${encodeURIComponent(q)}`,
      mapRow: (row) => ({ id: row.id, label: row.name }),
    });

    auctionSelect.load('').catch(() => {});
    companySelect.load('').catch(() => {});

    await openDialog({
      title: 'Add Gift',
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

        await api('/api/gifts', {
          method: 'POST',
          json: {
            auction_id: Number(auctionId),
            invoice_id: Number(clientOpt.id),
            client_name: clientOpt.client_name || String(clientOpt.label || '').split(' · ')[0],
            bidcard_no: clientOpt.bidcard_no || null,
            company_id: Number(companyId),
            amount,
            notes: notes || null,
          },
        });
        toast('Gift saved — invoice me diamond entry add ho gayi', 'success');
        load();
      },
    });
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-add]');
    if (!btn) return;
    e.preventDefault();
    openAddGift().catch((err) => {
      if (err?.message && err.message !== 'validation') toast(err.message, 'error');
    });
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
