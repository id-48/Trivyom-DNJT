<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @param array<string, string> $params */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $server,
        private readonly array $files,
        private array $params = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST') {
            $override = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? ($_POST['_method'] ?? '');
            if (is_string($override) && $override !== '') {
                $method = strtoupper($override);
            }
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = rtrim((string) Env::get('BASE_URL', '/'), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        $path = '/' . trim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $body = $_POST;
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (str_contains((string) $contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $body = $json;
            }
        }

        return new self($method, $path === '' ? '/' : $path, $_GET, $body, $_SERVER, $_FILES);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isJson(): bool
    {
        $accept = $this->server['HTTP_ACCEPT'] ?? '';
        $xhr = $this->server['HTTP_X_REQUESTED_WITH'] ?? '';
        return str_contains((string) $accept, 'application/json')
            || strtolower((string) $xhr) === 'xmlhttprequest'
            || str_starts_with($this->path, '/api/');
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        $clone = clone $this;
        $clone->params = $params;
        return $clone;
    }

    public function param(string $key, ?string $default = null): ?string
    {
        return $this->params[$key] ?? $default;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $val = $this->query[$key] ?? $default;
        return $val === null ? null : (string) $val;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->body;
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        return is_array($f) ? $f : null;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($this->server[$key]) ? (string) $this->server[$key] : $default;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function intQuery(string $key, int $default): int
    {
        $v = $this->query($key);
        return $v !== null && ctype_digit($v) ? (int) $v : $default;
    }
}
