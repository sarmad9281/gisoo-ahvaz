<?php

/**
 * روتر مخصوص PHP Built-in Server (فقط برای توسعه لوکال)
 *
 * اجرا:
 *   php -S localhost:8000 -t public public/router.php
 *
 * روی هاست cPanel این فایل استفاده نمی‌شود؛ آنجا .htaccess کار rewrite را انجام می‌دهد.
 */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = __DIR__ . $path;

// فایل استاتیک موجود (CSS/JS/تصویر/فونت) را مستقیم سرو کن
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) {
    return false;
}

require __DIR__ . '/index.php';
