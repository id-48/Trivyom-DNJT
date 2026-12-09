<?php
declare(strict_types=1);
$error = $error ?? null;
$email = $email ?? '';
?>
<div class="auth-layout">
    <div class="auth-brand">
        <p class="auth-brand__wordmark">Trivyom DNJT</p>
        <p class="auth-brand__tagline">Auction operations, invoices, and company settlements in one place.</p>
    </div>
    <div class="auth-panel">
        <div class="card login-card">
            <h1 class="login-card__title">Sign in</h1>
            <p class="login-card__sub">Use your admin credentials to continue.</p>
            <?php if ($error): ?>
                <div class="login-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/login')) ?>" novalidate>
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <div class="field">
                    <label class="field__label" for="email">Email</label>
                    <input class="input" id="email" name="email" type="email" autocomplete="username" required value="<?= e($email) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="password">Password</label>
                    <div class="input-wrap">
                        <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
                        <button type="button" class="btn btn-icon btn-ghost input-wrap__btn" data-toggle-password aria-label="Show password">
                            <svg class="icon" aria-hidden="true"><use href="<?= e(asset('icons/sprite.svg')) ?>#icon-eye"></use></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Sign in</button>
            </form>
        </div>
    </div>
</div>
<script>
document.querySelector('[data-toggle-password]')?.addEventListener('click', function () {
  const input = document.getElementById('password');
  const use = this.querySelector('use');
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  const sprite = '<?= e(asset('icons/sprite.svg')) ?>';
  use.setAttribute('href', sprite + (show ? '#icon-eye-off' : '#icon-eye'));
  this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});
</script>