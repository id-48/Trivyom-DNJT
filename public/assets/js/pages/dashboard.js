import { api, formatMoney, formatMoneyInr } from '../core.js';
import { toast } from '../ui/toast.js';
import { openDateFilterSheet } from '../ui/dateFilterSheet.js';
import { DATE_PRESETS } from '../ui/dateRange.js';

const root = document.querySelector('[data-page="dashboard"]');
if (root) {
  const filterBtn = root.querySelector('[data-dash-filter]');
  const rangeLabel = root.querySelector('[data-dash-range-label]');
  const receiptsLink = root.ownerDocument.querySelector('[data-receipts-link]');

  let filter = {
    preset: new URL(window.location.href).searchParams.get('preset') || 'all',
    from: new URL(window.location.href).searchParams.get('from') || '',
    to: new URL(window.location.href).searchParams.get('to') || '',
  };

  function labelFor() {
    if (!filter.preset || filter.preset === 'all') return 'All time';
    if (filter.preset === 'custom' && filter.from && filter.to) {
      return `${filter.from} → ${filter.to}`;
    }
    const hit = DATE_PRESETS.find((p) => p.id === filter.preset);
    return hit ? hit.label : 'Filtered';
  }

  function syncUrl() {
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
    if (receiptsLink) {
      const next = new URL(receiptsLink.href, window.location.origin);
      next.search = u.search;
      receiptsLink.href = `${next.pathname}${next.search}`;
    }
  }

  function paint(stats) {
    root.ownerDocument.querySelectorAll('[data-stat]').forEach((el) => {
      const key = el.getAttribute('data-stat');
      if (key && stats[key] !== undefined) el.textContent = String(stats[key]);
    });
    root.ownerDocument.querySelectorAll('[data-stat-money]').forEach((el) => {
      const key = el.getAttribute('data-stat-money');
      if (key) el.textContent = formatMoney(stats[key]);
    });
    root.ownerDocument.querySelectorAll('[data-stat-money-inr]').forEach((el) => {
      const key = el.getAttribute('data-stat-money-inr');
      if (key) el.textContent = formatMoneyInr(stats[key]);
    });
  }

  async function load() {
    syncUrl();
    try {
      const qs = new URLSearchParams();
      if (filter.preset && filter.preset !== 'all') qs.set('preset', filter.preset);
      if (filter.from) qs.set('from', filter.from);
      if (filter.to) qs.set('to', filter.to);
      const path = qs.toString() ? `/api/dashboard/stats?${qs}` : '/api/dashboard/stats';
      const res = await api(path);
      paint(res.data || {});
    } catch (err) {
      toast(err.message, 'error');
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
    load();
  });

  syncUrl();
  if (filter.preset && filter.preset !== 'all') {
    load();
  }
}
