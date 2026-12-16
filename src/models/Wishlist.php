<?php

declare(strict_types=1);

/** Persistent product favorites, scoped to the authenticated customer. */
final class Wishlist
{
    /** @var array<int, array<int, int>> */
    private static array $productIdsByUser = [];

    /** @return array<int, int> */
    public static function savedProductIds(int $userId): array
    {
        if ($userId < 1) {
            return [];
        }
        if (array_key_exists($userId, self::$productIdsByUser)) {
            return self::$productIdsByUser[$userId];
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            return self::$productIdsByUser[$userId] = [];
        }

        $stmt = $pdo->prepare('SELECT `product_id` FROM `wishlists` WHERE `user_id` = :user_id');
        $stmt->execute([':user_id' => $userId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        return self::$productIdsByUser[$userId] = $ids;
    }

    public static function contains(int $userId, int $productId): bool
    {
        return in_array($productId, self::savedProductIds($userId), true);
    }

    /** @return array<int, array<string, mixed>> */
    public static function itemsForUser(int $userId): array
    {
        if ($userId < 1) {
            return [];
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT p.*, c.slug AS category_slug, c.name AS category_name,
                    (SELECT pi.path FROM `product_images` pi WHERE pi.product_id = p.id
                     ORDER BY pi.sort_order ASC, pi.id ASC LIMIT 1) AS image,
                    w.created_at AS wishlisted_at
             FROM `wishlists` w
             JOIN `products` p ON p.id = w.product_id AND p.is_active = 1
             JOIN `categories` c ON c.id = p.category_id AND c.is_active = 1
             WHERE w.user_id = :user_id
             ORDER BY w.created_at DESC, w.id DESC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** Toggle a saved product. Returns true when saved, false when removed, null if unavailable. */
    public static function toggle(int $userId, int $productId): ?bool
    {
        if ($userId < 1 || $productId < 1) {
            return null;
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('A database connection is required for wishlist changes.');
        }

        $product = $pdo->prepare('SELECT p.`id` FROM `products` p JOIN `categories` c ON c.`id`=p.`category_id` AND c.`is_active`=1 WHERE p.`id` = :product_id AND p.`is_active` = 1 LIMIT 1');
        $product->execute([':product_id' => $productId]);
        if ($product->fetchColumn() === false) {
            return null;
        }

        $exists = $pdo->prepare('SELECT 1 FROM `wishlists` WHERE `user_id` = :user_id AND `product_id` = :product_id LIMIT 1');
        $exists->execute([':user_id' => $userId, ':product_id' => $productId]);
        if ($exists->fetchColumn() !== false) {
            $stmt = $pdo->prepare('DELETE FROM `wishlists` WHERE `user_id` = :user_id AND `product_id` = :product_id');
            $stmt->execute([':user_id' => $userId, ':product_id' => $productId]);
            unset(self::$productIdsByUser[$userId]);
            return false;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO `wishlists` (`user_id`, `product_id`) VALUES (:user_id, :product_id)
             ON DUPLICATE KEY UPDATE `updated_at` = CURRENT_TIMESTAMP'
        );
        $stmt->execute([':user_id' => $userId, ':product_id' => $productId]);
        unset(self::$productIdsByUser[$userId]);
        return true;
    }
}
