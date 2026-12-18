<?php

declare(strict_types=1);

/**
 * مدل بنر — جدول banners (position: hero / promo / ...)
 */

final class Banner
{
    /** Active, currently scheduled banners from both placements, in display order. */
    public static function activeAll(): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            $now = date('Y-m-d H:i:s');
            $rows = array_values(array_filter(SampleData::banners(), static function (array $banner) use ($now): bool {
                $start = $banner['starts_at'] ?? null; $end = $banner['ends_at'] ?? null;
                return (int)($banner['is_active'] ?? 0) === 1
                    && (!$start || (string)$start <= $now) && (!$end || (string)$end >= $now);
            }));
            usort($rows, static fn(array $a, array $b): int => ((int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0)) ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0)));
            return array_slice($rows, 0, 12);
        }
        try {
            return $pdo->query('SELECT * FROM `banners` WHERE `is_active` = 1
                AND (`starts_at` IS NULL OR `starts_at` <= NOW()) AND (`ends_at` IS NULL OR `ends_at` >= NOW())
                ORDER BY `sort_order` ASC, `id` ASC LIMIT 12')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Homepage banners unavailable: ' . get_class($e));
            return [];
        }
    }

    /** @return array<string, mixed>|null اولین بنر فعال یک جایگاه */
    public static function byPosition(string $position): ?array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            foreach (SampleData::banners() as $banner) {
                if ((string) $banner['position'] === $position && (int) $banner['is_active'] === 1) {
                    return $banner;
                }
            }
            return null;
        }

        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM `banners` WHERE `position` = :position AND `is_active` = 1
                 AND (`starts_at` IS NULL OR `starts_at` <= NOW()) AND (`ends_at` IS NULL OR `ends_at` >= NOW())
                 ORDER BY `sort_order` ASC, `id` ASC LIMIT 1'
            );
            $stmt->execute([':position' => $position]);
            $row = $stmt->fetch();
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            error_log('Homepage banner unavailable: ' . get_class($e));
            return null;
        }
    }
}
