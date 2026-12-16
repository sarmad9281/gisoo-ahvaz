<?php

declare(strict_types=1);

/**
 * لودر کانفیگ — گیسو بیوتی
 *
 * اولویت: config/config.local.php (مخصوص هر محیط، کامیت نمی‌شود)
 * در غیر این صورت: config/config.example.php (مقادیر پیش‌فرض امن)
 */

final class AppConfig
{
    /** @var array<string, mixed> */
    private static array $data = [];

    /** Absolute path of the config file that was actually loaded. */
    private static string $sourceFile = '';

    public static function load(string $basePath): void
    {
        $local   = $basePath . '/config/config.local.php';
        $example = $basePath . '/config/config.example.php';
        // Release layout: the real config lives outside every release directory
        // (shared/config.local.php) and is referenced by the release gate.
        $shared  = defined('GISOO_SHARED_CONFIG') ? (string) GISOO_SHARED_CONFIG : '';

        if ($shared !== '' && is_file($shared)) {
            $file = $shared;
        } elseif (is_file($local)) {
            $file = $local;
        } else {
            $file = $example;
        }
        self::$sourceFile = $file;
        $data = require $file;

        if (is_array($data)) {
            self::$data = $data;
        }

        $timezone = self::get('app.timezone', 'Asia/Tehran');
        if (!is_string($timezone) || $timezone === '' || !in_array($timezone, timezone_identifiers_list(), true)) $timezone = 'Asia/Tehran';
        date_default_timezone_set($timezone);
    }

    /** مسیر فایل کانفیگی که واقعاً بارگذاری شد (برای بررسی سلامت انتشار). */
    public static function sourceFile(): string
    {
        return self::$sourceFile;
    }

    /**
     * خواندن مقدار با کلید نقطه‌ای، مثلاً: config('db.host')
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$data;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

/** میانبر برای خواندن کانفیگ */
function config(string $key, mixed $default = null): mixed
{
    return AppConfig::get($key, $default);
}
