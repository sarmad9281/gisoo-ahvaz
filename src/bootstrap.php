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
require $basePath . '/src/models/ProductImageStorage.php';
require $basePath . '/src/models/ReceiptStorage.php';
require $basePath . '/src/models/ProductImageWriteTransaction.php';
require $basePath . '/src/models/AdminManagement.php';
require $basePath . '/src/models/Banner.php';
require $basePath . '/src/models/HomepageContent.php';
require $basePath . '/src/models/HomepageAdmin.php';
require $basePath . '/src/models/Wishlist.php';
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
require $basePath . '/src/controllers/PageController.php';
require $basePath . '/src/controllers/OwnerController.php';
require $basePath . '/src/controllers/WishlistController.php';
require $basePath . '/src/controllers/CartController.php';
require $basePath . '/src/controllers/CheckoutController.php';
require $basePath . '/src/controllers/AdminController.php';
require $basePath . '/src/controllers/AuthController.php';
require $basePath . '/src/controllers/AccountController.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}
