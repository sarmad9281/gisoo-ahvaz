<?php

declare(strict_types=1);

/**
 * مدل بنر — جدول banners (position: hero / promo / ...)
 */

final class Banner
{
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
