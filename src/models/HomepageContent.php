<?php

declare(strict_types=1);

/**
 * Home page content: story highlight groups and time-bound promotional deals.
 * Both data sets have seed-backed sample equivalents for local development.
 */
final class HomepageContent
{
    /** @return array<int, array<string, mixed>> */
    public static function highlights(): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            return SampleData::highlights();
        }

        try {
            $rows = $pdo->query(
                'SELECT h.id, h.title, h.cover_image, s.image_path AS story_image, s.alt_text AS story_alt
                 FROM `homepage_highlights` h
                 LEFT JOIN `homepage_stories` s ON s.highlight_id = h.id AND s.is_active = 1
                 WHERE h.is_active = 1
                 ORDER BY h.sort_order ASC, h.id ASC, s.sort_order ASC, s.id ASC'
            )->fetchAll();
        } catch (Throwable $e) {
            error_log('Gisoo homepage highlights unavailable: ' . $e->getMessage());
            return [];
        }

        $highlights = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (!isset($highlights[$id])) {
                $highlights[$id] = [
                    'id' => $id,
                    'title' => (string) $row['title'],
                    'cover_image' => (string) $row['cover_image'],
                    'stories' => [],
                ];
            }
            if (!empty($row['story_image'])) {
                $highlights[$id]['stories'][] = [
                    'image' => (string) $row['story_image'],
                    'alt' => (string) ($row['story_alt'] ?: $row['title']),
                ];
            }
        }

        foreach ($highlights as &$highlight) {
            if ($highlight['stories'] === []) {
                $highlight['stories'][] = [
                    'image' => $highlight['cover_image'],
                    'alt' => $highlight['title'],
                ];
            }
        }
        unset($highlight);

        return array_values($highlights);
    }

    /** @return array<int, array<string, mixed>> Active deals with their product data */
    public static function deals(int $limit = 8): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            return array_slice(SampleData::deals(), 0, max(1, $limit));
        }

        try {
            $stmt = $pdo->prepare(
                'SELECT d.id AS deal_id, d.discount_percent AS deal_discount_percent,
                        UNIX_TIMESTAMP(d.starts_at) AS deal_starts_at_ts,
                        UNIX_TIMESTAMP(d.ends_at) AS deal_ends_at_ts,
                        p.*, c.slug AS category_slug, c.name AS category_name,
                        (SELECT pi.path FROM `product_images` pi
                         WHERE pi.product_id = p.id ORDER BY pi.sort_order ASC, pi.id ASC LIMIT 1) AS image
                 FROM `homepage_deals` d
                 JOIN `products` p ON p.id = d.product_id
                 JOIN `categories` c ON c.id = p.category_id
                 WHERE d.is_active = 1 AND p.is_active = 1 AND c.is_active = 1 AND p.stock > 0
                   AND d.starts_at <= CURRENT_TIMESTAMP AND d.ends_at > CURRENT_TIMESTAMP
                 ORDER BY d.sort_order ASC, d.ends_at ASC, d.id ASC
                 LIMIT :limit'
            );
            $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Gisoo homepage deals unavailable: ' . $e->getMessage());
            return [];
        }
    }
}
