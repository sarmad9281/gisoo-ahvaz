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

        // INSERT IGNORE safely establishes the mutex when absent. A conflicting insert
        // waits for the creator, then the locking read obtains the current row version.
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
