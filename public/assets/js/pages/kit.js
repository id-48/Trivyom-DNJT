import { toast } from '../ui/toast.js';
import { openDialog } from '../ui/dialog.js';
import { createSearchSelect } from '../ui/searchSelect.js';
import { bindExpandRows } from '../ui/expandRow.js';

const root = document.querySelector('[data-page="kit"]');
if (root) {
  root.querySelector('[data-toast-success]')?.addEventListener('click', () => toast('Saved successfully', 'success'));
  root.querySelector('[data-toast-error]')?.addEventListener('click', () => toast('Something went wrong', 'error'));

  root.querySelector('[data-open-dialog]')?.addEventListener('click', () => {
    openDialog({ title: 'Sample dialog', body: '<p>Dialog body with Ivory Luxe styling.</p>' });
  });

  const mount = root.querySelector('[data-search-select-demo]');
  if (mount) {
    createSearchSelect(mount, {
      placeholder: 'Pick a fruit',
      options: [
        { id: 1, label: 'Apricot' },
        { id: 2, label: 'Honeydew' },
        { id: 3, label: 'Vanilla bean' },
      ],
    });
  }

  bindExpandRows(root.querySelector('[data-expand-demo]'));
}