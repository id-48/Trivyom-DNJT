<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'Trivyom DNJT';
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
<?= $content ?>
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
<?php if (!empty($pageScript)): ?>
<script type="module" src="<?= e(asset('js/' . ltrim((string) $pageScript, '/'))) ?>"></script>
<?php endif; ?>
</body>
</html>