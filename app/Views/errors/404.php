<?php
declare(strict_types=1);
?>
<div class="auth-panel" style="min-height:80vh">
    <div class="error-page card">
        <p class="error-page__code">404</p>
        <h1>Page not found</h1>
        <p class="text-muted" style="margin:12px 0 24px">The page you requested does not exist.</p>
        <a class="btn btn-primary" href="<?= e(url('/')) ?>">Back to dashboard</a>
    </div>
</div>