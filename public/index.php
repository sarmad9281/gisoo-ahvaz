<?php

declare(strict_types=1);

/**
 * Front Controller — گیسو بیوتی
 * نقطه ورود همه درخواست‌ها (روی cPanel با .htaccess به اینجا rewrite می‌شود).
 */

require dirname(__DIR__) . '/src/bootstrap.php';

$router = new Router();

// Store-admin panel — independent of both customer accounts and /malek.
$router->get('/admin/login', [AdminController::class, 'login']);
$router->post('/admin/login', [AdminController::class, 'authenticate']);
$router->post('/admin/logout', [AdminController::class, 'logout']);
$router->get('/admin', [AdminController::class, 'dashboard']);
$router->get('/admin/reviews', [AdminController::class, 'reviews']);
$router->post('/admin/reviews/{id}/approve', [AdminController::class, 'approveReview']);
$router->post('/admin/reviews/{id}/reject', [AdminController::class, 'rejectReview']);
$router->post('/admin/reviews/{id}/delete', [AdminController::class, 'deleteReview']);
$router->get('/admin/orders', [AdminController::class, 'orders']);
$router->get('/admin/orders/{id}', [AdminController::class, 'orderDetail']);
$router->get('/admin/orders/{id}/receipt', [AdminController::class, 'orderReceipt']);
$router->post('/admin/orders/{id}/payment', [AdminController::class, 'reviewOrderPayment']);
$router->post('/admin/orders/{id}/status', [AdminController::class, 'updateOrderStatus']);
$router->get('/admin/homepage', [AdminController::class, 'homepage']);
$router->get('/admin/homepage/banners/new', [AdminController::class, 'bannerForm']);
$router->post('/admin/homepage/banners/save', [AdminController::class, 'saveBanner']);
$router->get('/admin/homepage/banners/{id}', [AdminController::class, 'bannerForm']);
$router->post('/admin/homepage/banners/{id}/toggle', [AdminController::class, 'toggleBannerActive']);
$router->post('/admin/homepage/banners/{id}/delete', [AdminController::class, 'deleteBanner']);
$router->get('/admin/homepage/highlights/new', [AdminController::class, 'highlightForm']);
$router->post('/admin/homepage/highlights/save', [AdminController::class, 'saveHighlight']);
$router->get('/admin/homepage/highlights/{id}', [AdminController::class, 'highlightForm']);
$router->post('/admin/homepage/highlights/{id}/toggle', [AdminController::class, 'toggleHighlightActive']);
$router->post('/admin/homepage/highlights/{id}/delete', [AdminController::class, 'deleteHighlight']);
$router->post('/admin/homepage/highlights/{id}/stories/add', [AdminController::class, 'addHighlightStory']);
$router->post('/admin/homepage/highlights/{id}/stories/{storyId}/delete', [AdminController::class, 'deleteHighlightStory']);
$router->get('/admin/deals', [AdminController::class, 'deals']);
$router->get('/admin/deals/new', [AdminController::class, 'dealForm']);
$router->post('/admin/deals/save', [AdminController::class, 'saveDeal']);
$router->get('/admin/deals/brands/new', [AdminController::class, 'brandForm']);
$router->post('/admin/deals/brands/save', [AdminController::class, 'saveBrand']);
$router->get('/admin/deals/brands/{id}', [AdminController::class, 'brandForm']);
$router->post('/admin/deals/brands/{id}/toggle', [AdminController::class, 'toggleBrand']);
$router->post('/admin/deals/brands/{id}/delete', [AdminController::class, 'deleteBrand']);
$router->get('/admin/deals/{id}', [AdminController::class, 'dealForm']);
$router->post('/admin/deals/{id}/toggle', [AdminController::class, 'toggleDealActive']);
$router->post('/admin/deals/{id}/delete', [AdminController::class, 'deleteDeal']);
$router->get('/admin/homepage/deals/new', [AdminController::class, 'legacyDealRedirect']);
$router->post('/admin/homepage/deals/save', [AdminController::class, 'legacyDealRedirect']);
$router->get('/admin/homepage/deals/{id}', [AdminController::class, 'legacyDealRedirect']);
$router->post('/admin/homepage/deals/{id}/toggle', [AdminController::class, 'legacyDealRedirect']);
$router->post('/admin/homepage/deals/{id}/delete', [AdminController::class, 'legacyDealRedirect']);
$router->get('/admin/coupons', [AdminController::class, 'coupons']);
$router->get('/admin/coupons/new', [AdminController::class, 'couponForm']);
$router->post('/admin/coupons/save', [AdminController::class, 'saveCoupon']);
$router->get('/admin/coupons/{id}', [AdminController::class, 'couponForm']);
$router->post('/admin/coupons/{id}/toggle', [AdminController::class, 'toggleCouponActive']);
$router->post('/admin/coupons/{id}/delete', [AdminController::class, 'deleteCoupon']);
$router->get('/admin/users', [AdminController::class, 'users']);
$router->post('/admin/users/{id}/toggle', [AdminController::class, 'toggleUserActive']);
$router->post('/admin/products/{id}/attributes/add', [AdminController::class, 'addProductAttribute']);
$router->post('/admin/products/{id}/attributes/{attrId}/delete', [AdminController::class, 'deleteProductAttribute']);
$router->post('/admin/products/{id}/variants/save', [AdminController::class, 'saveProductVariant']);
$router->post('/admin/products/{id}/variants/{variantId}/toggle', [AdminController::class, 'toggleProductVariant']);
$router->post('/admin/products/{id}/variants/{variantId}/delete', [AdminController::class, 'deleteProductVariant']);
$router->post('/admin/products/{id}/gallery/add', [AdminController::class, 'addProductGalleryImage']);
$router->post('/admin/products/{id}/gallery/{imageId}/delete', [AdminController::class, 'deleteProductGalleryImage']);
$router->get('/admin/settings', [AdminController::class, 'settings']);
$router->post('/admin/settings', [AdminController::class, 'saveSettings']);
$router->get('/admin/products', [AdminController::class, 'products']);
$router->get('/admin/products/new', [AdminController::class, 'productForm']);
$router->get('/admin/products/{id}', [AdminController::class, 'productForm']);
$router->post('/admin/products/save', [AdminController::class, 'saveProduct']);
$router->post('/admin/products/{id}/toggle-active', [AdminController::class, 'toggleProductActive']);
$router->post('/admin/products/{id}/purge-images', [AdminController::class, 'purgeProductImages']);
$router->get('/admin/categories', [AdminController::class, 'categories']);
$router->get('/admin/categories/new', [AdminController::class, 'categoryForm']);
$router->get('/admin/categories/{id}', [AdminController::class, 'categoryForm']);
$router->post('/admin/categories/save', [AdminController::class, 'saveCategory']);

// Owner panel — deliberately separate from customer authentication.
$router->get('/malek/login', [OwnerController::class, 'login']);
$router->post('/malek/login', [OwnerController::class, 'authenticate']);
$router->post('/malek/logout', [OwnerController::class, 'logout']);
$router->get('/malek', [OwnerController::class, 'dashboard']);
$router->post('/malek/site-lock', [OwnerController::class, 'updateLock']);
$router->post('/malek/support', [OwnerController::class, 'updateSupport']);

// Wishlist
$router->get('/wishlist', [WishlistController::class, 'index']);
$router->post('/wishlist/toggle', [WishlistController::class, 'toggle']);

// فروشگاه
$router->get('/', [HomeController::class, 'index']);
$router->get('/categories', [CategoriesController::class, 'index']);
$router->get('/products', [ProductController::class, 'index']);
$router->get('/category/{slug}', [CategoryController::class, 'show']);
$router->post('/product/{id}/review', [ReviewController::class, 'store']);
$router->get('/product/{slug}', [ProductController::class, 'show']);

// سبد / تسویه (فاز ۲)
$router->get('/cart', [CartController::class, 'index']);
$router->get('/checkout', [CheckoutController::class, 'index']);
$router->post('/checkout/coupon', [CheckoutController::class, 'previewCoupon']);
$router->post('/checkout/shipping', [CheckoutController::class, 'shippingPreview']);
$router->post('/checkout', [CheckoutController::class, 'placeOrder']);
$router->get('/order/success/{order_no}', [CheckoutController::class, 'success']);
$router->post('/cart/add', [CartController::class, 'add']);
$router->post('/cart/set', [CartController::class, 'setQuantity']);
$router->post('/cart/update', [CartController::class, 'update']);
$router->post('/cart/remove', [CartController::class, 'remove']);
$router->post('/cart/clear', [CartController::class, 'clear']);

// Customer authentication (mobile + password)
$router->get('/auth', [AuthController::class, 'show']);
$router->post('/auth/register', [AuthController::class, 'register']);
$router->post('/auth/login', [AuthController::class, 'login']);
$router->post('/auth/logout', [AuthController::class, 'logout']);
$router->get('/auth/forgot', [AuthController::class, 'forgot']);
$router->post('/auth/forgot', [AuthController::class, 'resetPassword']);
$router->get('/order/track', [AccountController::class, 'track']);

// Customer account (Phase 3)
$router->get('/account', [AccountController::class, 'dashboard']);
$router->get('/account/profile', [AccountController::class, 'profile']);
$router->post('/account/profile', [AccountController::class, 'saveProfile']);
$router->get('/account/addresses', [AccountController::class, 'addresses']);
$router->post('/account/addresses', [AccountController::class, 'createAddress']);
$router->get('/account/addresses/{id}/edit', [AccountController::class, 'editAddress']);
$router->post('/account/addresses/{id}/edit', [AccountController::class, 'updateAddress']);
$router->post('/account/addresses/{id}/delete', [AccountController::class, 'deleteAddress']);
$router->post('/account/addresses/{id}/default', [AccountController::class, 'setDefaultAddress']);
$router->get('/account/orders', [AccountController::class, 'orders']);
$router->get('/account/orders/{id}', [AccountController::class, 'orderDetail']);
$router->get('/account/orders/{id}/receipt', [AccountController::class, 'receipt']);
$router->post('/account/orders/{id}/receipt', [AccountController::class, 'uploadReceipt']);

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
    $path = parse_url($uri, PHP_URL_PATH);
    $path = is_string($path) && $path !== '' ? $path : '/';
    $basePath = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
    if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
        $path = substr($path, strlen($basePath)) ?: '/';
    }

    $isOwnerPath = $path === '/malek' || str_starts_with($path, '/malek/');
    $isOwnerLogin = $path === '/malek/login';
    $isAdminPath = $path === '/admin' || str_starts_with($path, '/admin/');
    $ownerAuthenticated = !empty($_SESSION['owner_authenticated']);
    if ($ownerAuthenticated && isset($_SESSION['owner_last_activity'])) {
        $ownerLast = filter_var($_SESSION['owner_last_activity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ownerNow = time();
        if ($ownerLast === false || $ownerNow - (int) $ownerLast >= 7200) {
            unset($_SESSION['owner_authenticated'], $_SESSION['owner_username'], $_SESSION['owner_last_activity']);
            $ownerAuthenticated = false;
        } elseif ($ownerNow - (int) $ownerLast >= 60) {
            $_SESSION['owner_last_activity'] = $ownerNow;
        }
    }

    if ($isAdminPath) {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
    }

    if ($isOwnerPath && !$isOwnerLogin && !$ownerAuthenticated) {
        redirect('/malek/login');
    }
    if ($isOwnerLogin && $ownerAuthenticated && $method === 'GET') {
        redirect('/malek');
    }

    // The /malek owner may bypass the site lock on its own routes only, never /admin.
    // Use 200 (not 503) so browsers always render the branded maintenance page.
    $ownerMayBypassLock = $ownerAuthenticated && !$isAdminPath;
    if (!$isOwnerPath && !$ownerMayBypassLock && (bool) setting('site_lock_enabled', false)) {
        http_response_code(200);
        header('X-Robots-Tag: noindex, nofollow');
        $maintenanceMessage = (string) setting('site_lock_message', 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.');
        require dirname(__DIR__) . '/src/views/pages/maintenance.php';
    } else {
        // Password resets bump the per-user version; stale customer sessions are cleared on every routed request.
        // User::validateCustomerSession only removes customer keys and leaves owner authentication untouched.
        User::validateCustomerSession();
        $router->dispatch($method, $uri);
    }
    ob_end_flush();
} catch (DatabaseUnavailableException) {
    ob_end_clean();
    http_response_code(503);
    require dirname(__DIR__) . '/src/views/pages/service-unavailable.php';
}
