<?php

declare(strict_types=1);

/**
 * روتر ساده با URL تمیز — گیسو بیوتی
 *
 * مثال:
 *   $router->get('/category/{slug}', [CategoryController::class, 'show']);
 *   $router->post('/cart/add', [PageController::class, 'cartAdd']);
 */

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $pattern = '/' . trim($path, '/');
        // تبدیل {param} به گروه regex
        $regex = preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [
            'method'  => $method,
            'pattern' => $pattern,
            'regex'   => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = '/' . trim($uri, '/');
        if ($path === '/') {
            $path = '/';
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $matches) === 1) {
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = urldecode($value);
                    }
                }
                ($route['handler'])(...array_values($params));
                return;
            }
        }

        // هیچ مسی پیدا نشد → 404
        view('pages/404', ['title' => 'صفحه پیدا نشد'], 404);
    }
}
