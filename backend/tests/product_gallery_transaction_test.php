<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Core\Database;
use App\Repositories\ProductRepository;

function gallery_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE categories (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1
)');
$db->exec('CREATE TABLE products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NULL,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    sku TEXT NULL,
    short_description TEXT NULL,
    long_description TEXT NULL,
    price INTEGER NOT NULL,
    sale_price INTEGER NULL,
    stock INTEGER NOT NULL,
    status TEXT NOT NULL,
    is_featured INTEGER NOT NULL,
    meta_title TEXT NULL,
    meta_description TEXT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    FOREIGN KEY (category_id) REFERENCES categories(id)
)');
$db->exec("CREATE TABLE product_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    image_url TEXT NOT NULL CHECK (length(image_url) <= 255 AND image_url != '/uploads/fail.jpg'),
    alt_text TEXT NULL,
    is_primary INTEGER NOT NULL,
    display_order INTEGER NOT NULL,
    created_at TEXT NOT NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
)");
$db->exec("INSERT INTO categories (id, name, slug, is_active) VALUES (1, 'Category', 'category', 1)");
$db->exec("INSERT INTO products
    (id, category_id, name, slug, sku, price, sale_price, stock, status, is_featured, created_at, updated_at)
    VALUES (1, 1, 'Old product', 'product', 'SKU-1', 10000, NULL, 5, 'published', 0, '2026-07-27 00:00:00', '2026-07-27 00:00:00')");
$db->exec("INSERT INTO product_images
    (product_id, image_url, alt_text, is_primary, display_order, created_at)
    VALUES (1, '/uploads/old.jpg', 'Old image', 1, 1, '2026-07-27 00:00:00')");

$connectionProperty = new ReflectionProperty(Database::class, 'connection');
$connectionProperty->setAccessible(true);
$connectionProperty->setValue(null, $db);

$repository = new ProductRepository();
$basePayload = [
    'category_id' => 1,
    'name' => 'Updated product',
    'slug' => 'product',
    'sku' => 'SKU-1',
    'short_description' => null,
    'long_description' => null,
    'price' => 12000,
    'sale_price' => null,
    'stock' => 7,
    'status' => 'published',
    'is_featured' => false,
    'meta_title' => null,
    'meta_description' => null,
];

$databaseFailure = false;

try {
    $repository->save($basePayload + [
        'images' => ['/uploads/good.jpg', '/uploads/fail.jpg'],
    ], 1);
} catch (PDOException) {
    $databaseFailure = true;
}

gallery_test_assert($databaseFailure, 'Gallery database failure fixture did not fail.');
$productAfterFailure = $db->query('SELECT name, price, stock FROM products WHERE id = 1')->fetch();
$imagesAfterFailure = $db->query('SELECT image_url FROM product_images WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
gallery_test_assert($productAfterFailure['name'] === 'Old product', 'Product update was not rolled back with gallery failure.');
gallery_test_assert((int) $productAfterFailure['price'] === 10000 && (int) $productAfterFailure['stock'] === 5, 'Product numeric fields were not rolled back.');
gallery_test_assert($imagesAfterFailure === ['/uploads/old.jpg'], 'Old gallery was not preserved after insert failure.');

$saved = $repository->save($basePayload + [
    'images' => [
        '/uploads/new.jpg',
        ['image_url' => '/uploads/new.jpg', 'is_primary' => false],
        ['image_url' => 'https://images.example.test/second.jpg', 'is_primary' => true],
    ],
], 1);

gallery_test_assert(count($saved['gallery']) === 2, 'Successful gallery was not deduplicated.');
gallery_test_assert($saved['gallery'][0]['is_primary'] === true && $saved['gallery'][1]['is_primary'] === false, 'Successful gallery primary image is incorrect.');

$invalidRejected = false;

try {
    $repository->save(array_merge($basePayload, [
        'name' => 'Unsafe attempt',
        'images' => ['http://images.example.test/insecure.jpg'],
    ]), 1);
} catch (InvalidArgumentException) {
    $invalidRejected = true;
}

gallery_test_assert($invalidRejected, 'Repository defense accepted an unsafe image URL.');
$nameAfterInvalid = $db->query('SELECT name FROM products WHERE id = 1')->fetchColumn();
gallery_test_assert($nameAfterInvalid === 'Updated product', 'Invalid gallery changed the product before validation.');

fwrite(STDOUT, "Product gallery transaction fixtures passed.\n");
