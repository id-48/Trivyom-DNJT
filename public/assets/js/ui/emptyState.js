import { escapeHtml } from '../core.js';

/**
 * Shared empty-state markup used across list pages.
 * @param {{ icon?: string, title: string, text?: string }} opts
 */
export function emptyStateHtml({ icon = 'file-text', title, text = '' }) {
  const sub = text ? `<p>${escapeHtml(text)}</p>` : '';
  return `<div class="empty-state">
    <svg class="icon" aria-hidden="true"><use href="#icon-${escapeHtml(icon)}"></use></svg>
    <p class="empty-state__title">${escapeHtml(title)}</p>
    ${sub}
  </div>`;
}
