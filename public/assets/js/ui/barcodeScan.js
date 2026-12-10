import { baseUrl } from '../core.js';

let loadPromise = null;

function vendorUrl() {
  const base = baseUrl().replace(/\/$/, '');
  return `${base}/assets/js/vendor/html5-qrcode.min.js?v=2.3.8`;
}

/**
 * Load html5-qrcode (UMD) once.
 * @returns {Promise<typeof window.Html5Qrcode>}
 */
export function loadHtml5Qrcode() {
  if (typeof window !== 'undefined' && window.Html5Qrcode) {
    return Promise.resolve(window.Html5Qrcode);
  }
  if (loadPromise) return loadPromise;
  loadPromise = new Promise((resolve, reject) => {
    const existing = document.querySelector('script[data-html5-qrcode]');
    if (existing) {
      existing.addEventListener('load', () => resolve(window.Html5Qrcode));
      existing.addEventListener('error', () => reject(new Error('Scanner failed to load')));
      return;
    }
    const script = document.createElement('script');
    script.src = vendorUrl();
    script.async = true;
    script.dataset.html5Qrcode = '1';
    script.onload = () => {
      if (window.Html5Qrcode) resolve(window.Html5Qrcode);
      else reject(new Error('Scanner unavailable'));
    };
    script.onerror = () => reject(new Error('Scanner failed to load'));
    document.head.appendChild(script);
  });
  return loadPromise;
}

/**
 * Start continuous camera barcode scan into a container element.
 * @param {HTMLElement} mount
 * @param {(code: string) => void} onCode
 * @returns {Promise<{ stop: () => Promise<void> }>}
 */
export async function startBarcodeScanner(mount, onCode) {
  const Html5Qrcode = await loadHtml5Qrcode();
  const readerId = `qr-reader-${Math.random().toString(36).slice(2, 9)}`;
  mount.innerHTML = `<div id="${readerId}" class="barcode-scan__reader"></div>`;
  const scanner = new Html5Qrcode(readerId);
  let last = '';
  let lastAt = 0;

  await scanner.start(
    { facingMode: 'environment' },
    {
      fps: 10,
      qrbox: (viewW, viewH) => {
        const w = Math.min(280, Math.floor(viewW * 0.86));
        const h = Math.min(140, Math.floor(viewH * 0.35));
        return { width: w, height: h };
      },
      aspectRatio: 1.777,
    },
    (decoded) => {
      const code = String(decoded || '').trim();
      if (!code) return;
      const now = Date.now();
      if (code === last && now - lastAt < 1500) return;
      last = code;
      lastAt = now;
      onCode(code);
    },
    () => {
      /* ignore per-frame miss */
    }
  );

  return {
    stop: async () => {
      try {
        if (scanner.isScanning) await scanner.stop();
        scanner.clear();
      } catch {
        /* ignore */
      }
    },
  };
}
