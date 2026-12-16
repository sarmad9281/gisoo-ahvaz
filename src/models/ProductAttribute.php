<?php

declare(strict_types=1);

final class ProductAttribute
{
    private const SUGGESTIONS = ['نوع پوست', 'نوع مو', 'رایحه', 'حجم', 'جنسیت', 'مناسب برای', 'پوشش‌دهی', 'کشور سازنده'];

    private static function utf8Length(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $length = preg_match_all('/./us', $value);
        return $length === false ? 0 : $length;
    }

    public static function forProduct(int $productId): array
    {
        $pdo = Database::connection();
        if ($pdo === null) return [];
        $stmt = $pdo->prepare('SELECT id, name, value, sort_order FROM product_attributes WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public static function distinctNames(PDO $pdo): array
    {
        $names = $pdo->query('SELECT DISTINCT name FROM product_attributes ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_unique(array_merge(self::SUGGESTIONS, $names)));
    }

    public static function add(PDO $pdo, int $productId, string $name, string $value, int $sortOrder = 0): array
    {
        $name = trim($name);
        $value = trim($value);
        if (preg_match('//u', $name) !== 1 || preg_match('//u', $value) !== 1 || self::utf8Length($name) < 1 || self::utf8Length($name) > 120 || self::utf8Length($value) < 1 || self::utf8Length($value) > 255) {
            return ['ok' => false, 'message' => 'نام یا مقدار مشخصه معتبر نیست.'];
        }
        $pdo->beginTransaction();
        try {
            $product = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
            $product->execute([$productId]);
            if (!$product->fetchColumn()) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'محصول یافت نشد.'];
            }
            $count = $pdo->prepare('SELECT COUNT(*) FROM product_attributes WHERE product_id = ?');
            $count->execute([$productId]);
            if ((int) $count->fetchColumn() >= 30) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'حداکثر ۳۰ مشخصه برای هر محصول مجاز است.'];
            }
            $stmt = $pdo->prepare('INSERT INTO product_attributes (product_id, name, value, sort_order) VALUES (?, ?, ?, ?)');
            $stmt->execute([$productId, $name, $value, $sortOrder]);
            $pdo->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(PDO $pdo, int $productId, int $attributeId): bool
    {
        $stmt = $pdo->prepare('DELETE FROM product_attributes WHERE id = ? AND product_id = ?');
        $stmt->execute([$attributeId, $productId]);
        return $stmt->rowCount() > 0;
    }
}
