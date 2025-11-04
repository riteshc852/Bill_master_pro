<?php
declare(strict_types=1);

namespace Core;

class Router {
    private array $routes = [];
    private $fallbackHandler = null;

    public function get(string $pattern, callable $handler): void { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, callable $handler): void { $this->add('POST', $pattern, $handler); }
    public function put(string $pattern, callable $handler): void { $this->add('PUT', $pattern, $handler); }
    public function delete(string $pattern, callable $handler): void { $this->add('DELETE', $pattern, $handler); }
    public function fallback(callable $handler): void { $this->fallbackHandler = $handler; }

    private function add(string $method, string $pattern, callable $handler): void {
        $this->routes[$method][] = [
            'regex' => $this->toRegex($pattern),
            'handler' => $handler,
        ];
    }

    private function toRegex(string $pattern): string {
        // Pattern is already a regex if it contains capture groups; anchor it
        if (preg_match('/[()\\d+]/', $pattern)) {
            return '#^' . $pattern . '$#';
        }
        // Escape slashes and anchor
        $escaped = str_replace('/', '\/', $pattern);
        return '#^' . $escaped . '$#';
    }

    public function dispatch(string $method, string $uri): void {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $m)) {
                array_shift($m);
                call_user_func_array($route['handler'], $m);
                return;
            }
        }
        if ($this->fallbackHandler) {
            call_user_func($this->fallbackHandler);
            return;
        }
        http_response_code(404);
        echo json_encode(['message' => 'Route not found']);
    }
}



