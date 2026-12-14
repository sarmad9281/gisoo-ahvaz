<?php

declare(strict_types=1);

/**
 * مدل تنظیمات فروشگاه — جدول settings (key / value_json)
 * مقادیر JSON decode می‌شوند؛ در نبود دیتابیس از SampleData استفاده می‌شود.
 */

final class Setting
{
    /** @var array<string, mixed>|null */
    private static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Read one setting with a MySQL current read while the caller holds the shared
     * transaction mutex. Unlike SELECT through all(), this bypasses an RR snapshot
     * and request-local cache primed before the mutex was acquired.
     */
    public static function getForUpdate(PDO $pdo, string $key, mixed $default = null): mixed
    {
        $stmt = $pdo->prepare('SELECT `value_json` FROM `settings` WHERE `key` = :key LIMIT 1 FOR UPDATE');
        $stmt->execute([':key' => $key]);
        $json = $stmt->fetchColumn();
        if ($json === false) {
            return $default;
        }
        $decoded = json_decode((string) $json, true);
        return $decoded ?? $json;
    }

    /** Invalidate request-local values after entering a transaction that serializes on settings. */
    public static function invalidateCache(): void
    {
        self::$cache = null;
    }

    /** Store a JSON-serializable setting and invalidate the per-request cache. */
    public static function set(string $key, mixed $value): void
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 120) {
            throw new InvalidArgumentException('Invalid setting key.');
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Settings cannot be persisted without a database connection.');
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $stmt = $pdo->prepare(
            'INSERT INTO `settings` (`key`, `value_json`) VALUES (:setting_key, :value_json)
             ON DUPLICATE KEY UPDATE `value_json` = VALUES(`value_json`)'
        );
        $stmt->execute([':setting_key' => $key, ':value_json' => $json]);
        self::invalidateCache();
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            self::$cache = SampleData::settings();
            return self::$cache;
        }

        $rows = $pdo->query('SELECT `key`, `value_json` FROM `settings`')->fetchAll();
        $data = [];
        foreach ($rows as $row) {
            $key = (string) $row['key'];
            if ($key === SettingsOrderLock::SENTINEL_KEY) {
                continue;
            }
            $decoded = json_decode((string) $row['value_json'], true);
            $data[$key] = $decoded ?? $row['value_json'];
        }

        // پیش‌فرض‌های کانفیگ برای پرچم‌ها/هزینه‌ها اگر در دیتابیس نبود
        if (!array_key_exists('payment_zarinpal', $data)) {
            $data['payment_zarinpal'] = (bool) config('features.zarinpal', false);
        }
        if (!array_key_exists('payment_card_transfer', $data)) {
            $data['payment_card_transfer'] = (bool) config('features.card_transfer', true);
        }
        if (!array_key_exists('sms_enabled', $data)) {
            $data['sms_enabled'] = (bool) config('features.sms', false);
        }
        if (!array_key_exists('shipping_ahvaz_cost', $data)) {
            $data['shipping_ahvaz_cost'] = (int) config('shipping.ahvaz_cost', 100000);
        }
        if (!array_key_exists('shipping_post_cost', $data)) {
            $data['shipping_post_cost'] = (int) config('shipping.post_cost', 195000);
        }
        if (!array_key_exists('card_number', $data)) {
            $data['card_number'] = '';
        }
        if (!array_key_exists('card_owner', $data)) {
            $data['card_owner'] = '';
        }

        self::$cache = $data;
        return self::$cache;
    }
}
