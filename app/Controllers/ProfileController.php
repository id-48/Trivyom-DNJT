<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class ProfileController
{
    public function showPassword(Request $request): void
    {
        Response::html(View::render('profile/password', [
            'pageTitle' => 'Change Password',
            'activeNav' => 'password',
        ]));
    }

    public function updatePassword(Request $request): void
    {
        $current = (string) $request->input('current_password', '');
        $new = (string) $request->input('new_password', '');
        $confirm = (string) (
            $request->input('confirm_password')
            ?? $request->input('password_confirmation')
            ?? ''
        );

        $userId = Auth::id();
        if ($userId === null) {
            Response::json(false, null, 'Unauthenticated', null, 401);
            return;
        }

        $stmt = Db::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row || !password_verify($current, (string) $row['password_hash'])) {
            Response::json(false, null, 'Current password is incorrect', null, 422);
            return;
        }

        if ($new === '' || $confirm === '' || !hash_equals($new, $confirm)) {
            Response::json(false, null, 'Passwords do not match', null, 422);
            return;
        }

        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{10,}$/', $new)) {
            Response::json(false, null, 'Password must be at least 10 characters with upper, lower, digit and symbol', null, 422);
            return;
        }

        $hash = password_hash($new, PASSWORD_DEFAULT);
        $upd = Db::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([$hash, $userId]);
        session_regenerate_id(true);

        Response::json(true, ['message' => 'Password updated']);
    }
}
