<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class ExpenseDb
{
    private static ?PDO $pdo = null;

    public static function configured(): bool
    {
        $name = trim((string) Env::get('EXPENSE_DB_NAME', ''));
        $user = trim((string) Env::get('EXPENSE_DB_USER', ''));
        return $name !== '' && $user !== '';
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host = Env::get('EXPENSE_DB_HOST', '127.0.0.1') ?: '127.0.0.1';
        $port = Env::get('EXPENSE_DB_PORT', '3306') ?: '3306';
        $name = Env::get('EXPENSE_DB_NAME', '') ?: '';
        $user = Env::get('EXPENSE_DB_USER', '') ?: '';
        $pass = Env::get('EXPENSE_DB_PASS', '') ?: '';
        $socket = Env::get('EXPENSE_DB_SOCKET');

        if ($socket !== null && $socket !== '') {
            $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $name);
        } else {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
        }

        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$pdo->exec("SET time_zone = '+05:30'");
        } catch (PDOException $e) {
            throw new PDOException('Expense database connection failed.', (int) $e->getCode(), $e);
        }

        return self::$pdo;
    }
}
