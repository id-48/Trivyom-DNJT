/* build: 2026-12-09-cachebust */
function csrfToken() {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? meta.getAttribute('content') : '';
}

export function baseUrl() {
  return document.documentElement.dataset.baseUrl || '';
}

function resolveUrl(path) {
  const base = baseUrl().replace(/\/$/, '');
  const p = path.startsWith('/') ? path : `/${path}`;
  return `${base}${p}`;
}

/**
 * @param {string} path
 * @param {{ method?: string, body?: BodyInit|null, json?: unknown, headers?: Record<string,string>, signal?: AbortSignal }} [opts]
 */
export async function api(path, opts = {}) {
  const method = (opts.method || 'GET').toUpperCase();
  const headers = { Accept: 'application/json', ...(opts.headers || {}) };
  let body = opts.body ?? null;

  if (opts.json !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(opts.json);
  }

  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
  if (method !== 'GET' && method !== 'HEAD') {
    headers['X-CSRF-Token'] = csrfToken();
  }
  if (isForm) {
    delete headers['Content-Type'];
  }

  const res = await fetch(resolveUrl(path), {
    method,
    headers,
    body: method === 'GET' || method === 'HEAD' ? undefined : body,
    credentials: 'same-origin',
    signal: opts.signal,
  });

  let payload = null;
  const ct = res.headers.get('content-type') || '';
  if (ct.includes('application/json')) {
    payload = await res.json();
  } else {
    const text = await res.text();
    payload = { ok: res.ok, data: null, error: text || res.statusText };
  }

  if (!res.ok || payload.ok === false) {
    const err = new Error(payload.error || res.statusText || 'Request failed');
    err.status = res.status;
    err.payload = payload;
    throw err;
  }

  return payload;
}

export function formatMoney(value) {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  const n = Number(value);
  if (Number.isNaN(n)) {
    return '—';
  }
  return (
    '$' +
    n.toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  );
}

/** Company / settlement amounts — INR */
export function formatMoneyInr(value) {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  const n = Number(value);
  if (Number.isNaN(n)) {
    return '—';
  }
  return (
    '₹' +
    n.toLocaleString('en-IN', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  );
}

export function formatInt(n) {
  return Number(n || 0).toLocaleString('en-US');
}

/** Display timestamps in India Standard Time */
export function formatDate(iso) {
  if (!iso) return '—';
  const raw = String(iso).trim();
  // MySQL DATETIME is stored without TZ; treat as UTC if no offset, then show IST
  const normalized = /Z|[+-]\d{2}:?\d{2}$/.test(raw) ? raw : raw.replace(' ', 'T') + 'Z';
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString('en-IN', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  });
}

export function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}