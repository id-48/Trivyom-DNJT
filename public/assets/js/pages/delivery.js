import { api, escapeHtml } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDialog } from '../ui/dialog.js';
import { openDateFilterSheet } from '../ui/dateFilterSheet.js';
import { renderPagination, readPaginationFromUrl } from '../ui/pager.js';
import { emptyStateHtml } from '../ui/emptyState.js';
import { formatIst, stateChip, trackingUrl } from '../lotState.js';

const root = document.querySelector('[data-page="delivery"]');
if (root) {
  const listEl = root.querySelector('[data-delivery-list]');
  const paginationEl = root.querySelector('[data-pagination]');
  const tabBtns = root.querySelectorAll('[data-tab]');
  const filterBtn = document.querySelector('[data-date-filter]');
  const filterLabel = document.querySelector('[data-filter-label]');

  let state = {
    ...readPaginationFromUrl(),
    tab: new URL(window.location.href).searchParams.get('tab') || 'ready',
    date: new URL(window.location.href).searchParams.get('date') || '',
  };

  tabBtns.forEach((btn) => {
    btn.classList.toggle('is-active', btn.getAttribute('data-tab') === state.tab);
  });

  function syncFilterLabel() {
    if (!filterLabel) return;
    filterLabel.textContent = state.date ? `· ${state.date}` : '';
  }
  syncFilterLabel();

  async function load() {
    const u = new URL(window.location.href);
    u.searchParams.set('page', String(state.page));
    u.searchParams.set('per_page', String(state.per_page));
    u.searchParams.set('tab', state.tab);
    if (state.date) u.searchParams.set('date', state.date);
    else u.searchParams.delete('date');
    window.history.replaceState({}, '', u);

    listEl.innerHTML = '<div class="skeleton skeleton-row"></div>'.repeat(2);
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
        listEl.innerHTML = `<div class="card">${emptyStateHtml({
          icon: 'truck',
          title: 'No delivery lots',
          text: 'Lots marked Ready for ship will appear here.',
        })}</div>`;
      } else {
        listEl.innerHTML = rows
          .map((row) => {
            const url = row.tracking_url || trackingUrl(row.tracking_carrier, row.tracking_number);
            const trackHtml =
              url && row.tracking_number
                ? `<a class="delivery-card__track" href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(
                    row.tracking_carrier || 'Track'
                  )} · ${escapeHtml(row.tracking_number)}</a>`
                : '';
            const canDispatch = row.fulfillment_state === 'ready_for_ship';
            const title = String(row.title || '').trim();
            return `<article class="delivery-card card">
              <div class="delivery-card__head">
                <div>
                  <strong class="delivery-card__lot">Lot ${escapeHtml(String(row.lot_no))}</strong>
                  ${title ? `<p class="delivery-card__title">${escapeHtml(title)}</p>` : ''}
                </div>
                ${stateChip(row.fulfillment_state)}
              </div>
              <p class="delivery-card__meta">
                Auction #${escapeHtml(String(row.auction_no))}
                ${row.bidcard_no ? ` · Bidcard ${escapeHtml(row.bidcard_no)}` : ''}
                · ${escapeHtml(row.client_name || '—')}
              </p>
              <p class="delivery-card__meta">
                <span class="chip chip--company">${escapeHtml(row.company_name || '—')}</span>
              </p>
              ${trackHtml}
              ${
                row.dispatched_at
                  ? `<p class="delivery-card__meta">Dispatched ${escapeHtml(formatIst(row.dispatched_at))}</p>`
                  : ''
              }
              ${
                canDispatch
                  ? `<div class="delivery-card__actions">
                      <button type="button" class="btn btn-primary" data-dispatch="${row.id}">Dispatch</button>
                    </div>`
                  : ''
              }
            </article>`;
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
        <label class="field__label">Courier *</label>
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
          toast('Courier and tracking number required', 'error');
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

  filterBtn?.addEventListener('click', async () => {
    const picked = await openDateFilterSheet({
      mode: 'single',
      title: 'Filter by date',
      date: state.date,
    });
    if (!picked) return;
    state.date = picked.date || '';
    state.page = 1;
    syncFilterLabel();
    load();
  });

  listEl.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-dispatch]');
    if (!btn) return;
    openDispatch(btn.getAttribute('data-dispatch'));
  });

  load();
}
