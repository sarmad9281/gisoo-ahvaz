<?php

declare(strict_types=1);

final class UserMobileAlreadyExistsException extends RuntimeException
{
}

/** Customer account persistence. */
final class User
{
    /** @return array<string, mixed>|null */
    public static function findActiveCustomerByMobile(string $mobile): ?array
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "SELECT `id`, `name`, `mobile`, `password_hash`, `recovery_pin_hash`, `session_version`, `role`, `is_active`
             FROM `users` WHERE `mobile` = :mobile AND `role` = 'customer' AND `is_active` = 1 LIMIT 1"
        );
        $stmt->execute([':mobile' => $mobile]);
        $user = $stmt->fetch();
        return is_array($user) ? $user : null;
    }

    /** @return array<string, mixed>|null */
    public static function findActiveCustomerById(int $userId): ?array
    {
        if ($userId < 1) {
            return null;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "SELECT `id`, `name`, `mobile`, `role`, `is_active`, `session_version`
             FROM `users` WHERE `id` = :id AND `role` = 'customer' AND `is_active` = 1 LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        return is_array($user) ? $user : null;
    }

    public static function createCustomer(string $name, string $mobile, string $passwordHash, string $recoveryPinHash): int
    {
        $pdo = self::pdo();
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO `users` (`name`, `mobile`, `password_hash`, `recovery_pin_hash`, `role`, `is_active`)
                 VALUES (:name, :mobile, :password_hash, :recovery_pin_hash, 'customer', 1)"
            );
            $stmt->execute([
                ':name' => $name !== '' ? $name : null,
                ':mobile' => $mobile,
                ':password_hash' => $passwordHash,
                ':recovery_pin_hash' => $recoveryPinHash,
            ]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new UserMobileAlreadyExistsException('A user with this mobile already exists.', 0, $exception);
            }
            throw $exception;
        }
        return (int) $pdo->lastInsertId();
    }

    public static function updateCustomerName(int $userId, string $name): bool
    {
        if ($userId < 1) {
            return false;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "UPDATE `users` SET `name` = :name
             WHERE `id` = :id AND `role` = 'customer' AND `is_active` = 1"
        );
        $stmt->execute([':name' => $name, ':id' => $userId]);
        return $stmt->rowCount() === 1 || self::findActiveCustomerById($userId) !== null;
    }

    public static function updatePassword(int $userId, string $passwordHash): void
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "UPDATE `users` SET `password_hash` = :password_hash
             WHERE `id` = :id AND `role` = 'customer' AND `is_active` = 1"
        );
        $stmt->execute([':password_hash' => $passwordHash, ':id' => $userId]);
    }

    /** Atomically change a customer's password and invalidate every prior session. */
    public static function updatePasswordAndInvalidateSessions(int $userId, string $passwordHash): void
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "UPDATE `users`
             SET `password_hash` = :password_hash, `session_version` = `session_version` + 1
             WHERE `id` = :id AND `role` = 'customer' AND `is_active` = 1"
        );
        $stmt->execute([':password_hash' => $passwordHash, ':id' => $userId]);
    }

    /** Remove a stale customer login while preserving unrelated/owner session data. */
    public static function validateCustomerSession(): void
    {
        $rawUserId = $_SESSION['user_id'] ?? null;
        if ($rawUserId === null) {
            unset($_SESSION['user_session_version']);
            return;
        }
        if (!is_scalar($rawUserId)) {
            self::clearCustomerSession();
            return;
        }
        $userId = filter_var((string) $rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            self::clearCustomerSession();
            return;
        }

        try {
            $user = self::findActiveCustomerById((int) $userId);
        } catch (Throwable $exception) {
            error_log('Customer session version check failed: ' . get_class($exception));
            return;
        }
        $sessionVersion = filter_var($_SESSION['user_session_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($user === null || $sessionVersion === false || (int) $user['session_version'] !== (int) $sessionVersion) {
            self::clearCustomerSession();
        }
    }

    private static function clearCustomerSession(): void
    {
        unset($_SESSION['user_id'], $_SESSION['user_session_version'], $_SESSION['customer_name'], $_SESSION['customer_mobile'], $_SESSION['customer_authenticated']);
    }

    private static function pdo(): PDO
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Customer authentication requires a database connection.');
        }
        return $pdo;
    }
}
