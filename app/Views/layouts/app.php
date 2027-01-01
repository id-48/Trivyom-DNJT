<?php
declare(strict_types=1);

use App\Core\Auth;

$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$userEmail = Auth::email() ?? '';
$nav = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'href' => url('/'), 'icon' => 'home'],
    ['id' => 'auctions', 'label' => 'Auction', 'href' => url('/auctions'), 'icon' => 'gavel'],
    ['id' => 'companies', 'label' => 'Company', 'href' => url('/companies'), 'icon' => 'building'],
    ['id' => 'invoices', 'label' => 'Invoice', 'href' => url('/invoices'), 'icon' => 'file-text'],
    ['id' => 'delivery', 'label' => 'Delivery', 'href' => url('/delivery'), 'icon' => 'truck'],
    ['id' => 'settlements', 'label' => 'Settlement', 'href' => url('/settlements'), 'icon' => 'wallet'],
    ['id' => 'gifts', 'label' => 'Gift/Stock', 'href' => url('/gifts'), 'icon' => 'gift'],
    ['id' => 'expenses', 'label' => 'Expense', 'href' => url('/expenses'), 'icon' => 'receipt'],
];
?>
<!DOCTYPE html>
<html lang="en" data-base-url="<?= e(rtrim(url(''), '/')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · Trivyom DNJT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/pages.css')) ?>">
    <link data-sprite-href="<?= e(asset('icons/sprite.svg')) ?>" rel="preload" href="<?= e(asset('icons/sprite.svg')) ?>" as="image" type="image/svg+xml">
    <?= js_import_map() ?>
</head>
<body>
<?php
$spritePath = base_path('public/assets/icons/sprite.svg');
if (is_file($spritePath)) {
    echo file_get_contents($spritePath);
}
?>
<div class="app-shell">
    <div class="drawer-scrim" aria-hidden="true"></div>
    <aside class="app-drawer" aria-label="Main navigation">
        <div class="app-drawer__brand">
            <div class="app-drawer__mark">TD</div>
            <div class="app-drawer__title">Trivyom DNJT</div>
        </div>
        <nav class="app-drawer__nav">
            <?php foreach ($nav as $item): ?>
                <a class="nav-item<?= $activeNav === $item['id'] ? ' is-active' : '' ?>"
                   href="<?= e($item['href']) ?>"
                   title="<?= e($item['label']) ?>">
                    <?php $name = $item['icon']; require base_path('app/Views/partials/icon.php'); ?>
                    <span class="nav-item__label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <footer class="app-drawer__footer">
            <?php if ($userEmail !== ''): ?>
                <p class="drawer-email"><?= e($userEmail) ?></p>
            <?php endif; ?>
            <a class="nav-item<?= $activeNav === 'password' ? ' is-active' : '' ?>" href="<?= e(url('/profile/password')) ?>" title="Change Password">
                <?php $name = 'key'; require base_path('app/Views/partials/icon.php'); ?>
                <span class="footer-link__label">Change Password</span>
            </a>
            <form id="logout-form" method="post" action="<?= e(url('/logout')) ?>">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="nav-item" style="width:100%;border:none;background:transparent;cursor:pointer" title="Log out">
                    <?php $name = 'log-out'; require base_path('app/Views/partials/icon.php'); ?>
                    <span class="footer-link__label">Log out</span>
                </button>
            </form>
        </footer>
    </aside>
    <div class="app-main">
        <header class="app-topbar">
            <button type="button" class="btn btn-icon btn-outline" data-drawer-open aria-label="Open menu">
                <?php $name = 'menu'; require base_path('app/Views/partials/icon.php'); ?>
            </button>
            <span class="app-topbar__title"><?= e($pageTitle) ?></span>
        </header>
        <main class="app-content">
            <?= $content ?>
        </main>
    </div>
</div>
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
<?php if (!empty($pageScript)): ?>
<script type="module" src="<?= e(asset('js/' . ltrim((string) $pageScript, '/'))) ?>"></script>
<?php endif; ?>
</body>
</html>