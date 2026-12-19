<?php

declare(strict_types=1);

final class ProductVariant
{
    private static array $cardCache = [];

    private static function length(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $length = preg_match_all('/./us', $value);
        return $length === false ? 0 : $length;
    }

    public static function formatLabel(string $optionName, string $label): string
    {
        $value = trim($optionName) . ': ' . trim($label);
        if (function_exists('mb_substr')) return mb_substr($value, 0, 160, 'UTF-8');
        preg_match_all('/./us', $value, $characters);
        return implode('', array_slice($characters[0], 0, 160));
    }

    private static function finalPrice(array $variant): int
    {
        $price = (int) $variant['price_toman'];
        $sale = (int) ($variant['sale_price_toman'] ?? 0);
        return $sale > 0 && $sale < $price ? $sale : $price;
    }

    public static function activeForProduct(int $productId): array
    {
        $pdo = Database::connection();
        if ($pdo === null) return [];
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public static function allForProduct(PDO $pdo, int $productId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public static function findById(PDO $pdo, int $variantId): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE id = ?');
        $stmt->execute([$variantId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function hasAny(PDO $pdo, int $productId): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM product_variants WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);
        return (bool) $stmt->fetchColumn();
    }

    public static function resetCache(): void { self::$cardCache = []; }

    private static function emptySummary(): array
    {
        return ['count' => 0, 'has_variants' => false, 'min_price' => 0, 'max_price' => 0, 'swatch_total' => 0, 'swatches' => [], 'default_variant_id' => 0, 'default_stock' => 0];
    }

    public static function primeCardSummaries(array $productIds): void
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $productIds)), static fn ($id) => $id > 0 && !isset(self::$cardCache[$id])));
        if (!$ids) return;
        foreach ($ids as $id) self::$cardCache[$id] = self::emptySummary();
        $pdo = Database::connection();
        if ($pdo === null) return;
        $stmt = $pdo->prepare('SELECT id, product_id, label, color_hex, price_toman, sale_price_toman, stock, is_default FROM product_variants WHERE is_active = 1 AND product_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY sort_order ASC, id ASC');
        $stmt->execute($ids);
        $seenSwatches = [];
        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['product_id'];
            $summary =& self::$cardCache[$id];
            $price = self::finalPrice($row);
            if ($summary['count'] === 0) $summary['min_price'] = $summary['max_price'] = $price;
            else {
                $summary['min_price'] = min($summary['min_price'], $price);
                $summary['max_price'] = max($summary['max_price'], $price);
            }
            $summary['count']++;
            $summary['has_variants'] = true;
            if ((int) ($row['is_default'] ?? 0) === 1 && (int) $row['stock'] > 0 && (int) $summary['default_variant_id'] === 0) {
                $summary['default_variant_id'] = (int) $row['id'];
                $summary['default_stock'] = (int) $row['stock'];
            }
            $hex = $row['color_hex'] === null ? null : strtoupper((string) $row['color_hex']);
            if ($hex !== null && preg_match('/^#[0-9A-F]{6}$/D', $hex) && !isset($seenSwatches[$id][$hex])) {
                $seenSwatches[$id][$hex] = true;
                $summary['swatch_total']++;
                if (count($summary['swatches']) < 4) $summary['swatches'][] = ['hex' => $hex, 'label' => $row['label']];
            }
            unset($summary);
        }
    }

    public static function cardSummary(int $productId): array
    {
        self::primeCardSummaries([$productId]);
        return self::$cardCache[$productId] ?? self::emptySummary();
    }

    /** Caller must hold the product row lock and run this in its transaction. */
    public static function syncProductSummary(PDO $pdo, int $productId): void
    {
        $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order ASC, id ASC FOR UPDATE');
        $stmt->execute([$productId]);
        $variants = $stmt->fetchAll();
        if (!$variants) return;
        $active = array_values(array_filter($variants, static fn ($v) => (int) $v['is_active'] === 1));
        $stock = array_sum(array_map(static fn ($v) => (int) $v['stock'], $active));
        $available = array_values(array_filter($active, static fn ($v) => (int) $v['stock'] > 0));
        $candidates = $available ?: $active;
        if ($candidates) {
            usort($candidates, static fn ($a, $b) => self::finalPrice($a) <=> self::finalPrice($b));
            $representative = $candidates[0];
            $stmt = $pdo->prepare('UPDATE products SET stock = ?, price_toman = ?, sale_price_toman = ?, inventory_version = inventory_version + 1 WHERE id = ?');
            $stmt->execute([$stock, $representative['price_toman'], $representative['sale_price_toman'], $productId]);
        } else {
            $stmt = $pdo->prepare('UPDATE products SET stock = 0, inventory_version = inventory_version + 1 WHERE id = ?');
            $stmt->execute([$productId]);
        }
        self::resetCache();
    }

    private static function validText(string $value, int $min, int $max): bool
    {
        if (preg_match('//u', $value) !== 1) return false;
        $length = self::length($value);
        return $length >= $min && $length <= $max;
    }

    private static function integer($value, int $min, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) return null;
        $number = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $number === false ? null : (int) $number;
    }

    /** @return array{ok:bool,message?:string} */
    public static function save(PDO $pdo, int $productId, array $input): array
    {
        foreach (['option_name', 'label', 'color_hex', 'sku'] as $field) {
            if (isset($input[$field]) && !is_string($input[$field])) return ['ok' => false, 'message' => 'اطلاعات تنوع معتبر نیست.'];
        }
        $id = self::integer($input['id'] ?? $input['variant_id'] ?? 0, 0, PHP_INT_MAX);
        $name = trim((string) ($input['option_name'] ?? ''));
        $label = trim((string) ($input['label'] ?? ''));
        $color = trim((string) ($input['color_hex'] ?? ''));
        $sku = trim((string) ($input['sku'] ?? ''));
        $price = self::integer($input['price_toman'] ?? null, 0, PHP_INT_MAX);
        $saleRaw = $input['sale_price_toman'] ?? '';
        $sale = $saleRaw === '' || $saleRaw === null ? null : self::integer($saleRaw, 0, PHP_INT_MAX);
        $stock = self::integer($input['stock'] ?? null, 0, 4294967295);
        $sort = self::integer($input['sort_order'] ?? 0, -2147483648, 2147483647);
        $active = self::integer($input['is_active'] ?? 1, 0, 1);
        $isDefault = self::integer($input['is_default'] ?? 0, 0, 1);
        if ($id === null || !self::validText($name, 1, 80) || !self::validText($label, 1, 120) || !self::validText($sku, 0, 80)
            || ($color !== '' && !preg_match('/^#[0-9A-Fa-f]{6}$/D', $color)) || $price === null || $stock === null || $sort === null || $active === null || $isDefault === null
            || (($saleRaw !== '' && $saleRaw !== null) && ($sale === null || $sale >= $price))) {
            return ['ok' => false, 'message' => 'اطلاعات تنوع معتبر نیست.'];
        }
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
            $lock->execute([$productId]);
            if (!$lock->fetchColumn()) { $pdo->rollBack(); return ['ok' => false, 'message' => 'محصول یافت نشد.']; }
            $values = [$name, $label, $color === '' ? null : strtoupper($color), $sku === '' ? null : $sku, $price, $sale, $stock, $active, $isDefault, $sort];
            if ($id > 0) {
                $exists = $pdo->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ? FOR UPDATE');
                $exists->execute([$id, $productId]);
                if (!$exists->fetchColumn()) { $pdo->rollBack(); return ['ok' => false, 'message' => 'تنوع یافت نشد.']; }
                $stmt = $pdo->prepare('UPDATE product_variants SET option_name=?, label=?, color_hex=?, sku=?, price_toman=?, sale_price_toman=?, stock=?, is_active=?, is_default=?, sort_order=? WHERE id=? AND product_id=?');
                $stmt->execute(array_merge($values, [$id, $productId]));
            } else {
                $stmt = $pdo->prepare('INSERT INTO product_variants (option_name, label, color_hex, sku, price_toman, sale_price_toman, stock, is_active, is_default, sort_order, product_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute(array_merge($values, [$productId]));
                $id = (int) $pdo->lastInsertId();
            }
            if ($isDefault === 1 && $id > 0) {
                $clear = $pdo->prepare('UPDATE product_variants SET is_default = 0 WHERE product_id = ? AND id <> ?');
                $clear->execute([$productId, $id]);
            }
            self::syncProductSummary($pdo, $productId);
            $pdo->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && (string) $e->getCode() === '23000') return ['ok' => false, 'message' => 'عنوان تنوع یا کد SKU تکراری است.'];
            throw $e;
        }
    }

    public static function toggleActive(PDO $pdo, int $productId, int $variantId): ?bool
    {
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE'); $lock->execute([$productId]);
            $stmt = $pdo->prepare('SELECT is_active FROM product_variants WHERE id = ? AND product_id = ? FOR UPDATE'); $stmt->execute([$variantId, $productId]);
            $active = $stmt->fetchColumn();
            if ($active === false) { $pdo->rollBack(); return null; }
            $next = (int) $active !== 1;
            $stmt = $pdo->prepare('UPDATE product_variants SET is_active = ? WHERE id = ? AND product_id = ?'); $stmt->execute([(int) $next, $variantId, $productId]);
            self::syncProductSummary($pdo, $productId); $pdo->commit(); return $next;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function delete(PDO $pdo, int $productId, int $variantId): bool
    {
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE'); $lock->execute([$productId]);
            $stmt = $pdo->prepare('DELETE FROM product_variants WHERE id = ? AND product_id = ?'); $stmt->execute([$variantId, $productId]);
            if (!$stmt->rowCount()) { $pdo->rollBack(); return false; }
            if (self::hasAny($pdo, $productId)) self::syncProductSummary($pdo, $productId);
            else { $stmt = $pdo->prepare('UPDATE products SET inventory_version = inventory_version + 1 WHERE id = ?'); $stmt->execute([$productId]); self::resetCache(); }
            $pdo->commit(); return true;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
