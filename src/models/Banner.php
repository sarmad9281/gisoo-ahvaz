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
                return (string)($banner['position'] ?? '') !== 'brands' && (int)($banner['is_active'] ?? 0) === 1
                    && (!$start || (string)$start <= $now) && (!$end || (string)$end >= $now);
            }));
            usort($rows, static fn(array $a, array $b): int => ((int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0)) ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0)));
            return array_slice($rows, 0, 12);
        }
        try {
            return $pdo->query('SELECT * FROM `banners` WHERE `position` <> \'brands\' AND `is_active` = 1
                AND (`starts_at` IS NULL OR `starts_at` <= NOW()) AND (`ends_at` IS NULL OR `ends_at` >= NOW())
                ORDER BY `sort_order` ASC, `id` ASC LIMIT 12')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Homepage banners unavailable: ' . get_class($e));
            return [];
        }
    }

    public static function brandDefaults(): array
    {
        $logos = ['سیسپرسا'=>'cyspersa-logo.webp', 'اورموس'=>'ormus-logo.jpg', 'ریوایوال'=>'revival-logo.png', 'نو آکنه'=>'noacne-logo.jpg'];
        $brands = [];
        foreach ($logos as $name=>$file) $brands[] = ['title'=>$name, 'image'=>'assets/img/brands/'.$file, 'link'=>'/products?brand='.rawurlencode($name), 'position'=>'brands', 'is_active'=>1];
        return $brands;
    }

    public static function seedBrands(PDO $pdo): void
    {
        $needsSeed = (int)$pdo->query("SELECT COUNT(*) FROM banners WHERE position='brands'")->fetchColumn() === 0;
        $check=$pdo->prepare("SELECT 1 FROM banners WHERE position='brands' AND title=? AND (image IS NULL OR image='') LIMIT 1");
        if (!$needsSeed) foreach (self::brandDefaults() as $brand) { $check->execute([$brand['title']]); if ($check->fetchColumn()) { $needsSeed=true; break; } }
        if (!$needsSeed) return;
        $lock=$pdo->prepare('SELECT GET_LOCK(?,10)'); $lock->execute(['gisoo_brand_seed_v1']);
        if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('Brand seed lock unavailable');
        try {
            $pdo->beginTransaction();
            if ((int)$pdo->query("SELECT COUNT(*) FROM banners WHERE position='brands'")->fetchColumn()===0) {
                $insert=$pdo->prepare("INSERT INTO banners(title,image,link,position,sort_order,is_active) VALUES(?,?,?,'brands',?,1)");
                foreach (self::brandDefaults() as $index=>$brand) $insert->execute([$brand['title'],$brand['image'],$brand['link'],$index]);
            }
            // Upgrade only empty legacy images. Never replace an administrator's uploaded logo.
            $update=$pdo->prepare("UPDATE banners SET image=? WHERE position='brands' AND title=? AND (image IS NULL OR image='')");
            foreach (self::brandDefaults() as $brand) $update->execute([$brand['image'],$brand['title']]);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        finally { $release=$pdo->prepare('SELECT RELEASE_LOCK(?)'); $release->execute(['gisoo_brand_seed_v1']); }
    }

    public static function brands(): array
    {
        $pdo=Database::connection(); if (!$pdo) return self::brandDefaults();
        try {
            self::seedBrands($pdo);
            return $pdo->query("SELECT * FROM banners WHERE position='brands' AND is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW()) ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { error_log('Brand rail unavailable: '.get_class($e)); return []; }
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
