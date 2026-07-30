<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Support\Cors;
use App\Support\ProductionConfigGuard;
use App\Support\Validator;

function security_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function security_test_rejects(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (RuntimeException) {
        return;
    }

    throw new RuntimeException($message);
}

$validProduct = [
    'name' => 'Laptop portfolio',
    'category_id' => 1,
    'price' => 25000000,
    'sale_price' => 22000000,
    'stock' => 5,
    'status' => 'published',
];
$productRules = [
    'name' => ['required', 'min:2', 'max:190'],
    'category_id' => ['required', 'integer', 'min_value:1'],
    'price' => ['required', 'integer', 'min_value:1'],
    'sale_price' => ['nullable', 'integer', 'min_value:1', 'lte_field:price'],
    'stock' => ['required', 'integer', 'min_value:0'],
    'status' => ['nullable', 'in:published,draft,archived'],
];

security_test_assert(Validator::validate($validProduct, $productRules) === [], 'Valid product payload was rejected.');

$negativePrice = $validProduct;
$negativePrice['price'] = -1;
security_test_assert(
    isset(Validator::validate($negativePrice, $productRules)['price']),
    'Negative product price was accepted.'
);

$invalidSale = $validProduct;
$invalidSale['sale_price'] = 26000000;
security_test_assert(
    isset(Validator::validate($invalidSale, $productRules)['sale_price']),
    'Sale price above the regular price was accepted.'
);

security_test_assert(
    isset(Validator::validate(['role' => 'owner'], ['role' => ['required', 'in:admin,user']])['role']),
    'Unknown admin role was accepted.'
);
security_test_assert(
    isset(Validator::validate(['password' => 'short'], ['password' => ['required', 'min:8', 'max_bytes:72']])['password']),
    'Short password was accepted.'
);
security_test_assert(
    isset(Validator::validate(['password' => str_repeat('a', 73)], ['password' => ['required', 'min:8', 'max_bytes:72']])['password']),
    'Password beyond the bcrypt byte limit was accepted.'
);

security_test_assert(
    Cors::allowedOrigin('https://store.acme.vn', 'https://store.acme.vn') === 'https://store.acme.vn',
    'Trusted CORS origin was rejected.'
);
security_test_assert(
    Cors::allowedOrigin('https://store.acme.vn, https://admin.acme.vn', 'https://admin.acme.vn') === 'https://admin.acme.vn',
    'Second trusted CORS origin was rejected.'
);
security_test_assert(
    Cors::allowedOrigin('https://store.acme.vn', 'https://evil.acme.vn') === null,
    'Untrusted CORS origin was accepted.'
);

$validProduction = [
    'env' => 'production',
    'debug' => false,
    'url' => 'https://api.acme.vn',
    'frontend_url' => 'https://store.acme.vn',
    'cors_origin' => 'https://store.acme.vn',
    'jwt_secret' => str_repeat('s', 64),
    'jwt_ttl' => 3600,
];
ProductionConfigGuard::assertSafe($validProduction);

security_test_rejects(
    static fn () => ProductionConfigGuard::assertSafe(array_merge($validProduction, ['debug' => true])),
    'Production config accepted debug mode.'
);
security_test_rejects(
    static fn () => ProductionConfigGuard::assertSafe(array_merge($validProduction, ['jwt_secret' => 'too-short'])),
    'Production config accepted a short JWT secret.'
);
security_test_rejects(
    static fn () => ProductionConfigGuard::assertSafe(array_merge(
        $validProduction,
        ['jwt_secret' => 'CHANGE_ME_GENERATE_A_64_PLUS_CHARACTER_RANDOM_SECRET']
    )),
    'Production config accepted a placeholder JWT secret.'
);
security_test_rejects(
    static fn () => ProductionConfigGuard::assertSafe(array_merge(
        $validProduction,
        ['jwt_secret' => 'local-development-only-secret-change-before-production']
    )),
    'Production config accepted the local development JWT secret.'
);
security_test_rejects(
    static fn () => ProductionConfigGuard::assertSafe(array_merge($validProduction, ['cors_origin' => '*'])),
    'Production config accepted wildcard CORS.'
);

ProductionConfigGuard::assertSafe([
    'env' => 'testing',
    'debug' => true,
    'jwt_secret' => '',
]);

fwrite(STDOUT, "Security configuration and validation fixtures passed.\n");
