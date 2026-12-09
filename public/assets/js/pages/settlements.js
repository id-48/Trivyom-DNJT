import { api, escapeHtml, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pagination.js';
import { openDialog } from '../ui/dialog.js';
import { emptyStateHtml } from '../ui/emptyState.js';

/* cache-bust: core.js migration 2026-12-09 */
const root = document.querySelector('[data-page="settlements"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');

  let state = readPaginationFromUrl();

  async function load() {
    writePaginationToUrl(state);
    tableBody.innerHTML = `<tr><td colspan="5"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      const res = await api(`/api/settlements/companies?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} companies`;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="5">${emptyStateHtml({
          icon: 'wallet',
          title: 'No companies',
          text: 'Add companies and set INR amounts on invoice lots.',
        })}</td></tr>`;
      } else {
        tableBody.innerHTML = rows
          .map(
            (row) => `<tr class="settlement-row" data-company-id="${row.id}">
            <td data-label="Company"><span class="chip">${escapeHtml(row.name)}</span></td>
            <td data-label="Total" class="money">${formatMoneyInr(row.total_amount)}</td>
            <td data-label="Paid" class="money text-success">${formatMoneyInr(row.paid_amount)}</td>
            <td data-label="Pending" class="money ${parseFloat(row.pending_amount) > 0 ? 'text-warn' : ''}">${formatMoneyInr(row.pending_amount)}</td>
            <td data-label="">
              <button type="button" class="btn btn-outline" data-settle="${row.id}">Settle</button>
            </td>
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

  async function openSettleDialog(companyId, companyName) {
    const body = document.createElement('div');
    body.innerHTML = `
      <p class="text-muted text-sm" style="margin-bottom:16px">Company: <strong>${escapeHtml(companyName)}</strong></p>
      <div class="field">
        <label class="field__label" for="bill-no">Bill No *</label>
        <input class="input" id="bill-no" data-bill-no placeholder="Enter bill number" autocomplete="off" />
      </div>
      <div class="field">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
          <label class="field__label" style="margin:0">Lots</label>
          <button type="button" class="btn btn-ghost text-sm" data-select-all>Select all</button>
        </div>
        <input class="input" data-lot-search placeholder="Search lot no…" style="margin-bottom:8px" autocomplete="off" />
        <div class="check-list" data-lot-list><div class="skeleton skeleton-row"></div></div>
        <p class="field__hint" style="margin-top:12px">Selected total: <strong data-selected-total>₹0.00</strong></p>
      </div>
    `;

    let itemsData = [];
    const selectedItems = new Set();

    async function fetchLots(q = '') {
      const list = body.querySelector('[data-lot-list]');
      list.innerHTML = '<div class="skeleton skeleton-row"></div>';
      try {
        const qs = new URLSearchParams();
        if (q) qs.set('q', q);
        const res = await api(`/api/settlements/companies/${companyId}/items?${qs}`);
        itemsData = res.data || [];
        // keep selection only for still-visible ids
        const ids = new Set(itemsData.map((i) => String(i.id)));
        [...selectedItems].forEach((id) => {
          if (!ids.has(id)) selectedItems.delete(id);
        });
        renderLotList();
      } catch (err) {
        list.innerHTML = `<p class="text-danger">${escapeHtml(err.message)}</p>`;
      }
    }

    function updateTotal() {
      let sum = 0;
      itemsData.forEach((item) => {
        if (selectedItems.has(String(item.id))) {
          sum += parseFloat(item.company_price) || 0;
        }
      });
      body.querySelector('[data-selected-total]').textContent = formatMoneyInr(sum);
    }

    function renderLotList() {
      const list = body.querySelector('[data-lot-list]');
      if (!itemsData.length) {
        list.innerHTML = '<div class="search-select__empty">No unpaid lots</div>';
        updateTotal();
        return;
      }
      list.innerHTML = itemsData
        .map(
          (item) => `<label class="check-list__item">
          <input type="checkbox" value="${item.id}" ${selectedItems.has(String(item.id)) ? 'checked' : ''} />
          <span>
            <strong>Lot ${escapeHtml(String(item.lot_no))}</strong> · ${escapeHtml(item.title || '')}<br />
            <span class="text-sm text-muted">Auction #${escapeHtml(String(item.auction_no))} · Bidcard ${escapeHtml(item.bidcard_no || '')}</span><br />
            <span class="money">${formatMoneyInr(item.company_price)}</span>
          </span>
        </label>`
        )
        .join('');
      list.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener('change', () => {
          if (cb.checked) selectedItems.add(cb.value);
          else selectedItems.delete(cb.value);
          updateTotal();
        });
      });
      updateTotal();
    }

    let searchDebounce;
    body.querySelector('[data-lot-search]')?.addEventListener('input', (e) => {
      clearTimeout(searchDebounce);
      searchDebounce = setTimeout(() => fetchLots(e.target.value.trim()), 250);
    });

    body.querySelector('[data-select-all]')?.addEventListener('click', () => {
      itemsData.forEach((item) => selectedItems.add(String(item.id)));
      renderLotList();
    });

    await fetchLots('');

    await openDialog({
      title: 'Record settlement',
      body,
      confirmLabel: 'Mark paid',
      onConfirm: async () => {
        const billNo = body.querySelector('[data-bill-no]')?.value?.trim() || '';
        if (!billNo) {
          toast('Enter bill number', 'error');
          throw new Error('validation');
        }
        if (!selectedItems.size) {
          toast('Select at least one lot', 'error');
          throw new Error('validation');
        }
        await api('/api/settlements', {
          method: 'POST',
          json: {
            company_id: Number(companyId),
            bill_no: billNo,
            item_ids: [...selectedItems].map((id) => parseInt(id, 10)),
          },
        });
        toast('Settlement recorded', 'success');
        load();
      },
    });
  }

  tableBody.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-settle]');
    const row = e.target.closest('tr[data-company-id]');
    if (btn || (row && !e.target.closest('button'))) {
      const targetRow = row || e.target.closest('tr');
      if (!targetRow) return;
      const id = targetRow.getAttribute('data-company-id');
      const name = targetRow.querySelector('.chip')?.textContent?.trim() || '';
      openSettleDialog(id, name);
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
