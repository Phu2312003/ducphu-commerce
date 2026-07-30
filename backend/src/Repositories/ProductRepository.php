<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\ImageReference;
use InvalidArgumentException;

final class ProductRepository extends BaseRepository
{
    public function list(array $filters = [], bool $publicOnly = true): array
    {
        $conditions = [];
        $bindings = [];
        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                       (
                           SELECT pi.image_url
                           FROM product_images pi
                           WHERE pi.product_id = p.id
                           ORDER BY pi.is_primary DESC, pi.display_order ASC, pi.id ASC
                           LIMIT 1
                       ) AS primary_image
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id';

        if ($publicOnly) {
            $conditions[] = 'p.status = :status';
            $conditions[] = 'c.is_active = 1';
            $bindings[':status'] = 'published';
        } elseif (empty($filters['include_archived'])) {
            $conditions[] = 'p.status != :archived_status';
            $bindings[':archived_status'] = 'archived';
        }

        if (!empty($filters['featured'])) {
            $conditions[] = 'p.is_featured = 1';
        }

        if (!empty($filters['category_slug'])) {
            $conditions[] = 'c.slug = :category_slug';
            $bindings[':category_slug'] = $filters['category_slug'];
        }

        if (!empty($filters['search'])) {
            $searchTerm = '%' . $filters['search'] . '%';
            $conditions[] = '(p.name LIKE :search_name OR p.short_description LIKE :search_short_description OR p.long_description LIKE :search_long_description)';
            $bindings[':search_name'] = $searchTerm;
            $bindings[':search_short_description'] = $searchTerm;
            $bindings[':search_long_description'] = $searchTerm;
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== '') {
            $conditions[] = 'COALESCE(p.sale_price, p.price) >= :min_price';
            $bindings[':min_price'] = (int) $filters['min_price'];
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== '') {
            $conditions[] = 'COALESCE(p.sale_price, p.price) <= :max_price';
            $bindings[':max_price'] = (int) $filters['max_price'];
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sortBy = $filters['sort'] ?? 'latest';
        $sql .= match ($sortBy) {
            'price_asc' => ' ORDER BY COALESCE(p.sale_price, p.price) ASC, p.created_at DESC',
            'price_desc' => ' ORDER BY COALESCE(p.sale_price, p.price) DESC, p.created_at DESC',
            'name_asc' => ' ORDER BY p.name ASC',
            default => ' ORDER BY p.created_at DESC',
        };

        return array_map(fn (array $row) => $this->mapProductSummary($row), $this->fetchAll($sql, $bindings));
    }

    public function findBySlug(string $slug, bool $publicOnly = true): ?array
    {
        $sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.slug = :slug';

        if ($publicOnly) {
            $sql .= ' AND p.status = :status AND c.is_active = 1';
        }

        $sql .= ' LIMIT 1';

        $bindings = [':slug' => $slug];

        if ($publicOnly) {
            $bindings[':status'] = 'published';
        }

        $row = $this->fetchOne($sql, $bindings);

        if (!$row) {
            return null;
        }

        $images = $this->fetchAll(
            'SELECT id, image_url, alt_text, is_primary, display_order
             FROM product_images
             WHERE product_id = :product_id
             ORDER BY is_primary DESC, display_order ASC, id ASC',
            [':product_id' => $row['id']]
        );

        return $this->mapProductDetail($row, $images);
    }

    public function findRawById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   (
                       SELECT pi.image_url
                       FROM product_images pi
                       WHERE pi.product_id = p.id
                       ORDER BY pi.is_primary DESC, pi.display_order ASC, pi.id ASC
                       LIMIT 1
                   ) AS primary_image
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id
             LIMIT 1',
            [':id' => $id]
        );
    }

    public function findPurchasableRawById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    (
                        SELECT pi.image_url
                        FROM product_images pi
                        WHERE pi.product_id = p.id
                        ORDER BY pi.is_primary DESC, pi.display_order ASC, pi.id ASC
                        LIMIT 1
                    ) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
             WHERE p.id = :id AND p.status = :status
             LIMIT 1',
            [
                ':id' => $id,
                ':status' => 'published',
            ]
        );
    }

    public function findById(int $id): ?array
    {
        $row = $this->findRawById($id);

        if (!$row) {
            return null;
        }

        $images = $this->fetchAll(
            'SELECT id, image_url, alt_text, is_primary, display_order
             FROM product_images
             WHERE product_id = :product_id
             ORDER BY is_primary DESC, display_order ASC, id ASC',
            [':product_id' => $id]
        );

        return $this->mapProductDetail($row, $images);
    }

    public function save(array $payload, ?int $id = null): array
    {
        $this->assertValidProductPayload($payload);
        $hasImages = array_key_exists('images', $payload);
        $normalizedImages = $hasImages ? ImageReference::normalizeGallery($payload['images']) : null;
        $hasSalePrice = array_key_exists('sale_price', $payload)
            && $payload['sale_price'] !== null
            && $payload['sale_price'] !== '';
        $data = [
            ':category_id' => (int) $payload['category_id'],
            ':name' => $payload['name'],
            ':slug' => $payload['slug'] ?? slugify((string) $payload['name']),
            ':sku' => $payload['sku'] ?? null,
            ':short_description' => $payload['short_description'] ?? null,
            ':long_description' => $payload['long_description'] ?? null,
            ':price' => (int) $payload['price'],
            ':sale_price' => $hasSalePrice ? (int) $payload['sale_price'] : null,
            ':stock' => (int) ($payload['stock'] ?? 0),
            ':status' => $payload['status'] ?? 'published',
            ':is_featured' => (int) ((bool) ($payload['is_featured'] ?? false)),
            ':meta_title' => $payload['meta_title'] ?? null,
            ':meta_description' => $payload['meta_description'] ?? null,
            ':updated_at' => now(),
        ];

        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            if ($id) {
                $data[':id'] = $id;
                $this->statement(
                    'UPDATE products
                     SET category_id = :category_id,
                         name = :name,
                         slug = :slug,
                         sku = :sku,
                         short_description = :short_description,
                         long_description = :long_description,
                         price = :price,
                         sale_price = :sale_price,
                         stock = :stock,
                         status = :status,
                         is_featured = :is_featured,
                         meta_title = :meta_title,
                         meta_description = :meta_description,
                         updated_at = :updated_at
                     WHERE id = :id',
                    $data
                );
            } else {
                $data[':created_at'] = now();
                $this->statement(
                    'INSERT INTO products (category_id, name, slug, sku, short_description, long_description, price, sale_price, stock, status, is_featured, meta_title, meta_description, created_at, updated_at)
                     VALUES (:category_id, :name, :slug, :sku, :short_description, :long_description, :price, :sale_price, :stock, :status, :is_featured, :meta_title, :meta_description, :created_at, :updated_at)',
                    $data
                );
                $id = $this->lastInsertId();
            }

            if ($hasImages && is_array($normalizedImages)) {
                $this->syncNormalizedImages($id, $normalizedImages);
            }

            $product = $this->findById($id);

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return $product ?? [];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    private function assertValidProductPayload(array $payload): void
    {
        if (trim((string) ($payload['name'] ?? '')) === '') {
            throw new InvalidArgumentException('Product name is required.');
        }

        if (filter_var($payload['category_id'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $payload['category_id'] <= 0) {
            throw new InvalidArgumentException('Product category is invalid.');
        }

        if (filter_var($payload['price'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $payload['price'] <= 0) {
            throw new InvalidArgumentException('Product price must be a positive integer.');
        }

        if (filter_var($payload['stock'] ?? null, FILTER_VALIDATE_INT) === false
            || (int) $payload['stock'] < 0) {
            throw new InvalidArgumentException('Product stock must be a non-negative integer.');
        }

        $price = (int) $payload['price'];
        $salePrice = $payload['sale_price'] ?? null;

        if ($salePrice !== null && $salePrice !== '') {
            if (filter_var($salePrice, FILTER_VALIDATE_INT) === false
                || (int) $salePrice <= 0
                || (int) $salePrice > $price) {
                throw new InvalidArgumentException('Product sale price must be positive and not exceed the regular price.');
            }
        }

        if (!in_array((string) ($payload['status'] ?? 'published'), ['published', 'draft', 'archived'], true)) {
            throw new InvalidArgumentException('Product status is invalid.');
        }
    }

    public function syncImages(int $productId, array $images): void
    {
        $normalizedImages = ImageReference::normalizeGallery($images);
        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $this->syncNormalizedImages($productId, $normalizedImages);

            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    private function syncNormalizedImages(int $productId, array $images): void
    {
        $this->statement('DELETE FROM product_images WHERE product_id = :product_id', [':product_id' => $productId]);

        foreach ($images as $image) {
            $this->statement(
                'INSERT INTO product_images (product_id, image_url, is_primary, display_order, alt_text, created_at)
                 VALUES (:product_id, :image_url, :is_primary, :display_order, :alt_text, :created_at)',
                [
                    ':product_id' => $productId,
                    ':image_url' => $image['image_url'],
                    ':is_primary' => (int) $image['is_primary'],
                    ':display_order' => (int) $image['display_order'],
                    ':alt_text' => $image['alt_text'] ?? null,
                    ':created_at' => now(),
                ]
            );
        }
    }

    public function delete(int $id): array
    {
        if (!$this->findRawById($id)) {
            return [
                'deleted' => false,
                'archived' => false,
                'not_found' => true,
                'message' => 'Không tìm thấy sản phẩm.',
            ];
        }

        $this->db->beginTransaction();

        try {
            $orderItemsCount = $this->countOrderItems($id);

            $this->statement('DELETE FROM cart_items WHERE product_id = :product_id', [':product_id' => $id]);

            if ($orderItemsCount > 0) {
                $this->statement(
                    "UPDATE products
                     SET status = 'archived',
                         is_featured = 0,
                         stock = 0,
                         updated_at = :updated_at
                     WHERE id = :id",
                    [
                        ':id' => $id,
                        ':updated_at' => now(),
                    ]
                );

                $this->db->commit();

                return [
                    'deleted' => false,
                    'archived' => true,
                    'message' => 'Sản phẩm đã có đơn hàng nên đã được lưu trữ và ẩn khỏi website.',
                ];
            }

            $this->statement('DELETE FROM product_images WHERE product_id = :product_id', [':product_id' => $id]);
            $this->statement('DELETE FROM products WHERE id = :id', [':id' => $id]);

            $this->db->commit();

            return [
                'deleted' => true,
                'archived' => false,
                'message' => 'Đã xóa sản phẩm.',
            ];
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function countPublished(): int
    {
        $row = $this->fetchOne("SELECT COUNT(*) AS aggregate FROM products WHERE status = 'published'");
        return (int) ($row['aggregate'] ?? 0);
    }

    public function lowStockList(int $threshold = 10): array
    {
        return array_map(
            fn (array $row) => $this->mapProductSummary($row),
            $this->fetchAll(
                'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                       (
                           SELECT pi.image_url
                           FROM product_images pi
                           WHERE pi.product_id = p.id
                           ORDER BY pi.is_primary DESC, pi.display_order ASC, pi.id ASC
                           LIMIT 1
                       ) AS primary_image
                 FROM products p
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = :status AND p.stock > 0 AND p.stock <= :threshold
                 ORDER BY p.stock ASC, p.updated_at DESC',
                [':status' => 'published', ':threshold' => $threshold]
            )
        );
    }

    public function countLowStock(int $threshold = 10): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS aggregate FROM products WHERE status = :status AND stock > 0 AND stock <= :threshold',
            [':status' => 'published', ':threshold' => $threshold]
        );
        return (int) ($row['aggregate'] ?? 0);
    }

    private function countOrderItems(int $productId): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS aggregate FROM order_items WHERE product_id = :product_id',
            [':product_id' => $productId]
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    private function mapProductSummary(array $row): array
    {
        $currentPrice = isset($row['sale_price']) && $row['sale_price'] !== null ? (int) $row['sale_price'] : (int) $row['price'];
        $comparePrice = isset($row['sale_price']) && $row['sale_price'] !== null ? (int) $row['price'] : null;
        $image = $row['primary_image'] ?? null;

        return [
            'id' => (string) $row['id'],
            'category_id' => isset($row['category_id']) ? (string) $row['category_id'] : null,
            'name' => $row['name'],
            'slug' => $row['slug'],
            'sku' => $row['sku'] ?? null,
            'short_description' => $row['short_description'] ?? null,
            'description' => $row['long_description'] ?? null,
            'price' => $currentPrice,
            'compare_at_price' => $comparePrice,
            'stock' => (int) ($row['stock'] ?? 0),
            'images' => $image ? [$image] : [],
            'primary_image' => $image,
            'is_featured' => (bool) ($row['is_featured'] ?? false),
            'is_active' => ($row['status'] ?? 'published') === 'published',
            'status' => $row['status'] ?? 'published',
            'created_at' => $row['created_at'] ?? now(),
            'category' => !empty($row['category_name']) ? [
                'id' => isset($row['category_id']) ? (string) $row['category_id'] : null,
                'name' => $row['category_name'],
                'slug' => $row['category_slug'],
            ] : null,
        ];
    }

    private function mapProductDetail(array $row, array $images): array
    {
        $product = $this->mapProductSummary($row);
        $product['images'] = array_map(fn (array $image) => $image['image_url'], $images);
        $product['gallery'] = array_map(static fn (array $image) => [
            'id' => (string) $image['id'],
            'image_url' => $image['image_url'],
            'alt_text' => $image['alt_text'],
            'is_primary' => (bool) $image['is_primary'],
            'display_order' => (int) $image['display_order'],
        ], $images);

        return $product;
    }
}
