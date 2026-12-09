<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class AuthController
{
    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/');
            return;
        }
        Response::html(View::render('auth/login', [
            'error' => null,
            'email' => '',
        ], 'layouts/auth'));
    }

    public function login(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/');
            return;
        }

        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $key = 'login_attempts_' . md5($request->ip() . '|' . strtolower($email));
        $attempts = $_SESSION[$key] ?? ['count' => 0, 'until' => 0];

        if (($attempts['until'] ?? 0) > time()) {
            Response::html(View::render('auth/login', [
                'error' => 'Too many attempts. Try again in a few minutes.',
                'email' => $email,
            ], 'layouts/auth'), 429);
            return;
        }

        if ($email === '' || $password === '' || !Auth::attempt($email, $password)) {
            $count = (int) ($attempts['count'] ?? 0) + 1;
            $until = $count >= 5 ? time() + 600 : 0;
            $_SESSION[$key] = ['count' => $count >= 5 ? 0 : $count, 'until' => $until];
            Response::html(View::render('auth/login', [
                'error' => $until > 0
                    ? 'Too many attempts. Try again in a few minutes.'
                    : 'Invalid email or password',
                'email' => $email,
            ], 'layouts/auth'), 401);
            return;
        }

        unset($_SESSION[$key]);
        Response::redirect('/');
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        Response::redirect('/login');
    }
}
