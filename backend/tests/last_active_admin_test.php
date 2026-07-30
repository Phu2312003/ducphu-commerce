<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Core\Database;
use App\Repositories\UserRepository;
use App\Support\LastActiveAdminException;

function admin_guard_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function admin_guard_rejects(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (LastActiveAdminException) {
        return;
    }

    throw new RuntimeException($message);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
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
$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INTEGER NULL)');
$db->exec('CREATE TABLE news (id INTEGER PRIMARY KEY, author_id INTEGER NULL)');
$db->exec('CREATE TABLE payments (id INTEGER PRIMARY KEY, confirmed_by INTEGER NULL)');
$db->exec('CREATE TABLE contact_replies (id INTEGER PRIMARY KEY, admin_user_id INTEGER NULL)');
$db->exec('CREATE TABLE admin_activity_logs (id INTEGER PRIMARY KEY, admin_user_id INTEGER NULL)');
$db->exec("INSERT INTO roles (id, name, slug)
    VALUES (1, 'Administrator', 'admin'), (2, 'Customer', 'user')");
$db->exec("INSERT INTO users
    (id, role_id, email, password_hash, full_name, is_active, created_at, updated_at)
    VALUES
    (1, 1, 'active-admin@acme.vn', 'hash', 'Active Admin', 1, '2026-01-01', '2026-01-01'),
    (2, 1, 'inactive-admin@acme.vn', 'hash', 'Inactive Admin', 0, '2026-01-01', '2026-01-01'),
    (3, 2, 'customer@acme.vn', 'hash', 'Customer', 1, '2026-01-01', '2026-01-01')");

$connectionProperty = new ReflectionProperty(Database::class, 'connection');
$connectionProperty->setAccessible(true);
$connectionProperty->setValue(null, $db);

$users = new UserRepository();
$unchangedAdminPayload = [
    'full_name' => 'Active Admin Updated',
    'phone' => null,
    'role' => 'admin',
    'is_active' => true,
];
$updated = $users->updateAdminUser(1, $unchangedAdminPayload);
admin_guard_assert($updated['full_name'] === 'Active Admin Updated', 'Safe update of the last Admin was rejected.');

admin_guard_rejects(
    static fn () => $users->updateAdminUser(1, array_merge($unchangedAdminPayload, ['is_active' => false])),
    'Last active Admin was deactivated.'
);
admin_guard_assert(!$db->inTransaction(), 'Rejected Admin deactivation left a transaction open.');
admin_guard_assert(
    (int) $db->query('SELECT is_active FROM users WHERE id = 1')->fetchColumn() === 1,
    'Rejected Admin deactivation changed the database.'
);

admin_guard_rejects(
    static fn () => $users->updateAdminUser(1, array_merge($unchangedAdminPayload, ['role' => 'user'])),
    'Last active Admin was demoted.'
);
admin_guard_assert(
    (int) $db->query('SELECT role_id FROM users WHERE id = 1')->fetchColumn() === 1,
    'Rejected Admin demotion changed the database.'
);

admin_guard_rejects(
    static fn () => $users->deleteIfAllowed(1, 999),
    'Last active Admin was deleted.'
);
admin_guard_assert(
    (int) $db->query('SELECT COUNT(*) FROM users WHERE id = 1')->fetchColumn() === 1,
    'Rejected Admin deletion changed the database.'
);

$deletedInactiveAdmin = $users->deleteIfAllowed(2, 1);
admin_guard_assert($deletedInactiveAdmin['id'] === '2', 'Inactive Admin could not be safely deleted.');

$db->exec("INSERT INTO users
    (id, role_id, email, password_hash, full_name, is_active, created_at, updated_at)
    VALUES (4, 1, 'second-admin@acme.vn', 'hash', 'Second Admin', 1, '2026-01-01', '2026-01-01')");

$deactivated = $users->updateAdminUser(1, array_merge($unchangedAdminPayload, ['is_active' => false]));
admin_guard_assert($deactivated['is_active'] === false, 'Admin was not deactivated when another active Admin existed.');

admin_guard_rejects(
    static fn () => $users->updateAdminUser(4, [
        'full_name' => 'Second Admin',
        'phone' => null,
        'role' => 'user',
        'is_active' => true,
    ]),
    'Only remaining active Admin was demoted.'
);

$users->updateAdminUser(1, $unchangedAdminPayload);
$deletedSecondAdmin = $users->deleteIfAllowed(4, 1);
admin_guard_assert($deletedSecondAdmin['id'] === '4', 'Active Admin could not be deleted when another active Admin existed.');
admin_guard_assert(
    (int) $db->query(
        "SELECT COUNT(*)
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE r.slug = 'admin' AND u.is_active = 1"
    )->fetchColumn() === 1,
    'Admin mutation did not preserve exactly one active Admin.'
);

$connectionProperty->setValue(null, null);

fwrite(STDOUT, "Last active Admin integrity fixtures passed.\n");
