<?php

declare(strict_types=1);

/** Persistent, hashed-identifier rate limits for customer login and PIN reset. */
final class AuthRateLimit
{
    /** @param array<int, string> $identifierHashes */
    public static function isBlocked(string $action, array $identifierHashes): bool
    {
        if ($identifierHashes === []) {
            return false;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            'SELECT 1 FROM `auth_rate_limits`
             WHERE `action` = :action AND `identifier_hash` = :identifier_hash
               AND `locked_until` > UTC_TIMESTAMP() LIMIT 1'
        );
        foreach (array_unique($identifierHashes) as $identifierHash) {
            $stmt->execute([':action' => $action, ':identifier_hash' => $identifierHash]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    }

    /** @param array<int, string> $identifierHashes */
    public static function recordFailure(string $action, array $identifierHashes): void
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO `auth_rate_limits` (`action`, `identifier_hash`, `attempts`, `window_started_at`, `locked_until`)
             VALUES (:action, :identifier_hash, 1, UTC_TIMESTAMP(), NULL)
             ON DUPLICATE KEY UPDATE
               `locked_until` = IF(
                   `window_started_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), NULL,
                   IF(`attempts` + 1 >= 5, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), `locked_until`)
               ),
               `attempts` = IF(
                   `window_started_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), 1,
                   LEAST(`attempts` + 1, 255)
               ),
               `window_started_at` = IF(
                   `window_started_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), UTC_TIMESTAMP(), `window_started_at`
               )'
        );
        foreach (array_unique($identifierHashes) as $identifierHash) {
            $stmt->execute([':action' => $action, ':identifier_hash' => $identifierHash]);
        }
    }

    /** @param array<int, string> $identifierHashes */
    public static function clear(string $action, array $identifierHashes): void
    {
        if ($identifierHashes === []) {
            return;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare('DELETE FROM `auth_rate_limits` WHERE `action` = :action AND `identifier_hash` = :identifier_hash');
        foreach (array_unique($identifierHashes) as $identifierHash) {
            $stmt->execute([':action' => $action, ':identifier_hash' => $identifierHash]);
        }
    }

    public static function fingerprint(string $kind, string $identifier): string
    {
        return hash('sha256', $kind . ':' . $identifier);
    }

    private static function pdo(): PDO
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Authentication rate limiting requires a database connection.');
        }
        return $pdo;
    }
}
