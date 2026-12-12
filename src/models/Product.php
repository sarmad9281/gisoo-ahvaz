<?php

declare(strict_types=1);

/**
 * مدل محصول — جدول products (+ product_images)
 *
 * در حالت نمونه، تصویر محصول از آیکن ۳بعدی دسته استفاده می‌کند
 * (تا فاز ۱ که عکس واقعی محصولات اضافه می‌شود).
 */

final class Product
{
    private const COLUMNS = 'p.*, c.slug AS category_slug, c.name AS category_name';

    /** @return array<int, array<string, mixed>> محصولات ویژه (پرفروش/نمایشی) */
    public static function featured(int $limit = 8): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            $rows = array_values(array_filter(
                SampleData::products(),
                static fn (array $p): bool => (int) $p['is_active'] === 1 && (int) $p['is_featured'] === 1
            ));
            usort($rows, static fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
            return array_slice($rows, 0, $limit);
        }

        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM `products` p
             JOIN `categories` c ON c.id = p.category_id
             WHERE p.is_active = 1 AND p.is_featured = 1
             ORDER BY p.created_at DESC LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> جدیدترین محصولات */
    public static function newest(int $limit = 8): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            $rows = array_values(array_filter(
                SampleData::products(),
                static fn (array $p): bool => (int) $p['is_active'] === 1
            ));
            usort($rows, static fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
            return array_slice($rows, 0, $limit);
        }

        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM `products` p
             JOIN `categories` c ON c.id = p.category_id
             WHERE p.is_active = 1
             ORDER BY p.created_at DESC LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * محصولات یک دسته با مرتب‌سازی.
     * $sort: newest | cheapest | expensive | popular (پیش‌فرض: newest)
     *
     * @return array<int, array<string, mixed>>
     */
    public static function byCategory(int $categoryId, string $sort = 'newest'): array
    {
        $orderBy = match ($sort) {
            'cheapest'  => 'COALESCE(NULLIF(p.sale_price_toman, 0), p.price_toman) ASC',
            'expensive' => 'COALESCE(NULLIF(p.sale_price_toman, 0), p.price_toman) DESC',
            'popular'   => 'p.is_featured DESC, p.created_at DESC',
            default     => 'p.created_at DESC',
        };

        $pdo = Database::connection();
        if ($pdo === null) {
            $rows = array_values(array_filter(
                SampleData::products(),
                static fn (array $p): bool => (int) $p['is_active'] === 1 && (int) $p['category_id'] === $categoryId
            ));
            $rows = self::sortSample($rows, $sort);
            return $rows;
        }

        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM `products` p
             JOIN `categories` c ON c.id = p.category_id
             WHERE p.is_active = 1 AND p.category_id = :category_id
             ORDER BY ' . $orderBy
        );
        $stmt->execute([':category_id' => $categoryId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findBySlug(string $slug): ?array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            foreach (SampleData::products() as $product) {
                if ((string) $product['slug'] === $slug && (int) $product['is_active'] === 1) {
                    return $product;
                }
            }
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM `products` p
             JOIN `categories` c ON c.id = p.category_id
             WHERE p.slug = :slug AND p.is_active = 1 LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * محصولات مرتبط (همان دسته، به‌جز خود محصول).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function related(int $categoryId, int $excludeId, int $limit = 4): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            $rows = array_values(array_filter(
                SampleData::products(),
                static fn (array $p): bool => (int) $p['is_active'] === 1
                    && (int) $p['category_id'] === $categoryId
                    && (int) $p['id'] !== $excludeId
            ));
            return array_slice($rows, 0, $limit);
        }

        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM `products` p
             JOIN `categories` c ON c.id = p.category_id
             WHERE p.is_active = 1 AND p.category_id = :category_id AND p.id <> :exclude_id
             ORDER BY p.is_featured DESC, p.created_at DESC LIMIT :limit'
        );
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':exclude_id', $excludeId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * تصاویر محصول (از product_images) — در حالت نمونه آیکن دسته برمی‌گردد.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function images(array $product): array
    {
        $pdo = Database::connection();
        if ($pdo !== null) {
            $stmt = $pdo->prepare(
                'SELECT * FROM `product_images` WHERE `product_id` = :id ORDER BY `sort_order` ASC, `id` ASC'
            );
            $stmt->execute([':id' => (int) $product['id']]);
            $rows = $stmt->fetchAll();
            if ($rows !== []) {
                return $rows;
            }
        }

        $image = (string) ($product['image'] ?? 'icons/3d/perfume.svg');
        return [['path' => $image, 'alt' => (string) $product['name'], 'sort_order' => 1]];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private static function sortSample(array $rows, string $sort): array
    {
        usort($rows, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'cheapest'  => final_price($a) <=> final_price($b),
                'expensive' => final_price($b) <=> final_price($a),
                'popular'   => ((int) $b['is_featured'] <=> (int) $a['is_featured']) ?: strcmp((string) $b['created_at'], (string) $a['created_at']),
                default     => strcmp((string) $b['created_at'], (string) $a['created_at']),
            };
        });
        return $rows;
    }
}
