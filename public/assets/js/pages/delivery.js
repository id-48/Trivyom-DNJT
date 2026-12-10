import { api, escapeHtml } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog } from '../ui/dialog.js';
import { renderPagination, readPaginationFromUrl, writePaginationToUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';
import { formatIst, stateChip, trackingUrl } from '../lotState.js';

const root = document.querySelector('[data-page="delivery"]');
if (root) {
  const tableBody = root.querySelector('[data-table-body]');
  const paginationEl = root.querySelector('[data-pagination]');
  const dateInput = root.querySelector('[data-date]');
  const tabBtns = root.querySelectorAll('[data-tab]');

  let state = {
    ...readPaginationFromUrl(),
    tab: new URL(window.location.href).searchParams.get('tab') || 'ready',
    date: new URL(window.location.href).searchParams.get('date') || '',
  };

  tabBtns.forEach((btn) => {
    btn.classList.toggle('is-active', btn.getAttribute('data-tab') === state.tab);
  });
  if (state.date && dateInput) dateInput.value = state.date;

  async function load() {
    const u = new URL(window.location.href);
    u.searchParams.set('page', String(state.page));
    u.searchParams.set('per_page', String(state.per_page));
    u.searchParams.set('tab', state.tab);
    if (state.date) u.searchParams.set('date', state.date);
    else u.searchParams.delete('date');
    window.history.replaceState({}, '', u);

    tableBody.innerHTML = `<tr><td colspan="8"><div class="skeleton skeleton-row"></div></td></tr>`;
    try {
      const qs = new URLSearchParams({
        page: String(state.page),
        per_page: String(state.per_page),
        tab: state.tab,
      });
      if (state.date) qs.set('date', state.date);
      const res = await api(`/api/delivery?${qs}`);
      const rows = res.data || [];
      const meta = res.meta || {};
      const countEl = document.querySelector('[data-count]');
      if (countEl) countEl.textContent = `${(meta.total || 0).toLocaleString()} lots`;

      if (!rows.length) {
        tableBody.innerHTML = `<tr><td colspan="8">${emptyStateHtml({
          icon: 'truck',
          title: 'No delivery lots',
          text: 'Lots marked Ready for ship will appear here.',
        })}</td></tr>`;
      } else {
        tableBody.innerHTML = rows
          .map((row) => {
            const url = row.tracking_url || trackingUrl(row.tracking_carrier, row.tracking_number);
            const trackHtml =
              url && row.tracking_number
                ? `<a href="${escapeHtml(url)}" target="_blank" rel="noopener">${escapeHtml(row.tracking_carrier || '')} ${escapeHtml(row.tracking_number)}</a>`
                : '—';
            const canDispatch = row.fulfillment_state === 'ready_for_ship';
            return `<tr>
              <td data-label="Lot"><strong>${escapeHtml(String(row.lot_no))}</strong>
                <div class="text-sm text-muted">${escapeHtml(row.title || '')}</div></td>
              <td data-label="Auction">#${escapeHtml(String(row.auction_no))} · ${escapeHtml(row.bidcard_no || '')}</td>
              <td data-label="Client">${escapeHtml(row.client_name || '—')}</td>
              <td data-label="Company"><span class="chip chip--truncate">${escapeHtml(row.company_name || '—')}</span></td>
              <td data-label="State">${stateChip(row.fulfillment_state)}</td>
              <td data-label="Tracking">${trackHtml}</td>
              <td data-label="Dispatched">${formatIst(row.dispatched_at)}</td>
              <td data-label="">
                ${
                  canDispatch
                    ? `<button type="button" class="btn btn-outline" data-dispatch="${row.id}">Dispatch</button>`
                    : ''
                }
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

  async function openDispatch(itemId) {
    const form = document.createElement('form');
    form.innerHTML = `
      <div class="field">
        <label class="field__label">Carrier *</label>
        <select class="select" name="tracking_carrier" required>
          <option value="">Select…</option>
          <option value="UPS">UPS</option>
          <option value="USPS">USPS</option>
        </select>
      </div>
      <div class="field">
        <label class="field__label">Tracking number *</label>
        <input class="input" name="tracking_number" required autocomplete="off" placeholder="Enter tracking number" />
      </div>
    `;
    await openDialog({
      title: 'Mark Dispatched',
      body: form,
      confirmLabel: 'Save',
      onConfirm: async () => {
        const fd = new FormData(form);
        const carrier = String(fd.get('tracking_carrier') || '').trim();
        const tracking = String(fd.get('tracking_number') || '').trim();
        if (!carrier || !tracking) {
          toast('Carrier and tracking number required', 'error');
          throw new Error('validation');
        }
        await api(`/api/invoice-items/${itemId}`, {
          method: 'PATCH',
          json: {
            fulfillment_state: 'dispatched',
            tracking_carrier: carrier,
            tracking_number: tracking,
          },
        });
        toast('Marked dispatched', 'success');
        load();
      },
    });
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      state.tab = btn.getAttribute('data-tab') || 'ready';
      state.page = 1;
      tabBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
      load();
    });
  });

  dateInput?.addEventListener('change', () => {
    state.date = dateInput.value || '';
    state.page = 1;
    load();
  });

  tableBody.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-dispatch]');
    if (!btn) return;
    openDispatch(btn.getAttribute('data-dispatch'));
  });

  load();
}
