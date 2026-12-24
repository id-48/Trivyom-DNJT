import { api, escapeHtml, formatMoney } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDateFilterSheet } from '../ui/dateFilterSheet.js';
import { DATE_PRESETS } from '../ui/dateRange.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';

const root = document.querySelector('[data-page="receipts"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const searchInput = root.querySelector('[data-search]');
  const filterBtn = document.querySelector('[data-dash-filter]');
  const rangeLabel = document.querySelector('[data-dash-range-label]');
  const countEl = document.querySelector('[data-count]');
  const totalEl = document.querySelector('[data-receipts-total]');

  const url = new URL(window.location.href);
  let state = readPaginationFromUrl();
  let filter = {
    preset: url.searchParams.get('preset') || 'all',
    from: url.searchParams.get('from') || '',
    to: url.searchParams.get('to') || '',
  };

  function labelFor() {
    if (!filter.preset || filter.preset === 'all') return 'All time';
    if (filter.preset === 'custom' && filter.from && filter.to) {
      return `${filter.from} → ${filter.to}`;
    }
    const hit = DATE_PRESETS.find((p) => p.id === filter.preset);
    return hit ? hit.label : 'Filtered';
  }

  function invoiceDate(value) {
    if (!value) return '—';
    const raw = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
      const d = new Date(`${raw}T00:00:00+05:30`);
      if (!Number.isNaN(d.getTime())) {
        return d.toLocaleDateString('en-IN', {
          timeZone: 'Asia/Kolkata',
          year: 'numeric',
          month: 'short',
          day: 'numeric',
        });
      }
    }
    return raw;
  }

  function syncUrl() {
    writePaginationToUrl(state);
    const u = new URL(window.location.href);
    if (!filter.preset || filter.preset === 'all') {
      u.searchParams.delete('preset');
      u.searchParams.delete('from');
      u.searchParams.delete('to');
    } else {
      u.searchParams.set('preset', filter.preset);
      if (filter.from) u.searchParams.set('from', filter.from);
      else u.searchParams.delete('from');
      if (filter.to) u.searchParams.set('to', filter.to);
      else u.searchParams.delete('to');
    }
    window.history.replaceState({}, '', u);
    if (rangeLabel) rangeLabel.textContent = labelFor();
  }

  async function load() {
    syncUrl();
    tableBody.innerHTML = `<tr><td colspan="11"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        q: state.q || '',
      });
      if (filter.preset && filter.preset !== 'all') qs.set('preset', filter.preset);
      if (filter.from) qs.set('from', filter.from);
      if (filter.to) qs.set('to', filter.to);
      const res = await api(`/api/dashboard/receipts?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const total = meta.total || 0;
      const start = (state.page - 1) * state.per_page;
      if (countEl) {
        countEl.textContent = `${total.toLocaleString()} paid invoice${total === 1 ? '' : 's'}`;
      }
      if (totalEl) totalEl.textContent = formatMoney(meta.receipts_total);

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="11">${emptyStateHtml({
          icon: 'file-text',
          title: 'No receipts',
          text: 'Paid invoices will show here with auction, client, and receipt amounts.',
        })}</td></tr>`;
      } else {
        tableBody.innerHTML = rows
          .map((row, index) => `<tr>
              <td data-label="No">${start + index + 1}</td>
              <td data-label="Auction no">#${escapeHtml(String(row.auction_no || '—'))}</td>
              <td data-label="Client name">
                <strong>${escapeHtml(row.client_name || '—')}</strong>
                ${row.bidcard_no ? `<div class="text-sm text-muted">Bidcard ${escapeHtml(row.bidcard_no)}</div>` : ''}
              </td>
              <td data-label="Invoice date">${escapeHtml(invoiceDate(row.invoice_date || row.auction_date))}</td>
              <td data-label="Invoice no">${escapeHtml(row.hibid_invoice_no || '—')}</td>
              <td data-label="Lot total" class="money">${formatMoney(row.lot_total)}</td>
              <td data-label="Buyers premium" class="money">${formatMoney(row.buyers_premium_total)}</td>
              <td data-label="Charges" class="money">${formatMoney(row.charges_total)}</td>
              <td data-label="Surcharge" class="money">${formatMoney(row.surcharge_total)}</td>
              <td data-label="Customer balance" class="money">${formatMoney(row.customer_balance)}</td>
              <td data-label="Receipts" class="money">${formatMoney(row.receipts_total)}</td>
            </tr>`)
          .join('');
      }

      renderPagination(paginationEl, {
        page: meta.page || state.page,
        perPage: meta.per_page || state.per_page,
        total,
        pages: meta.pages || 1,
        onChange: (next) => {
          state = { ...state, ...next };
          load();
        },
      });
    } catch (err) {
      toast(err.message, 'error');
      tableBody.innerHTML = `<tr><td colspan="11"><p class="text-danger">${escapeHtml(err.message)}</p></td></tr>`;
    }
  }

  filterBtn?.addEventListener('click', async () => {
    const picked = await openDateFilterSheet({
      mode: 'presets',
      title: 'Filter by invoice date',
      preset: filter.preset === 'all' ? 'today' : filter.preset,
      from: filter.from,
      to: filter.to,
    });
    if (!picked) return;
    filter = {
      preset: picked.preset,
      from: picked.from || '',
      to: picked.to || '',
    };
    state = { ...state, page: 1 };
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

  load();
}
