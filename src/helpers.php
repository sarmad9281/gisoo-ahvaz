<?php

declare(strict_types=1);

if (!class_exists('Jalali', false)) require_once __DIR__ . '/models/Jalali.php';

/**
 * هلپرهای عمومی — گیسو بیوتی (فاز ۰)
 */

/** Escape خروجی برای جلوگیری از XSS */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** تبدیل ارقام لاتین به فارسی */
function fa_num(mixed $value): string
{
    $map = [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ',' => '٬', '.' => '٫',
    ];
    return strtr((string) $value, $map);
}

function fa_date(?string $value, bool $withMonthName = false): string { return Jalali::formatDate($value, $withMonthName); }
function fa_datetime(?string $value, bool $withWeekday = false, bool $withMonthName = true): string { return Jalali::formatDateTime($value, $withWeekday, $withMonthName); }
function fa_year(): string { return Jalali::toPersianDigits(Jalali::currentYear()); }

/** فرمت قیمت به تومان با ارقام فارسی، مثلاً: ۱٬۲۵۰٬۰۰۰ تومان */
function toman(int|float $amount): string
{
    return fa_num(number_format((float) $amount, 0, '.', ',')) . ' تومان';
}

/** ساخت URL داخلی با base_url */
function url(string $path = '/'): string
{
    $base = rtrim((string) config('app.base_url', ''), '/');
    $path = '/' . ltrim($path, '/');
    return $base . $path;
}

/** Build an absolute URL for an internal path or relative public asset. */
function absolute_url(string $path = '/'): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $relativeUrl = str_starts_with($path, '/') ? $path : url($path);
    if (preg_match('#^https?://#i', $relativeUrl) === 1) {
        return $relativeUrl;
    }
    if (!str_starts_with($relativeUrl, '/')) {
        $relativeUrl = '/' . $relativeUrl;
    }

    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $labelPattern = '(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)';
    $hostnamePattern = $labelPattern . '(?:\\.' . $labelPattern . ')*';
    if ($host === '' || strlen($host) > 255 || preg_match('/[\\x00-\\x20\\x7f\\\\\\/@?#]/', $host) === 1
        || preg_match('/^(?:\\[[0-9a-f:.]+\\]|' . $hostnamePattern . ')(?::([0-9]{1,5}))?$/iD', $host, $hostParts) !== 1) {
        return $relativeUrl;
    }
    if (isset($hostParts[1]) && (int) $hostParts[1] > 65535) {
        return $relativeUrl;
    }

    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || $forwardedProto === 'https';
    return ($isHttps ? 'https://' : 'http://') . $host . $relativeUrl;
}

/** Resolve a public asset against supported development and shared-host layouts. */
function public_asset_path(string $path): ?string
{
    $relativePath = ltrim(str_replace('\\', '/', $path), '/');
    if ($relativePath === '' || preg_match('#(?:^|/)\.\.(?:/|$)#', $relativePath) === 1) {
        return null;
    }

    $candidates = [
        dirname(__DIR__) . '/public/assets/' . $relativePath,
        dirname(__DIR__, 2) . '/public_html/assets/' . $relativePath,
    ];
    $documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($documentRoot !== '') {
        $candidates[] = $documentRoot . '/assets/' . $relativePath;
    }

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

/** Resolve the stable, deploy-preserved uploads tree without allowing path traversal. */
function public_upload_path(string $path): ?string
{
    $relativePath = ltrim(str_replace('\\', '/', $path), '/');
    if ($relativePath === '' || preg_match('#(?:^|/)\\.\\.(?:/|$)#', $relativePath) === 1) {
        return null;
    }
    if (defined('GISOO_SHARED_UPLOADS')) {
        $sharedPath = rtrim((string) constant('GISOO_SHARED_UPLOADS'), DIRECTORY_SEPARATOR);
        if ($sharedPath === '' || is_link($sharedPath) || !is_dir($sharedPath)) {
            return null;
        }
        $sharedRoot = realpath($sharedPath);
        if (!is_string($sharedRoot)) {
            return null;
        }
        $candidate = realpath($sharedRoot . DIRECTORY_SEPARATOR . $relativePath);
        if (!is_string($candidate) || !is_file($candidate)
            || !str_starts_with($candidate, rtrim($sharedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $candidate;
    }
    $candidates = [
        dirname(__DIR__) . '/public/uploads/' . $relativePath,
        dirname(__DIR__, 2) . '/public_html/uploads/' . $relativePath,
    ];
    $documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($documentRoot !== '') {
        array_unshift($candidates, $documentRoot . '/uploads/' . $relativePath);
    }
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

/** ساخت URL برای asset (CSS/JS/تصویر/فونت) */
function asset(string $path): string
{
    static $versions = [];

    $relativePath = ltrim($path, '/');
    // Reject traversal/control characters before constructing any URL. Managed
    // product uploads have a strict generated-name format; all other static
    // assets in a release are pinned to that release's SHA.
    $unsafePath = str_contains($relativePath, "\0") || str_contains($relativePath, "\\")
        || preg_match('/[\x00-\x1f\x7f]/', $relativePath) === 1
        || preg_match('#(?:^|/)\.\.(?:/|$)#', $relativePath) === 1;
    $isProductUpload = str_starts_with($relativePath, 'uploads/products/');
    $isCatalogUpload = str_starts_with($relativePath, 'uploads/catalog/');
    $validCatalogUpload = preg_match('#\Auploads/catalog/(?:ormus|cyspersa|revival)/([a-z0-9.-]+\.jpg)\z#D', $relativePath, $catalogParts) === 1 && !str_contains($catalogParts[1], '..');
    if ($unsafePath || ($isProductUpload && preg_match('#\Auploads/products/[a-f0-9]{64}\.jpg\z#D', $relativePath) !== 1) || ($isCatalogUpload && !$validCatalogUpload)) {
        $relativePath = 'icons/3d/sparkle.svg';
        $isProductUpload = false;
        $isCatalogUpload = false;
    }
    $isUpload = $isProductUpload || $isCatalogUpload;
    // In the immutable release layout the gate serves assets from the release
    // pinned in the URL, so a page rendered by one release never mixes assets
    // from another release that becomes active while the page is loading.
    $assetPrefix = defined('GISOO_RELEASE_SHA') ? '/assets/' . (string) GISOO_RELEASE_SHA . '/' : '/assets/';
    $assetUrl = $isUpload ? url('/' . $relativePath) : url($assetPrefix . $relativePath);
    if (!array_key_exists($relativePath, $versions)) {
        $filePath = $isUpload
            ? public_upload_path(substr($relativePath, strlen('uploads/')))
            : public_asset_path($relativePath);
        $modifiedAt = $filePath !== null ? @filemtime($filePath) : false;
        $versions[$relativePath] = $modifiedAt === false ? null : (string) $modifiedAt;
    }

    if ($versions[$relativePath] !== null) {
        $assetUrl .= (str_contains($assetUrl, '?') ? '&' : '?') . 'v=' . rawurlencode($versions[$relativePath]);
    }
    return $assetUrl;
}

/** Display-only generic catalog art; never writes image records or upload files. */
function catalog_demo_image(?string $path, array $product): string
{
    $path = trim($path ?? '');
    // Sparkle is an explicit placeholder, not a missing image.
    if ($path === 'icons/3d/sparkle.svg') return $path;
    $categoryIcons = ['icons/3d/perfume.svg', 'icons/3d/skincare.svg', 'icons/3d/haircare.svg', 'icons/3d/makeup.svg', 'icons/3d/accessories.svg'];
    if ($path !== '' && !in_array($path, $categoryIcons, true)) return $path;
    $slug = (string) ($product['category_slug'] ?? '');
    $name = (string) ($product['name'] ?? '');
    $file = match ($slug) {
        'perfume' => 'p-perfume.jpg',
        'skincare' => str_contains($name, 'سرم') ? 'p-serum.jpg' : 'p-cream.jpg',
        'haircare' => str_contains($name, 'شامپو') ? 'p-shampoo.jpg' : 'p-serum.jpg',
        'makeup' => str_contains($name, 'رژ') ? 'p-lipstick.jpg' : 'p-cream.jpg',
        'accessories' => 'cat-accessories.jpg',
        default => 'p-cream.jpg',
    };
    $demo = 'img/catalog/' . $file;
    return public_asset_path($demo) !== null ? $demo : ($path !== '' ? $path : 'icons/3d/sparkle.svg');
}

/** Only substitute known category placeholders; preserve uploaded or custom images. */
function catalog_category_image(?string $path, string $slug): string
{
    $path = trim($path ?? '');
    if (($path === '' || preg_match('#^icons/3d/[^/]+\.svg$#iD', $path) === 1)
        && in_array($slug, ['perfume', 'skincare', 'haircare', 'makeup', 'accessories'], true)) {
        $demo = 'img/catalog/cat-' . $slug . '.jpg';
        if (public_asset_path($demo) !== null) return $demo;
    }
    return $path !== '' ? $path : 'icons/3d/sparkle.svg';
}

/** Short, customer-facing next step; payment review differs from unpaid orders. */
function order_tracking_hint(array $order): string
{
    $status = (string)($order['status'] ?? '');
    $payment = (string)($order['payment_status'] ?? '');
    if ($status === 'awaiting_payment') {
        return match ($payment) {
            'pending' => 'در حال بررسی رسید',
            'rejected' => 'رسید رد شد؛ دوباره ارسال کنید',
            'paid' => 'پرداخت تأیید شده؛ جزئیات را ببینید',
            default => 'رسید را بفرستید',
        };
    }
    return match ($status) {
        'pending' => 'در حال بررسی سفارش',
        'processing' => 'در حال آماده‌سازی',
        'shipped' => 'ارسال شده؛ جزئیات را ببینید',
        'completed' => 'تحویل شده',
        'cancelled' => 'سفارش لغو شده',
        'refunded' => 'سفارش مرجوع شده',
        default => 'جزئیات سفارش را ببینید',
    };
}

/** درصد تخفیف محصول (اگر sale_price معتبر باشد) */
function discount_percent(array $product): int
{
    $price = (int) ($product['price_toman'] ?? 0);
    $sale  = (int) ($product['sale_price_toman'] ?? 0);
    if ($price <= 0 || $sale <= 0 || $sale >= $price) {
        return 0;
    }
    return (int) round(($price - $sale) / $price * 100);
}

/** قیمت نهایی قابل نمایش محصول */
function final_price(array $product): int
{
    $sale  = (int) ($product['sale_price_toman'] ?? 0);
    $price = (int) ($product['price_toman'] ?? 0);
    return ($sale > 0 && $sale < $price) ? $sale : $price;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $token = (string) ($_POST['_token'] ?? '');
    return $token !== '' && hash_equals(csrf_token(), $token);
}

/** Admin CSRF is namespaced so rotating it never invalidates customer or /malek forms. */
function admin_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (!is_string($_SESSION['_admin_csrf_token'] ?? null) || $_SESSION['_admin_csrf_token'] === '') {
        $_SESSION['_admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_admin_csrf_token'];
}

function admin_csrf_field(): string
{
    return '<input type="hidden" name="_admin_token" value="' . e(admin_csrf_token()) . '">';
}

function admin_csrf_verify(): bool
{
    $submitted = $_POST['_admin_token'] ?? null;
    $stored = $_SESSION['_admin_csrf_token'] ?? null;
    return is_string($submitted) && $submitted !== '' && is_string($stored) && $stored !== ''
        && hash_equals($stored, $submitted);
}

/* ---------- Flash messages ---------- */

function flash_set(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

/** @return array{type: string, message: string}|null */
function flash_get(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($flash) ? $flash : null;
}

/* ---------- View rendering ---------- */

/**
 * رندر یک ویو داخل لی‌اوت اصلی.
 * $view مثلاً: 'pages/home' — فایل src/views/pages/home.php
 */
function view(string $view, array $data = [], int $status = 200): void
{
    http_response_code($status);

    $file = __DIR__ . '/views/' . $view . '.php';
    if (!is_file($file)) {
        error_log('View not found: ' . $view);
        http_response_code(500);
        echo 'خطای داخلی سرور';
        return;
    }

    // متغیرهای $data را در scope ویو در دسترس قرار می‌دهیم
    extract($data, EXTR_SKIP);

    $layout = __DIR__ . '/views/layouts/main.php';
    require $layout;
}

/** ریدایرکت HTTP */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/** مقدار تنظیمات فروشگاه (از جدول settings یا پیش‌فرض) */
function setting(string $key, mixed $default = null): mixed
{
    return Setting::get($key, $default);
}
