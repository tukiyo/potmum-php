<?php
declare(strict_types=1);

namespace Potmum\Core;

class Router
{
    /** @var array<int, array{method:string, regex:string, handler:array}> */
    private array $routes = [];

    public function add(string $method, string $pattern, string $controller, string $action): void
    {
        $regex = preg_replace_callback('/\{([a-zA-Z0-9_]+)(?::([^}]+))?\}/', static function (array $m): string {
            $name = $m[1];
            $subPattern = $m[2] ?? '[^/]+';
            return "(?P<{$name}>{$subPattern})";
        }, $pattern);

        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '$#u',
            'handler' => [$controller, $action],
        ];
    }

    public function get(string $pattern, string $controller, string $action): void
    {
        $this->add('GET', $pattern, $controller, $action);
    }

    public function post(string $pattern, string $controller, string $action): void
    {
        $this->add('POST', $pattern, $controller, $action);
    }

    public function put(string $pattern, string $controller, string $action): void
    {
        $this->add('PUT', $pattern, $controller, $action);
    }

    public function delete(string $pattern, string $controller, string $action): void
    {
        $this->add('DELETE', $pattern, $controller, $action);
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method;
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        $decodedPath = rawurldecode($request->path);

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $decodedPath, $matches) === 1) {
                $params = [];
                foreach ($matches as $k => $v) {
                    if (is_string($k)) {
                        $params[$k] = $v;
                    }
                }
                [$controllerClass, $action] = $route['handler'];
                $controller = new $controllerClass($request);
                $controller->$action($params);
                return;
            }
        }

        $base = new \Potmum\Controllers\BaseController($request);
        $base->renderError(404, 'Not Found');
    }
}
