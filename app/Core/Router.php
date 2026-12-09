<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string,pattern:string,handler:callable|array{0:class-string,1:string},auth:bool}> */
    private array $routes = [];

    public function get(string $pattern, callable|array $handler, bool $auth = true): self
    {
        return $this->add('GET', $pattern, $handler, $auth);
    }

    public function post(string $pattern, callable|array $handler, bool $auth = true): self
    {
        return $this->add('POST', $pattern, $handler, $auth);
    }

    public function put(string $pattern, callable|array $handler, bool $auth = true): self
    {
        return $this->add('PUT', $pattern, $handler, $auth);
    }

    public function patch(string $pattern, callable|array $handler, bool $auth = true): self
    {
        return $this->add('PATCH', $pattern, $handler, $auth);
    }

    public function delete(string $pattern, callable|array $handler, bool $auth = true): self
    {
        return $this->add('DELETE', $pattern, $handler, $auth);
    }

    private function add(string $method, string $pattern, callable|array $handler, bool $auth): self
    {
        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'handler' => $handler,
            'auth' => $auth,
        ];
        return $this;
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }
            $params = $this->match($route['pattern'], $request->path());
            if ($params === null) {
                continue;
            }
            if ($route['auth']) {
                Auth::requireLogin($request);
            }
            if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                // Login POST is public but still needs CSRF
                Csrf::requireValid($request);
            }
            $req = $request->withParams($params);
            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                $controller = new $class();
                $controller->$method($req);
                return;
            }
            $handler($req);
            return;
        }

        if ($request->isJson() || str_starts_with($request->path(), '/api/')) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }
        Response::html(View::render('errors/404', [], 'layouts/auth'), 404);
    }

    /** @return array<string, string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $pattern = '/' . trim($pattern, '/');
        if ($pattern !== '/') {
            $pattern = rtrim($pattern, '/');
        }
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';
        if (!preg_match($regex, $path, $m)) {
            return null;
        }
        $params = [];
        foreach ($m as $k => $v) {
            if (!is_int($k)) {
                $params[$k] = $v;
            }
        }
        return $params;
    }
}
