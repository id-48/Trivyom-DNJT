import { openDialog } from './dialog.js';
import { toast } from './toast.js';
import { DATE_PRESETS, resolveDateRange, todayIst } from './dateRange.js';

/**
 * Bottom-sheet date filter.
 * @param {{
 *   mode?: 'presets'|'single',
 *   title?: string,
 *   preset?: string,
 *   from?: string,
 *   to?: string,
 *   date?: string,
 * }} opts
 * @returns {Promise<null | { preset: string, from: string|null, to: string|null, date: string }>}
 */
export async function openDateFilterSheet(opts = {}) {
  const mode = opts.mode || 'presets';
  const form = document.createElement('form');
  form.className = 'date-filter-sheet';

  if (mode === 'single') {
    const dateVal = opts.date || '';
    form.innerHTML = `
      <div class="field">
        <label class="field__label">Date</label>
        <input class="input input--date" type="date" name="date" value="${dateVal}" />
      </div>
      <p class="field__hint">Clear date to show all.</p>
    `;
  } else {
    const preset = opts.preset || 'today';
    const from = opts.from || todayIst();
    const to = opts.to || todayIst();
    form.innerHTML = `
      <div class="chip-filter chip-filter--wrap" role="group" aria-label="Date range" data-presets>
        ${DATE_PRESETS.map(
          (p) =>
            `<button type="button" class="chip-filter__btn${p.id === preset ? ' is-active' : ''}" data-preset="${p.id}">${p.label}</button>`
        ).join('')}
      </div>
      <div class="field-stack" data-custom ${preset === 'custom' ? '' : 'hidden'}>
        <div class="field">
          <label class="field__label">From</label>
          <input class="input input--date" type="date" name="from" value="${from}" />
        </div>
        <div class="field">
          <label class="field__label">To</label>
          <input class="input input--date" type="date" name="to" value="${to}" />
        </div>
      </div>
    `;
    const custom = form.querySelector('[data-custom]');
    form.querySelectorAll('[data-preset]').forEach((btn) => {
      btn.addEventListener('click', () => {
        form.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');
        if (custom) custom.hidden = btn.getAttribute('data-preset') !== 'custom';
      });
    });
  }

  /** @type {null | { preset: string, from: string|null, to: string|null, date: string }} */
  let result = null;

  const closed = await openDialog({
    title: opts.title || 'Filter by date',
    body: form,
    confirmLabel: 'Apply',
    dirty: () => false,
    onConfirm: async () => {
      if (mode === 'single') {
        const date = String(new FormData(form).get('date') || '').trim();
        result = { preset: 'single', from: date || null, to: date || null, date };
        return;
      }
      const active = form.querySelector('[data-preset].is-active');
      const preset = active?.getAttribute('data-preset') || 'today';
      const fd = new FormData(form);
      const range = resolveDateRange(preset, String(fd.get('from') || ''), String(fd.get('to') || ''));
      if (preset === 'custom' && (!range.from || !range.to)) {
        toast('Select from and to dates', 'warn');
        throw new Error('validation');
      }
      result = { ...range, date: range.from || '' };
    },
  });

  if (closed !== 'confirm' && closed !== 'force') return null;
  return result;
}
