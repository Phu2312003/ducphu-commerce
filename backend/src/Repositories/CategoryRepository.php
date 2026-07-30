<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\ImageReference;

final class CategoryRepository extends BaseRepository
{
    public function list(bool $publicOnly = false): array
    {
        $sql = 'SELECT c.*, parent.name AS parent_name,
                       (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
                FROM categories c
                LEFT JOIN categories parent ON parent.id = c.parent_id';

        if ($publicOnly) {
            $sql .= ' WHERE c.is_active = 1';
        }

        $sql .= ' ORDER BY c.display_order ASC, c.name ASC';

        return array_map(fn (array $row) => $this->mapCategory($row), $this->fetchAll($sql));
    }

    public function findById(int $id): ?array
    {
        $row = $this->fetchOne('SELECT * FROM categories WHERE id = :id LIMIT 1', [':id' => $id]);
        return $row ? $this->mapCategory($row) : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $row = $this->fetchOne('SELECT * FROM categories WHERE slug = :slug LIMIT 1', [':slug' => $slug]);
        return $row ? $this->mapCategory($row) : null;
    }

    public function save(array $payload, ?int $id = null): array
    {
        $data = [
            ':parent_id' => $payload['parent_id'] !== '' ? (int) $payload['parent_id'] : null,
            ':name' => $payload['name'],
            ':slug' => $payload['slug'] ?? slugify((string) $payload['name']),
            ':description' => $payload['description'] ?? null,
            ':image_url' => ImageReference::normalizeNullable($payload['image_url'] ?? null),
            ':is_active' => (int) ((bool) ($payload['is_active'] ?? true)),
            ':display_order' => (int) ($payload['display_order'] ?? 0),
            ':updated_at' => now(),
        ];

        if ($id) {
            $data[':id'] = $id;
            $this->statement(
                'UPDATE categories
                 SET parent_id = :parent_id,
                     name = :name,
                     slug = :slug,
                     description = :description,
                     image_url = :image_url,
                     is_active = :is_active,
                     display_order = :display_order,
                     updated_at = :updated_at
                 WHERE id = :id',
                $data
            );
        } else {
            $data[':created_at'] = now();
            $this->statement(
                'INSERT INTO categories (parent_id, name, slug, description, image_url, is_active, display_order, created_at, updated_at)
                 VALUES (:parent_id, :name, :slug, :description, :image_url, :is_active, :display_order, :created_at, :updated_at)',
                $data
            );
            $id = $this->lastInsertId();
        }

        return $this->findById($id) ?? [];
    }

    public function delete(int $id): void
    {
        $this->statement('DELETE FROM categories WHERE id = :id', [':id' => $id]);
    }

    public function hasProducts(int $id): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS aggregate FROM products WHERE category_id = :id', [':id' => $id]);
        return (int) ($row['aggregate'] ?? 0) > 0;
    }

    public function hasChildren(int $id): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS aggregate FROM categories WHERE parent_id = :id', [':id' => $id]);
        return (int) ($row['aggregate'] ?? 0) > 0;
    }

    private function mapCategory(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'parent_id' => isset($row['parent_id']) && $row['parent_id'] !== null ? (string) $row['parent_id'] : null,
            'name' => $row['name'],
            'slug' => $row['slug'],
            'description' => $row['description'] ?? null,
            'image_url' => $row['image_url'] ?? null,
            'is_active' => (bool) ($row['is_active'] ?? true),
            'display_order' => (int) ($row['display_order'] ?? 0),
            'product_count' => isset($row['product_count']) ? (int) $row['product_count'] : 0,
            'parent_name' => $row['parent_name'] ?? null,
        ];
    }
}
