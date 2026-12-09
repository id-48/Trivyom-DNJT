import { api } from '../core.js';
import { toast } from '../ui/toast.js';

const form = document.querySelector('[data-password-form]');
if (form) {
  const bar = form.querySelector('[data-strength-bar]');
  const currentInput = form.querySelector('[name="current_password"]');
  const newInput = form.querySelector('[name="new_password"]');
  const confirmInput = form.querySelector('[name="confirm_password"]');
  const submitBtn = form.querySelector('[type="submit"]');

  function scorePassword(pw) {
    let score = 0;
    if (pw.length >= 10) score += 1;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score += 1;
    if (/\d/.test(pw)) score += 1;
    if (/[^A-Za-z0-9]/.test(pw)) score += 1;
    return score;
  }

  newInput?.addEventListener('input', () => {
    const s = scorePassword(newInput.value);
    const widths = ['0%', '25%', '50%', '75%', '100%'];
    const colors = ['var(--card-line)', 'var(--danger)', 'var(--warn)', 'var(--accent)', 'var(--success)'];
    if (bar) {
      bar.style.width = widths[s];
      bar.style.background = colors[s];
    }
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const current_password = String(currentInput?.value ?? '');
    const new_password = String(newInput?.value ?? '');
    const confirm_password = String(confirmInput?.value ?? '');

    if (new_password !== confirm_password) {
      toast('Passwords do not match', 'error');
      confirmInput?.focus();
      return;
    }

    submitBtn.disabled = true;
    submitBtn.classList.add('is-loading');
    try {
      await api('/profile/password', {
        method: 'POST',
        json: { current_password, new_password, confirm_password },
      });
      toast('Password updated', 'success');
      form.reset();
      if (bar) {
        bar.style.width = '0%';
      }
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
      submitBtn.classList.remove('is-loading');
    }
  });
}
