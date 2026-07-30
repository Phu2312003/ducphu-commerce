<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\ProductRepository;

$databaseName = (string) getenv('DB_DATABASE');

if ((string) getenv('APP_ENV') !== 'testing' || !str_starts_with($databaseName, 'codex_media_test_')) {
    fwrite(STDERR, "Refusing to run outside an isolated codex_media_test database.\n");
    exit(1);
}

require dirname(__DIR__) . '/bootstrap/app.php';

function gallery_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::connection();
$timestamp = now();
$db->prepare(
    'INSERT INTO categories
        (parent_id, name, slug, description, image_url, is_active, display_order, created_at, updated_at)
     VALUES
        (NULL, :name, :slug, NULL, NULL, 1, 1, :created_at, :updated_at)'
)->execute([
    ':name' => 'Gallery test category',
    ':slug' => 'gallery-test-category',
    ':created_at' => $timestamp,
    ':updated_at' => $timestamp,
]);

$categoryId = (int) $db->lastInsertId();
$images = [
    'https://example.test/uploads/product-primary.webp',
    'https://example.test/uploads/product-side.webp',
    'https://example.test/uploads/product-detail.webp',
];

$repository = new ProductRepository();
$created = $repository->save([
    'category_id' => $categoryId,
    'name' => 'Gallery test product',
    'sku' => 'GALLERY-TEST',
    'price' => 150000,
    'sale_price' => 125000,
    'stock' => 7,
    'status' => 'published',
    'is_featured' => true,
    'images' => $images,
]);

$productId = (int) ($created['id'] ?? 0);
gallery_test_assert($productId > 0, 'Product fixture was not created.');

$detail = $repository->findById($productId);
gallery_test_assert(is_array($detail), 'Product detail endpoint source returned no product.');
gallery_test_assert(($detail['images'] ?? []) === $images, 'Product detail did not return the complete ordered gallery.');
gallery_test_assert(count($detail['gallery'] ?? []) === 3, 'Product detail gallery metadata is incomplete.');
gallery_test_assert(($detail['gallery'][0]['is_primary'] ?? false) === true, 'First gallery image is not primary.');

$repository->save([
    'category_id' => $categoryId,
    'name' => 'Gallery test product updated',
    'sku' => 'GALLERY-TEST',
    'price' => 175000,
    'sale_price' => 140000,
    'stock' => 9,
    'status' => 'published',
    'is_featured' => false,
    'images' => array_map(
        static fn (string $url, int $index): array => [
            'image_url' => $url,
            'is_primary' => $index === 0,
            'display_order' => $index + 1,
        ],
        $images,
        array_keys($images)
    ),
], $productId);

$updated = $repository->findById($productId);
gallery_test_assert(is_array($updated), 'Updated product could not be loaded.');
gallery_test_assert(($updated['name'] ?? '') === 'Gallery test product updated', 'Product fields were not updated.');
gallery_test_assert(($updated['images'] ?? []) === $images, 'Editing the product lost or reordered gallery images.');

$countStatement = $db->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
$countStatement->execute([':product_id' => $productId]);
gallery_test_assert((int) $countStatement->fetchColumn() === 3, 'Database gallery row count changed after edit.');

fwrite(STDOUT, "Product gallery integration fixtures passed.\n");
