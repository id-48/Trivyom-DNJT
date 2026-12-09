<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function html(string $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $body;
    }

    public static function json(bool $ok, mixed $data = null, ?string $error = null, ?array $meta = null, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        $payload = ['ok' => $ok, 'data' => $data, 'error' => $error];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $path, int $status = 302): never
    {
        http_response_code($status);
        header('Location: ' . url($path));
        exit;
    }

    public static function file(string $absolutePath, string $downloadName, string $mime): void
    {
        if (!is_file($absolutePath)) {
            http_response_code(404);
            echo 'File not found';
            return;
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . rawurlencode($downloadName) . '"');
        header('Content-Length: ' . (string) filesize($absolutePath));
        header('X-Content-Type-Options: nosniff');
        readfile($absolutePath);
    }
}
