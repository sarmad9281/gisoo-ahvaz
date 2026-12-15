<?php

declare(strict_types=1);

/**
 * A shared transaction mutex for every supported order insert and admin card change.
 * The lock lives in the existing settings table; this class never changes its value
 * after first creation, and every caller must hold the same PDO transaction to commit.
 */
final class SettingsOrderLock
{
    public const SENTINEL_KEY = '_phase4a_order_card_lock';

    public static function acquire(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('The order/card mutex requires an active transaction.');
        }

        // INSERT IGNORE establishes the sentinel without creating an RR consistent-read
        // snapshot. The locking read is a current read and serializes every caller.
        // Concurrent first-time creators may wait on the duplicate key; test code must
        // account for MySQL 5.7 INFORMATION_SCHEMA refresh latency when observing that.
        $insert = $pdo->prepare(
            'INSERT IGNORE INTO `settings` (`key`, `value_json`) VALUES (:key, \'true\')'
        );
        $insert->execute([':key' => self::SENTINEL_KEY]);

        $lock = $pdo->prepare('SELECT `key` FROM `settings` WHERE `key` = :key FOR UPDATE');
        $lock->execute([':key' => self::SENTINEL_KEY]);
        if ($lock->fetchColumn() !== self::SENTINEL_KEY) {
            throw new RuntimeException('Unable to establish the order/card transaction mutex.');
        }
    }
}
