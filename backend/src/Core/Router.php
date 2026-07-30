<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, array $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function patch(string $path, array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    private function add(string $method, string $path, array $handler, array $middleware = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): mixed
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }

            $pattern = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $route['path']);
            $pattern = '#^' . $pattern . '$#';

            if (!preg_match($pattern, $request->path(), $matches)) {
                continue;
            }

            $params = array_filter(
                $matches,
                static fn (string|int $key): bool => is_string($key),
                ARRAY_FILTER_USE_KEY
            );

            [$class, $method] = $route['handler'];

            if (!class_exists($class) || !method_exists($class, $method)) {
                throw new RuntimeException(sprintf('Handler %s::%s is not callable.', $class, $method));
            }

            $controller = new $class();
            $pipeline = array_reduce(
                array_reverse($route['middleware']),
                static function (callable $next, string $middlewareClass): callable {
                    return static function (Request $request, array $params) use ($middlewareClass, $next) {
                        $middleware = new $middlewareClass();
                        return $middleware->handle($request, static fn (Request $request) => $next($request, $params));
                    };
                },
                static fn (Request $request, array $params) => $controller->$method($request, $params)
            );

            return $pipeline($request, $params);
        }

        return Response::error('Endpoint not found.', 404);
    }
}
