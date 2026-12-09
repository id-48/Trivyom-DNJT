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
