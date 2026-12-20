<?php

declare(strict_types=1);

namespace GisooRelease;

/** Copy verified legacy catalog assets before retiring a web root. */
final class CatalogImageMigration
{
    public static function hasSources(string $assets): bool
    {
        foreach (['ormus', 'cyspersa', 'revival'] as $group) {
            if (is_dir($assets . '/img/' . $group) || is_link($assets . '/img/' . $group)) return true;
        }
        return false;
    }

    public static function migrate(string $assets, string $uploads, \PDO $pdo): void
    {
        if (!self::hasSources($assets)) return;
        if (is_link($uploads) || !is_dir($uploads)) throw new \RuntimeException('Upload directory is unavailable or a symlink.');
        $uploadRoot = realpath($uploads);
        if ($uploadRoot === false) throw new \RuntimeException('Cannot resolve upload directory.');
        foreach (['ormus', 'cyspersa', 'revival'] as $group) {
            $source = $assets . '/img/' . $group;
            if (is_link($source)) throw new \RuntimeException('Catalog source must not be a symlink.');
            if (!is_dir($source)) continue;
            $target = $uploadRoot . '/catalog/' . $group;
            foreach ([$uploadRoot . '/catalog', $target] as $directory) {
                if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory))) throw new \RuntimeException('Cannot create safe catalog upload directory.');
                if (realpath($directory) !== $directory) throw new \RuntimeException('Unsafe catalog upload directory.');
            }
            $entries = scandir($source);
            if ($entries === false) throw new \RuntimeException('Cannot read catalog image directory.');
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..') continue;
                if (preg_match('/\.jpg$/iD', $name) !== 1) continue;
                if (preg_match('/^[a-z0-9.-]+\.jpg$/D', $name) !== 1 || str_contains($name, '..')) throw new \RuntimeException('Unsafe catalog image name.');
                $from = $source . '/' . $name; $to = $target . '/' . $name;
                if (is_link($from) || !is_file($from) || is_link($to)) throw new \RuntimeException('Unsafe catalog image source or target.');
                $hash = @hash_file('sha256', $from);
                if (!is_string($hash)) throw new \RuntimeException('Cannot read catalog image.');
                if (file_exists($to)) {
                    if (!is_file($to) || !hash_equals($hash, (string) @hash_file('sha256', $to))) throw new \RuntimeException('Conflicting catalog upload; refusing to overwrite.');
                    continue;
                }
                $temp = tempnam($target, '.catalog-');
                if ($temp === false) throw new \RuntimeException('Cannot create catalog copy.');
                try {
                    if (!@copy($from, $temp) || !hash_equals($hash, (string) @hash_file('sha256', $temp)) || !@rename($temp, $to)) throw new \RuntimeException('Catalog image copy or verification failed.');
                    @chmod($to, 0644);
                } finally { if (is_file($temp)) @unlink($temp); }
            }
        }

        // Only rewrite a row after confirming its exact destination file exists.
        // Unrecognized or missing legacy references fail closed before web-root removal.
        $pdo->beginTransaction();
        try {
            $select = $pdo->query("SELECT id, path FROM product_images WHERE path LIKE 'img/ormus/%' OR path LIKE 'img/cyspersa/%' OR path LIKE 'img/revival/%'");
            $update = $pdo->prepare('UPDATE product_images SET path=? WHERE id=? AND path=?');
            while ($row = $select->fetch(\PDO::FETCH_ASSOC)) {
                $old = (string) $row['path'];
                if (preg_match('#^img/(ormus|cyspersa|revival)/([a-z0-9.-]+\.jpg)$#D', $old, $parts) !== 1 || str_contains($parts[2], '..')) throw new \RuntimeException('Unsafe legacy image reference.');
                $new = 'uploads/catalog/' . $parts[1] . '/' . $parts[2];
                $destination = $uploadRoot . '/catalog/' . $parts[1] . '/' . $parts[2];
                if (is_link($destination) || !is_file($destination) || realpath(dirname($destination)) !== $uploadRoot . '/catalog/' . $parts[1]) throw new \RuntimeException('Referenced catalog image was not copied.');
                $update->execute([$new, $row['id'], $old]);
            }
            if (!$pdo->commit()) throw new \RuntimeException('Catalog reference update was not confirmed.');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
