<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Env;
use App\Core\Request;
use App\Core\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');

date_default_timezone_set(config('app')['timezone'] ?? 'UTC');

$debug = Env::bool('APP_DEBUG', false);
if (!$debug) {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob:; connect-src 'self'");

Auth::startSession();

$request = Request::fromGlobals();
$router = require dirname(__DIR__) . '/app/routes.php';
/** @var Router $router */
$router->dispatch($request);
