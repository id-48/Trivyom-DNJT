/** Shared lot fulfillment state helpers (keep in sync with App\Services\LotState). */

export const LOT_STATES = [
  { id: 'ordered', label: 'Ordered', color: '#94a3b8' },
  { id: 'sent_to_office', label: 'Sent to Office for Viewing', color: '#3b82f6' },
  { id: 'office_received', label: 'Office Received', color: '#0d9488' },
  { id: 'buy', label: 'Buy', color: '#f59e0b' },
  { id: 'ready_for_ship', label: 'Ready for ship', color: '#16a34a' },
  { id: 'dispatched', label: 'Dispatched', color: '#1e3a5f' },
];

export function normalizeState(id) {
  if (!id || id === 'hold') return 'ordered';
  return id;
}

export function stateMeta(id) {
  const key = normalizeState(id);
  return LOT_STATES.find((s) => s.id === key) || LOT_STATES[0];
}

export function stateChip(id) {
  const s = stateMeta(id);
  return `<span class="state-chip" title="${s.label}">
    <span class="state-chip__dot" style="background:${s.color}"></span>
    <span class="state-chip__label">${s.label}</span>
  </span>`;
}

export function stateSelectOptions(selected) {
  const cur = normalizeState(selected);
  return LOT_STATES.map(
    (s) =>
      `<option value="${s.id}" data-color="${s.color}" ${s.id === cur ? 'selected' : ''}>${s.label}</option>`
  ).join('');
}

export function trackingUrl(carrier, number) {
  const num = encodeURIComponent(String(number || '').trim());
  if (!num) return '';
  if (String(carrier).toUpperCase() === 'UPS') {
    return `https://www.ups.com/track?tracknum=${num}`;
  }
  if (String(carrier).toUpperCase() === 'USPS') {
    return `https://tools.usps.com/go/TrackConfirmAction?tLabels=${num}`;
  }
  return '';
}

/** Format DB datetime as IST display. */
export function formatIst(value) {
  if (!value) return '—';
  const raw = String(value).replace(' ', 'T');
  const d = new Date(/Z|[+-]\d{2}:?\d{2}$/.test(raw) ? raw : raw + '+05:30');
  if (Number.isNaN(d.getTime())) return String(value);
  return d.toLocaleString('en-IN', {
    timeZone: 'Asia/Kolkata',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  });
}
