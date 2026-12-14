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
            "SELECT `id`, `name`, `mobile`, `password_hash`, `recovery_pin_hash`, `role`, `is_active`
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
            "SELECT `id`, `name`, `mobile`, `role`, `is_active`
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

    public static function updatePassword(int $userId, string $passwordHash): void
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            "UPDATE `users` SET `password_hash` = :password_hash
             WHERE `id` = :id AND `role` = 'customer' AND `is_active` = 1"
        );
        $stmt->execute([':password_hash' => $passwordHash, ':id' => $userId]);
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
