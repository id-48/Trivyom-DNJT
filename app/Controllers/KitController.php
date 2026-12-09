<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class KitController
{
    public function index(Request $request): void
    {
        if (!Env::bool('APP_DEBUG', false)) {
            Response::html(View::render('errors/404', [], 'layouts/auth'), 404);
            return;
        }
        Response::html(View::render('kit/index', [
            'pageTitle' => 'UI Kit',
            'activeNav' => 'kit',
        ]));
    }
}
