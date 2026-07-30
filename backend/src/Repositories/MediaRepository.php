<?php

declare(strict_types=1);

namespace App\Repositories;

final class MediaRepository extends BaseRepository
{
    public function imageReferences(): array
    {
        $rows = $this->fetchAll(
            "SELECT pi.image_url AS url, 'product' AS resource, CAST(pi.product_id AS CHAR) AS resource_id, 'image_url' AS field_name
             FROM product_images pi
             WHERE pi.image_url IS NOT NULL AND TRIM(pi.image_url) != ''
             UNION ALL
             SELECT c.image_url AS url, 'category' AS resource, CAST(c.id AS CHAR) AS resource_id, 'image_url' AS field_name
             FROM categories c
             WHERE c.image_url IS NOT NULL AND TRIM(c.image_url) != ''
             UNION ALL
             SELECT b.image_url AS url, 'banner' AS resource, CAST(b.id AS CHAR) AS resource_id, 'image_url' AS field_name
             FROM banners b
             WHERE b.image_url IS NOT NULL AND TRIM(b.image_url) != ''
             UNION ALL
             SELECT n.thumbnail_url AS url, 'news' AS resource, CAST(n.id AS CHAR) AS resource_id, 'thumbnail_url' AS field_name
             FROM news n
             WHERE n.thumbnail_url IS NOT NULL AND TRIM(n.thumbnail_url) != ''
             UNION ALL
             SELECT p.banner_url AS url, 'page' AS resource, CAST(p.id AS CHAR) AS resource_id, 'banner_url' AS field_name
             FROM pages p
             WHERE p.banner_url IS NOT NULL AND TRIM(p.banner_url) != ''
             UNION ALL
             SELECT s.setting_value AS url, 'setting' AS resource, s.setting_key AS resource_id, 'setting_value' AS field_name
             FROM settings s
             WHERE s.setting_key = 'site_logo' AND s.setting_value IS NOT NULL AND TRIM(s.setting_value) != ''"
        );

        return array_map(static fn (array $row): array => [
            'url' => trim((string) $row['url']),
            'resource' => (string) $row['resource'],
            'resource_id' => (string) $row['resource_id'],
            'field' => (string) $row['field_name'],
        ], $rows);
    }
}
