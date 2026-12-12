<?php

declare(strict_types=1);

/**
 * مدل دسته‌بندی — جدول categories
 */

final class Category
{
    /** @return array<int, array<string, mixed>> دسته‌های فعال به ترتیب sort_order */
    public static function allActive(): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            $rows = array_values(array_filter(
                SampleData::categories(),
                static fn (array $c): bool => (int) $c['is_active'] === 1
            ));
            usort($rows, static fn (array $a, array $b): int => (int) $a['sort_order'] <=> (int) $b['sort_order']);
            return $rows;
        }

        $stmt = $pdo->query(
            'SELECT * FROM `categories` WHERE `is_active` = 1 ORDER BY `sort_order` ASC, `id` ASC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findBySlug(string $slug): ?array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            foreach (SampleData::categories() as $category) {
                if ((string) $category['slug'] === $slug && (int) $category['is_active'] === 1) {
                    return $category;
                }
            }
            return null;
        }

        $stmt = $pdo->prepare('SELECT * FROM `categories` WHERE `slug` = :slug AND `is_active` = 1 LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
