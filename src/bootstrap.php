<?php

declare(strict_types=1);

/**
 * بوت‌استرپ اپلیکیشن — گیسو بیوتی
 * از public/index.php صدا زده می‌شود.
 */

$basePath = dirname(__DIR__);

require $basePath . '/src/config.php';
AppConfig::load($basePath);

// نمایش خطاها فقط در توسعه؛ production خطاها را در لاگ نگه می‌دارد.
if ((PHP_SAPI === 'cli-server' || PHP_SAPI === 'cli') && (bool) config('app.debug', true)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

require_once $basePath . '/src/models/Jalali.php';
require $basePath . '/src/db.php';
require $basePath . '/src/sample_data.php';
require $basePath . '/src/models/SettingsOrderLock.php';
require $basePath . '/src/models/CategoryHierarchyLock.php';
require $basePath . '/src/models/Setting.php';
require $basePath . '/src/models/Support.php';
require $basePath . '/src/models/Category.php';
require $basePath . '/src/models/Product.php';
require_once $basePath . '/src/models/ProductAttribute.php';
require_once $basePath . '/src/models/ProductVariant.php';
require_once $basePath . '/src/models/CatalogFilter.php';
require $basePath . '/src/models/ProductImageStorage.php';
require $basePath . '/src/models/ReceiptStorage.php';
require $basePath . '/src/models/ProductImageWriteTransaction.php';
require $basePath . '/src/models/AdminManagement.php';
require $basePath . '/src/models/Banner.php';
require $basePath . '/src/models/HomepageContent.php';
require $basePath . '/src/models/HomepageAdmin.php';
require $basePath . '/src/models/Wishlist.php';
require_once $basePath . '/src/models/Review.php';
require $basePath . '/src/models/Cart.php';
require $basePath . '/src/models/Coupon.php';
require $basePath . '/src/models/Checkout.php';
require $basePath . '/src/models/AdminSettings.php';
require $basePath . '/src/models/Order.php';
require $basePath . '/src/models/OrderManagement.php';
require $basePath . '/src/models/User.php';
require $basePath . '/src/models/Address.php';
require $basePath . '/src/models/AuthRateLimit.php';
require $basePath . '/src/helpers.php';
require $basePath . '/src/router.php';
require $basePath . '/src/controllers/Controller.php';
require $basePath . '/src/controllers/HomeController.php';
require $basePath . '/src/controllers/CategoryController.php';
require $basePath . '/src/controllers/CategoriesController.php';
require $basePath . '/src/controllers/ProductController.php';
require_once $basePath . '/src/controllers/ReviewController.php';
require $basePath . '/src/controllers/PageController.php';
require $basePath . '/src/controllers/OwnerController.php';
require $basePath . '/src/controllers/WishlistController.php';
require $basePath . '/src/controllers/CartController.php';
require $basePath . '/src/controllers/CheckoutController.php';
require $basePath . '/src/controllers/AdminController.php';
require $basePath . '/src/controllers/AuthController.php';
require $basePath . '/src/controllers/AccountController.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionLifetime = 2_592_000; // 30 days sliding lifetime for customer sessions
    if (PHP_SAPI !== 'cli' && strtolower((string) ini_get('session.save_handler')) === 'files') {
        $sessionCandidate = defined('GISOO_SHARED_CONFIG')
            ? dirname((string) constant('GISOO_SHARED_CONFIG')) . '/sessions'
            : $basePath . '/storage/sessions';
        if (!is_link($sessionCandidate) && (is_dir($sessionCandidate) || @mkdir($sessionCandidate, 0700, true) || is_dir($sessionCandidate))) {
            $resolvedSessionDir = realpath($sessionCandidate);
            $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
            $insideDocRoot = is_string($docRoot) && is_string($resolvedSessionDir)
                && ($resolvedSessionDir === $docRoot || str_starts_with($resolvedSessionDir, rtrim($docRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR));
            if (is_string($resolvedSessionDir) && !$insideDocRoot && is_writable($resolvedSessionDir)) {
                $htaccess = $resolvedSessionDir . '/.htaccess';
                if (!is_file($htaccess)) {
                    @file_put_contents(
                        $htaccess,
                        "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n",
                        LOCK_EX
                    );
                }
                @session_save_path($resolvedSessionDir);
            }
        }
    }

    @ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    @ini_set('session.cookie_lifetime', (string) $sessionLifetime);
    @ini_set('session.gc_probability', '1');
    @ini_set('session.gc_divisor', '200');

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();

    // Refresh the session file mtime (bypassing lazy_write) and slide the browser
    // cookie expiry at most once per hour for signed-in customers on non-POST requests.
    if (
        PHP_SAPI !== 'cli'
        && !empty($_SESSION['user_id'])
        && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST'
    ) {
        $now = time();
        $lastTouch = is_int($_SESSION['_session_touched_at'] ?? null) ? $_SESSION['_session_touched_at'] : 0;
        if ($now - $lastTouch >= 3600) {
            $_SESSION['_session_touched_at'] = $now;
            if (!headers_sent() && session_id() !== '') {
                setcookie(session_name(), session_id(), [
                    'expires' => $now + $sessionLifetime,
                    'path' => '/',
                    'secure' => $https,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }
}
