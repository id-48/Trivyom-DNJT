/** Date presets in Asia/Kolkata calendar days (YYYY-MM-DD). */

const TZ = 'Asia/Kolkata';

function pad(n) {
  return String(n).padStart(2, '0');
}

/** @returns {string} */
export function todayIst() {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: TZ,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());
  const y = parts.find((p) => p.type === 'year')?.value;
  const m = parts.find((p) => p.type === 'month')?.value;
  const d = parts.find((p) => p.type === 'day')?.value;
  return `${y}-${m}-${d}`;
}

/** @param {string} ymd @param {number} days */
export function addDaysYmd(ymd, days) {
  const [y, m, d] = ymd.split('-').map(Number);
  const utc = Date.UTC(y, m - 1, d) + days * 86400000;
  const dt = new Date(utc);
  return `${dt.getUTCFullYear()}-${pad(dt.getUTCMonth() + 1)}-${pad(dt.getUTCDate())}`;
}

/**
 * @param {'today'|'yesterday'|'last7'|'last30'|'custom'|'all'} preset
 * @param {string} [from]
 * @param {string} [to]
 * @returns {{ from: string|null, to: string|null, preset: string }}
 */
export function resolveDateRange(preset, from = '', to = '') {
  const today = todayIst();
  switch (preset) {
    case 'today':
      return { preset, from: today, to: today };
    case 'yesterday': {
      const y = addDaysYmd(today, -1);
      return { preset, from: y, to: y };
    }
    case 'last7':
      return { preset, from: addDaysYmd(today, -6), to: today };
    case 'last30':
      return { preset, from: addDaysYmd(today, -29), to: today };
    case 'custom': {
      const f = String(from || '').trim();
      const t = String(to || '').trim();
      if (!/^\d{4}-\d{2}-\d{2}$/.test(f) || !/^\d{4}-\d{2}-\d{2}$/.test(t)) {
        return { preset, from: null, to: null };
      }
      return { preset, from: f <= t ? f : t, to: f <= t ? t : f };
    }
    default:
      return { preset: 'all', from: null, to: null };
  }
}

export const DATE_PRESETS = [
  { id: 'today', label: 'Today' },
  { id: 'yesterday', label: 'Yesterday' },
  { id: 'last7', label: 'Last 7 days' },
  { id: 'last30', label: 'Last 30 days' },
  { id: 'custom', label: 'Custom' },
];
