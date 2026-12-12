<?php

declare(strict_types=1);

/**
 * Front Controller — گیسو بیوتی
 * نقطه ورود همه درخواست‌ها (روی cPanel با .htaccess به اینجا rewrite می‌شود).
 */

require dirname(__DIR__) . '/src/bootstrap.php';

$router = new Router();

// فروشگاه
$router->get('/', [HomeController::class, 'index']);
$router->get('/category/{slug}', [CategoryController::class, 'show']);
$router->get('/product/{slug}', [ProductController::class, 'show']);

// سبد / تسویه (فاز ۲)
$router->get('/cart', [PageController::class, 'cart']);
$router->get('/checkout', [PageController::class, 'checkout']);
$router->post('/cart/add', [PageController::class, 'cartAdd']);

// حساب کاربری (فاز ۳)
$router->get('/auth', [PageController::class, 'auth']);
$router->get('/order/track', [PageController::class, 'orderTrack']);

// صفحات ثابت (فاز ۵)
$router->get('/about', [PageController::class, 'about']);
$router->get('/contact', [PageController::class, 'contact']);
$router->get('/faq', [PageController::class, 'faq']);
$router->get('/policy/shipping', [PageController::class, 'shippingPolicy']);
$router->get('/policy/returns', [PageController::class, 'returnsPolicy']);
$router->get('/policy/privacy', [PageController::class, 'privacyPolicy']);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

ob_start();
try {
    $router->dispatch($method, $uri);
    ob_end_flush();
} catch (DatabaseUnavailableException) {
    ob_end_clean();
    http_response_code(503);
    require dirname(__DIR__) . '/src/views/pages/service-unavailable.php';
}
