<?php

namespace App\Core;

use App\Interfaces\MiddlewareInterface;
use App\View;

class Router
{
    private array $routes = [];

    /**
     * Paths may contain {id} (digits, passed as int) and {name}
     * (any single segment, URL-decoded) placeholders; matched values are
     * passed to the controller action in order.
     */
    public function addRoute(string $method, string $path, string $controller, string $action, array $middlewares = []): void
    {
        $this->routes[] = [
            "method" => strtoupper($method),
            "path" => $path,
            "controller" => $controller,
            "action" => $action,
            "middlewares" => $middlewares
        ];
    }

    public function dispatch(): void
    {
        $method = $_SERVER["REQUEST_METHOD"];
        $uri = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

        if ($uri !== "/") $uri = rtrim($uri, "/");

        foreach ($this->routes as $route) {
            if ($route["method"] !== $method) continue;

            $params = $this->match($route["path"], $uri);
            if ($params === null) continue;

            if ($method === 'POST' && !Csrf::validate($_POST['_csrf'] ?? null)) {
                http_response_code(403);
                View::render('errors/403.twig');
                return;
            }

            foreach ($route['middlewares'] as $middleware) {
                if ($middleware instanceof MiddlewareInterface) {
                    $middleware->handle();
                }
            }
            $controller = new $route["controller"]();
            $action = $route["action"];
            $controller->$action(...$params);
            return;
        }
        $this->render404();
    }

    /** @return array<int, int|string>|null */
    private function match(string $pattern, string $uri): ?array
    {
        $regex = preg_replace_callback('/\{(id|name)\}/', function ($m) {
            return $m[1] === 'id' ? '(?P<id>\d+)' : '(?P<name>[^/]+)';
        }, $pattern);

        if (!preg_match('#^' . $regex . '$#', $uri, $matches)) {
            return null;
        }

        $params = [];
        foreach (['id', 'name'] as $key) {
            if (isset($matches[$key])) {
                $params[] = $key === 'id' ? (int) $matches[$key] : urldecode($matches[$key]);
            }
        }
        return $params;
    }

    private function render404(): void
    {
        http_response_code(404);
        View::render('errors/404.twig');
    }
}
