<?php

declare(strict_types=1);

/** Customer-owned saved addresses. Every address mutation serializes on its owner's user row. */
final class Address
{
    /** @return array<int,array<string,mixed>> */
    public static function forUser(int $userId): array
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            'SELECT `id`,`user_id`,`province`,`city`,`district`,`postal_code`,`address_line`,
                    `receiver_name`,`receiver_mobile`,`is_default`,`created_at`,`updated_at`
             FROM `addresses` WHERE `user_id` = :user_id
             ORDER BY `is_default` DESC, `id` ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function defaultForUser(int $userId): ?array
    {
        if ($userId < 1) {
            return null;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            'SELECT `id`,`user_id`,`province`,`city`,`district`,`postal_code`,`address_line`,
                    `receiver_name`,`receiver_mobile`,`is_default`
             FROM `addresses` WHERE `user_id` = :user_id AND `is_default` = 1
             ORDER BY `id` ASC LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public static function findForUser(int $addressId, int $userId): ?array
    {
        if ($addressId < 1 || $userId < 1) {
            return null;
        }
        $pdo = self::pdo();
        $stmt = $pdo->prepare(
            'SELECT `id`,`user_id`,`province`,`city`,`district`,`postal_code`,`address_line`,
                    `receiver_name`,`receiver_mobile`,`is_default`,`created_at`,`updated_at`
             FROM `addresses` WHERE `id` = :id AND `user_id` = :user_id LIMIT 1'
        );
        $stmt->execute([':id' => $addressId, ':user_id' => $userId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function countForUser(int $userId): int
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `addresses` WHERE `user_id` = :user_id');
        $stmt->execute([':user_id' => $userId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    /** @param array<string,string> $data */
    public static function createForUser(int $userId, array $data): int
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            if (!self::lockActiveCustomer($pdo, $userId)) {
                $pdo->rollBack();
                return 0;
            }
            $stmt = $pdo->prepare(
                'INSERT INTO `addresses` (`user_id`,`province`,`city`,`district`,`postal_code`,`address_line`,
                 `receiver_name`,`receiver_mobile`,`is_default`)
                 VALUES (:user_id,:province,:city,:district,:postal_code,:address_line,:receiver_name,:receiver_mobile,0)'
            );
            $stmt->execute(self::parameters($userId, $data));
            $addressId = (int) $pdo->lastInsertId();
            self::normalizeDefault($pdo, $userId);
            $pdo->commit();
            return $addressId;
        } catch (Throwable $exception) {
            self::rollback($pdo);
            throw $exception;
        }
    }

    /** @param array<string,string> $data */
    public static function updateForUser(int $addressId, int $userId, array $data): bool
    {
        if ($addressId < 1 || $userId < 1) {
            return false;
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            if (!self::lockActiveCustomer($pdo, $userId) || !self::lockOwnedAddress($pdo, $addressId, $userId)) {
                $pdo->rollBack();
                return false;
            }
            $params = self::parameters($userId, $data);
            unset($params[':user_id']);
            $params[':id'] = $addressId;
            $stmt = $pdo->prepare(
                'UPDATE `addresses` SET `province`=:province,`city`=:city,`district`=:district,
                 `postal_code`=:postal_code,`address_line`=:address_line,`receiver_name`=:receiver_name,
                 `receiver_mobile`=:receiver_mobile WHERE `id`=:id AND `user_id`=:user_id'
            );
            $params[':user_id'] = $userId;
            $stmt->execute($params);
            self::normalizeDefault($pdo, $userId);
            $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo);
            throw $exception;
        }
    }

    public static function setDefaultForUser(int $addressId, int $userId): bool
    {
        if ($addressId < 1 || $userId < 1) {
            return false;
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            if (!self::lockActiveCustomer($pdo, $userId) || !self::lockOwnedAddress($pdo, $addressId, $userId)) {
                $pdo->rollBack();
                return false;
            }
            self::normalizeDefault($pdo, $userId, $addressId);
            $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo);
            throw $exception;
        }
    }

    public static function deleteForUser(int $addressId, int $userId): bool
    {
        if ($addressId < 1 || $userId < 1) {
            return false;
        }
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            if (!self::lockActiveCustomer($pdo, $userId) || !self::lockOwnedAddress($pdo, $addressId, $userId)) {
                $pdo->rollBack();
                return false;
            }
            $delete = $pdo->prepare('DELETE FROM `addresses` WHERE `id`=:id AND `user_id`=:user_id');
            $delete->execute([':id' => $addressId, ':user_id' => $userId]);
            if ($delete->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            self::normalizeDefault($pdo, $userId);
            $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            self::rollback($pdo);
            throw $exception;
        }
    }

    /** @param array<string,string> $data @return array<string,mixed> */
    private static function parameters(int $userId, array $data): array
    {
        return [
            ':user_id' => $userId,
            ':province' => $data['province'],
            ':city' => $data['city'],
            ':district' => $data['district'] !== '' ? $data['district'] : null,
            ':postal_code' => $data['postal_code'] !== '' ? $data['postal_code'] : null,
            ':address_line' => $data['address_line'],
            ':receiver_name' => $data['receiver_name'],
            ':receiver_mobile' => $data['receiver_mobile'],
        ];
    }

    private static function lockActiveCustomer(PDO $pdo, int $userId): bool
    {
        if ($userId < 1) {
            return false;
        }
        $stmt = $pdo->prepare("SELECT `id` FROM `users` WHERE `id`=:user_id AND `role`='customer' AND `is_active`=1 LIMIT 1 FOR UPDATE");
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    private static function lockOwnedAddress(PDO $pdo, int $addressId, int $userId): bool
    {
        $stmt = $pdo->prepare('SELECT `id` FROM `addresses` WHERE `id`=:id AND `user_id`=:user_id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $addressId, ':user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** The user-row lock serializes all app address mutations for that customer. */
    private static function normalizeDefault(PDO $pdo, int $userId, ?int $preferredId = null): void
    {
        $stmt = $pdo->prepare('SELECT `id`,`is_default` FROM `addresses` WHERE `user_id`=:user_id ORDER BY `id` ASC FOR UPDATE');
        $stmt->execute([':user_id' => $userId]);
        $rows = $stmt->fetchAll();
        $chosenId = null;
        if ($preferredId !== null) {
            foreach ($rows as $row) {
                if ((int) $row['id'] === $preferredId) {
                    $chosenId = $preferredId;
                    break;
                }
            }
        }
        if ($chosenId === null) {
            foreach ($rows as $row) {
                if ((int) $row['is_default'] === 1) {
                    $chosenId = (int) $row['id'];
                    break;
                }
            }
        }
        if ($chosenId === null && $rows !== []) {
            $chosenId = (int) $rows[0]['id'];
        }
        $clear = $pdo->prepare('UPDATE `addresses` SET `is_default`=0 WHERE `user_id`=:user_id');
        $clear->execute([':user_id' => $userId]);
        if ($chosenId !== null) {
            $set = $pdo->prepare('UPDATE `addresses` SET `is_default`=1 WHERE `id`=:id AND `user_id`=:user_id');
            $set->execute([':id' => $chosenId, ':user_id' => $userId]);
        }
    }

    private static function rollback(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private static function pdo(): PDO
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Address storage is unavailable.');
        }
        return $pdo;
    }
}
