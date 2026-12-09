<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Change Password</h1>
        <p class="page-header__meta">Update your admin password</p>
    </div>
</header>

<section class="card" style="max-width:480px">
    <form data-password-form>
        <div class="field">
            <label class="field__label" for="current_password">Current password</label>
            <input class="input" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
        </div>
        <div class="field">
            <label class="field__label" for="new_password">New password</label>
            <input class="input" type="password" id="new_password" name="new_password" autocomplete="new-password" required minlength="10">
            <div class="strength-meter"><div class="strength-meter__bar" data-strength-bar></div></div>
            <p class="field__hint">At least 10 characters with upper, lower, digit and symbol.</p>
        </div>
        <div class="field">
            <label class="field__label" for="confirm_password">Confirm password</label>
            <input class="input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary">Save password</button>
    </form>
</section>
<script type="module" src="<?= e(asset('js/pages/password.js')) ?>"></script>