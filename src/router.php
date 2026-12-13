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
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable|array}> */
    private array $routes = [];

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function get(string $path, callable|array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function post(string $path, callable|array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    private function add(string $method, string $path, callable|array $handler): void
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
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        $basePath = (string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? '');
        $basePath = rtrim('/' . trim($basePath, '/'), '/');
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
            $path = $path === '' ? '/' : $path;
        }

        $path = '/' . trim($path, '/');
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
                $handler = $route['handler'];
                if (is_array($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1]) && class_exists($handler[0])) {
                    $handler = [new $handler[0](), $handler[1]];
                }
                $handler(...array_values($params));
                return;
            }
        }

        // هیچ مسی پیدا نشد → 404
        view('pages/404', ['title' => 'صفحه پیدا نشد'], 404);
    }
}
