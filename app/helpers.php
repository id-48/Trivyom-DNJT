<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Env;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function env(string $key, ?string $default = null): ?string
{
    return Env::get($key, $default);
}

function base_path(string $path = ''): string
{
    $root = dirname(__DIR__);
    return $path === '' ? $root : $root . '/' . ltrim($path, '/');
}

function storage_path(string $path = ''): string
{
    return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

function config(string $file): array
{
    static $cache = [];
    if (!isset($cache[$file])) {
        $path = base_path('config/' . $file . '.php');
        $cache[$file] = file_exists($path) ? require $path : [];
    }
    return $cache[$file];
}

function url(string $path = ''): string
{
    $base = rtrim((string) env('BASE_URL', '/'), '/');
    $path = '/' . ltrim($path, '/');
    if ($path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . $path;
}

function asset(string $path): string
{
    $rel = 'assets/' . ltrim($path, '/');
    $url = url($rel);
    $file = base_path('public/' . $rel);
    if (is_file($file)) {
        $url .= '?v=' . filemtime($file);
    }
    return $url;
}

/**
 * Import map so ES module relative imports also get ?v= cache-bust
 * (CDN was serving stale api.js without formatMoneyInr).
 */
function js_import_map(): string
{
    $root = base_path('public/assets/js');
    if (!is_dir($root)) {
        return '';
    }
    $imports = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'js') {
            continue;
        }
        $full = str_replace('\\', '/', $file->getPathname());
        $publicRoot = str_replace('\\', '/', base_path('public'));
        $rel = ltrim(substr($full, strlen($publicRoot)), '/'); // assets/js/...
        if (!str_starts_with($rel, 'assets/js/')) {
            continue;
        }
        $bare = url($rel);
        $versioned = asset(substr($rel, strlen('assets/')));
        $imports[$bare] = $versioned;
    }
    if ($imports === []) {
        return '';
    }
    $json = json_encode(['imports' => $imports], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return '<script type="importmap">' . $json . '</script>';
}

function csrf_token(): string
{
    return Csrf::token();
}

function money_format_usd(?string $amount): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }
    return '$' . number_format((float) $amount, 2, '.', ',');
}

function money_format_inr(?string $amount): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }
    return '₹' . number_format((float) $amount, 2, '.', ',');
}
