<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Core\Database;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;

function integrity_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function integrity_test_rejects(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException|RuntimeException) {
        return;
    }

    throw new RuntimeException($message);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE roles (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE
)');
$db->exec('CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_id INTEGER NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    full_name TEXT NOT NULL,
    phone TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
)');
$db->exec('CREATE TABLE password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT NULL,
    created_at TEXT NOT NULL
)');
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
    stock INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT "published",
    is_featured INTEGER NOT NULL DEFAULT 0,
    meta_title TEXT NULL,
    meta_description TEXT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
)');
$db->exec('CREATE TABLE product_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    image_url TEXT NOT NULL,
    alt_text TEXT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    display_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
)');

$connectionProperty = new ReflectionProperty(Database::class, 'connection');
$connectionProperty->setAccessible(true);
$connectionProperty->setValue(null, $db);

$db->exec("INSERT INTO roles (id, name, slug) VALUES (1, 'Administrator', 'admin'), (2, 'Customer', 'user')");
$oldPasswordHash = password_hash('old-password', PASSWORD_BCRYPT);
$insertUser = $db->prepare(
    'INSERT INTO users (role_id, email, password_hash, full_name, is_active, created_at, updated_at)
     VALUES (2, :email, :password_hash, :full_name, 1, :created_at, :updated_at)'
);
$insertUser->execute([
    ':email' => 'customer@acme.vn',
    ':password_hash' => $oldPasswordHash,
    ':full_name' => 'Portfolio Customer',
    ':created_at' => now(),
    ':updated_at' => now(),
]);
$userId = (int) $db->lastInsertId();
$validTokenHash = hash('sha256', 'valid-reset-token');
$insertReset = $db->prepare(
    'INSERT INTO password_resets (user_id, token, expires_at, created_at)
     VALUES (:user_id, :token, :expires_at, :created_at)'
);
$insertReset->execute([
    ':user_id' => $userId,
    ':token' => $validTokenHash,
    ':expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
    ':created_at' => now(),
]);

$users = new UserRepository();
$newPasswordHash = password_hash('new-secure-password', PASSWORD_BCRYPT);
integrity_test_assert(
    $users->consumePasswordReset($validTokenHash, $newPasswordHash),
    'Valid password reset token was not consumed.'
);
$updatedUser = $db->query('SELECT password_hash FROM users WHERE id = ' . $userId)->fetch();
integrity_test_assert(
    password_verify('new-secure-password', (string) $updatedUser['password_hash']),
    'Password and reset token were not updated atomically.'
);
integrity_test_assert(
    !$users->consumePasswordReset($validTokenHash, password_hash('replayed-password', PASSWORD_BCRYPT)),
    'Consumed password reset token was accepted twice.'
);

integrity_test_rejects(
    static fn () => $users->create([
        'email' => 'invalid-role@acme.vn',
        'full_name' => 'Invalid Role',
        'password_hash' => password_hash('secure-password', PASSWORD_BCRYPT),
        'role' => 'owner',
    ]),
    'Repository silently accepted an unknown role.'
);

$db->exec("INSERT INTO categories (id, name, slug, is_active)
    VALUES (1, 'Active', 'active', 1), (2, 'Inactive', 'inactive', 0)");
$db->exec("INSERT INTO products
    (id, category_id, name, slug, price, sale_price, stock, status, is_featured, created_at, updated_at)
    VALUES
    (1, 1, 'Published', 'published', 100000, 90000, 5, 'published', 0, '2026-01-01', '2026-01-01'),
    (2, 1, 'Draft', 'draft', 100000, NULL, 5, 'draft', 0, '2026-01-01', '2026-01-01'),
    (3, 2, 'Inactive category', 'inactive-category', 100000, NULL, 5, 'published', 0, '2026-01-01', '2026-01-01')");

$products = new ProductRepository();
integrity_test_assert($products->findPurchasableRawById(1) !== null, 'Published product in an active category was rejected.');
integrity_test_assert($products->findPurchasableRawById(2) === null, 'Draft product was purchasable.');
integrity_test_assert($products->findPurchasableRawById(3) === null, 'Product in an inactive category was purchasable.');

$baseProduct = [
    'name' => 'Repository policy fixture',
    'category_id' => 1,
    'price' => 100000,
    'sale_price' => 90000,
    'stock' => 1,
    'status' => 'draft',
];
integrity_test_rejects(
    static fn () => $products->save(array_merge($baseProduct, ['stock' => -1])),
    'Repository accepted negative stock.'
);
integrity_test_rejects(
    static fn () => $products->save(array_merge($baseProduct, ['sale_price' => 110000])),
    'Repository accepted sale price above regular price.'
);

$connectionProperty->setValue(null, null);

fwrite(STDOUT, "Business integrity fixtures passed.\n");
