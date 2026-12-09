<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Db;
use App\Core\Env;

Env::load(dirname(__DIR__) . '/.env');

$email = Env::get('ADMIN_EMAIL');
$password = Env::get('ADMIN_PASSWORD');

if ($email === null || $email === '' || $password === null || $password === '') {
    fwrite(STDERR, "ADMIN_EMAIL and ADMIN_PASSWORD must be set in .env\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$pdo = Db::pdo();

$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$existing = $stmt->fetch();

if ($existing) {
    $upd = $pdo->prepare('UPDATE users SET password_hash = ?, name = ? WHERE id = ?');
    $upd->execute([$hash, 'Admin', (int) $existing['id']]);
    echo "Admin password updated for {$email}\n";
} else {
    $ins = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
    $ins->execute(['Admin', $email, $hash]);
    echo "Admin created: {$email}\n";
}
