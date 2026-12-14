<?php

declare(strict_types=1);

/**
 * اتصال دیتابیس با PDO — گیسو بیوتی
 *
 * - همه کوئری‌ها باید با Prepared Statement اجرا شوند.
 * - اگر اتصال برقرار نشود، در حالت توسعه مقدار null برمی‌گردد تا مدل‌ها
 *   از داده نمونه استفاده کنند؛ در production خطای کنترل‌شده ۵۰۳ رخ می‌دهد.
 */

final class DatabaseUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Database service unavailable.');
    }
}

final class Database
{
    private static ?PDO $pdo = null;
    private static bool $tried = false;

    public static function connection(): ?PDO
    {
        if (self::$tried) {
            return self::$pdo;
        }
        self::$tried = true;

        $host    = (string) config('db.host', '127.0.0.1');
        $port    = (int) config('db.port', 3306);
        $name    = (string) config('db.name', 'gisoo_beauty');
        $user    = (string) config('db.user', 'root');
        $pass    = (string) config('db.pass', '');
        $charset = (string) config('db.charset', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // Prepared Statement واقعی
            ]);
        } catch (PDOException $e) {
            error_log('Gisoo DB connection failed (' . get_class($e) . ').');
            self::$pdo = null;

            // Never disguise a production connection failure as an empty sample store.
            if (!(bool) config('app.debug', true)) {
                throw new DatabaseUnavailableException();
            }
        }

        return self::$pdo;
    }

    public static function available(): bool
    {
        return self::connection() !== null;
    }
}
