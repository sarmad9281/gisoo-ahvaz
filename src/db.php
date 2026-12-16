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

        // Optional full DSN override (for example sqlite:/path/file during local
        // development or automated health tests). Production keeps using the
        // MySQL DSN built from the individual fields below.
        $dsn = trim((string) config('db.dsn', ''));
        if ($dsn === '') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
        }

        try {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // Prepared Statement واقعی
            ];
            // Bound the connection attempt so a down database fails fast
            // instead of hanging a release health probe or a visitor request.
            if (str_starts_with($dsn, 'mysql:')) {
                $options[PDO::ATTR_TIMEOUT] = (int) config('db.timeout', 5);
            }
            self::$pdo = new PDO($dsn, $user, $pass, $options);
            if (str_starts_with($dsn, 'mysql:')) self::$pdo->exec("SET time_zone = '+03:30'");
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
