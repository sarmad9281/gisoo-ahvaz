<?php

declare(strict_types=1);

/**
 * MySQL-server advisory mutex for all application-managed category hierarchy
 * writes. Direct SQL/older code that does not take this lock is outside the
 * serialization guarantee and must not mutate category parent/active fields.
 */
final class CategoryHierarchyLock
{
    private const LOCK_NAME = 'gisoo_category_hierarchy_v1';

    public static function acquire(PDO $pdo, int $timeoutSeconds = 5): bool
    {
        if ($timeoutSeconds < 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('Invalid category lock timeout.');
        }
        $statement = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout_seconds)');
        $statement->execute([
            ':lock_name' => self::LOCK_NAME,
            ':timeout_seconds' => $timeoutSeconds,
        ]);
        return (int) $statement->fetchColumn() === 1;
    }

    public static function release(PDO $pdo): bool
    {
        $statement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $statement->execute([':lock_name' => self::LOCK_NAME]);
        return (int) $statement->fetchColumn() === 1;
    }
}
