import { api, escapeHtml } from '../core.js';
import { lockBodyScroll, unlockBodyScroll } from './scrollLock.js';

const MOBILE = () => window.matchMedia('(max-width: 767px)').matches;

/**
 * @typedef {{ id: string|number, label: string, meta?: string }} Option
 */

/**
 * @param {HTMLElement} mount
 * @param {{
 *   placeholder?: string,
 *   fetchUrl?: (q: string) => string,
 *   options?: Option[],
 *   mapRow?: (row: unknown) => Option,
 *   onChange?: (opt: Option|null) => void,
 *   value?: string|number|null,
 * }} config
 */
export function createSearchSelect(mount, config) {
  const id = `ss-${Math.random().toString(36).slice(2, 9)}`;
  mount.innerHTML = `
    <div class="search-select" data-ss>
      <button type="button" class="search-select__trigger" aria-haspopup="listbox" aria-expanded="false" id="${id}-btn">
        <span class="search-select__value is-placeholder"></span>
        <svg class="icon icon--sm" aria-hidden="true"><use href="#icon-chevron-down"></use></svg>
      </button>
      <div class="search-select__panel" role="listbox" aria-labelledby="${id}-btn">
        <div class="search-select__search">
          <svg class="icon icon--sm" aria-hidden="true"><use href="#icon-search"></use></svg>
          <input type="search" placeholder="Search…" autocomplete="off" />
          <button type="button" class="btn btn-icon btn-ghost" data-clear aria-label="Clear selection">
            <svg class="icon icon--sm"><use href="#icon-x"></use></svg>
          </button>
        </div>
        <ul class="search-select__list"></ul>
        <div class="search-select__empty" hidden>No results</div>
      </div>
    </div>
  `;

  const root = mount.querySelector('[data-ss]');
  const trigger = root.querySelector('.search-select__trigger');
  const valueEl = root.querySelector('.search-select__value');
  const panel = root.querySelector('.search-select__panel');
  const searchInput = root.querySelector('input');
  const list = root.querySelector('.search-select__list');
  const empty = root.querySelector('.search-select__empty');

  let selected = null;
  let localOptions = config.options ? [...config.options] : [];
  let highlight = -1;
  let debounce = null;

  valueEl.textContent = config.placeholder || 'Select…';
  searchInput.tabIndex = -1;

  function setSelected(opt) {
    selected = opt;
    if (opt) {
      valueEl.textContent = opt.label;
      valueEl.classList.remove('is-placeholder');
    } else {
      valueEl.textContent = config.placeholder || 'Select…';
      valueEl.classList.add('is-placeholder');
    }
    config.onChange?.(opt);
  }

  function renderOptions(items) {
    list.innerHTML = '';
    empty.hidden = items.length > 0;
    items.forEach((opt, idx) => {
      const li = document.createElement('li');
      li.className = 'search-select__option';
      li.setAttribute('role', 'option');
      li.dataset.id = String(opt.id);
      li.innerHTML = escapeHtml(opt.label) + (opt.meta ? `<div class="text-sm text-muted">${escapeHtml(opt.meta)}</div>` : '');
      if (selected && String(selected.id) === String(opt.id)) {
        li.classList.add('is-selected');
      }
      if (idx === highlight) {
        li.classList.add('is-highlighted');
      }
      li.addEventListener('mousedown', (e) => e.preventDefault());
      li.addEventListener('click', () => {
        setSelected(opt);
        close();
      });
      list.appendChild(li);
    });
  }

  async function load(q = '') {
    if (config.fetchUrl) {
      try {
        const res = await api(config.fetchUrl(q));
        const rows = Array.isArray(res.data) ? res.data : [];
        const mapped = rows.map((row) => (config.mapRow ? config.mapRow(row) : row));
        renderOptions(mapped);
      } catch {
        renderOptions([]);
      }
    } else {
      const qn = q.trim().toLowerCase();
      const filtered = localOptions.filter((o) => o.label.toLowerCase().includes(qn));
      renderOptions(filtered);
    }
  }

  let sheetLocked = false;

  function open() {
    root.classList.add('is-open');
    if (MOBILE()) {
      root.classList.add('is-sheet');
      if (!sheetLocked) {
        lockBodyScroll();
        sheetLocked = true;
      }
    }
    trigger.setAttribute('aria-expanded', 'true');
    highlight = -1;
    searchInput.tabIndex = 0;
    load(searchInput.value);
    // Avoid auto keyboard jump on sheet open; user taps search when needed
    if (!MOBILE()) searchInput.focus();
  }

  function close() {
    root.classList.remove('is-open', 'is-sheet');
    trigger.setAttribute('aria-expanded', 'false');
    searchInput.value = '';
    searchInput.tabIndex = -1;
    searchInput.blur();
    highlight = -1;
    if (sheetLocked) {
      unlockBodyScroll();
      sheetLocked = false;
    }
  }

  trigger.addEventListener('click', () => {
    if (root.classList.contains('is-open')) close();
    else open();
  });

  searchInput.addEventListener('input', () => {
    clearTimeout(debounce);
    debounce = setTimeout(() => load(searchInput.value), config.fetchUrl ? 250 : 0);
  });

  searchInput.addEventListener('keydown', (e) => {
    const items = [...list.querySelectorAll('.search-select__option')];
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      highlight = Math.min(highlight + 1, items.length - 1);
      items.forEach((el, i) => el.classList.toggle('is-highlighted', i === highlight));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      highlight = Math.max(highlight - 1, 0);
      items.forEach((el, i) => el.classList.toggle('is-highlighted', i === highlight));
    } else if (e.key === 'Enter' && highlight >= 0 && items[highlight]) {
      e.preventDefault();
      items[highlight].click();
    } else if (e.key === 'Escape') {
      close();
      trigger.focus();
    }
  });

  root.querySelector('[data-clear]').addEventListener('click', (e) => {
    e.stopPropagation();
    setSelected(null);
    searchInput.value = '';
    load('');
  });

  document.addEventListener('click', (e) => {
    if (!root.contains(e.target)) close();
  });

  if (config.value != null && localOptions.length) {
    const hit = localOptions.find((o) => String(o.id) === String(config.value));
    if (hit) setSelected(hit);
  }

  return {
    getValue: () => (selected ? selected.id : null),
    getOption: () => selected,
    setValue: async (id) => {
      if (id == null || id === '') {
        setSelected(null);
        return;
      }
      const local = localOptions.find((o) => String(o.id) === String(id));
      if (local) {
        setSelected(local);
        return;
      }
      await load('');
      const el = [...list.querySelectorAll('.search-select__option')].find(
        (node) => node.dataset.id === String(id)
      );
      if (el) {
        const labelNode = el.childNodes[0];
        const label =
          labelNode && labelNode.nodeType === Node.TEXT_NODE
            ? labelNode.textContent.trim()
            : el.textContent.trim();
        setSelected({ id: el.dataset.id, label });
      }
    },
    setOptions: (opts) => {
      localOptions = opts;
      renderOptions(opts);
    },
    open,
    close,
    load,
  };
}