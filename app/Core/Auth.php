<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    private const USER_KEY = 'user_id';
    private const LAST_KEY = 'last_activity';
    private const IDLE_SECONDS = 7200;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $name = Env::get('SESSION_NAME', 'trivyom_dnjt_sess') ?: 'trivyom_dnjt_sess';
        session_name($name);
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::touchOrExpire();
    }

    private static function touchOrExpire(): void
    {
        if (!isset($_SESSION[self::USER_KEY])) {
            return;
        }
        $last = (int) ($_SESSION[self::LAST_KEY] ?? 0);
        if ($last > 0 && (time() - $last) > self::IDLE_SECONDS) {
            self::logout();
            return;
        }
        $_SESSION[self::LAST_KEY] = time();
    }

    public static function attempt(string $email, string $password): bool
    {
        $stmt = Db::pdo()->prepare('SELECT id, email, password_hash, name FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION[self::USER_KEY] = (int) $user['id'];
        $_SESSION[self::LAST_KEY] = time();
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['name'];
        return true;
    }

    public static function check(): bool
    {
        return isset($_SESSION[self::USER_KEY]);
    }

    public static function id(): ?int
    {
        return isset($_SESSION[self::USER_KEY]) ? (int) $_SESSION[self::USER_KEY] : null;
    }

    public static function email(): ?string
    {
        return isset($_SESSION['user_email']) ? (string) $_SESSION['user_email'] : null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
        }
        session_destroy();
    }

    public static function requireLogin(Request $request): void
    {
        if (self::check()) {
            return;
        }
        if ($request->isJson() || str_starts_with($request->path(), '/api/')) {
            Response::json(false, null, 'Unauthenticated', null, 401);
            exit;
        }
        Response::redirect('/login');
        exit;
    }

    public static function user(): ?array
    {
        $id = self::id();
        if ($id === null) {
            return null;
        }
        $stmt = Db::pdo()->prepare('SELECT id, name, email FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
