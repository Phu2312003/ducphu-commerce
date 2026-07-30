<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Services\PaymentService;

if ((string) getenv('APP_ENV') !== 'testing' || !str_starts_with((string) getenv('DB_DATABASE'), 'codex_payos_test_')) {
    fwrite(STDERR, "Refusing to run outside the isolated codex_payos_test database.\n");
    exit(1);
}

require dirname(__DIR__) . '/bootstrap/app.php';

function assert_test(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::connection();
$timestamp = now();
$db->prepare(
    'INSERT INTO orders
        (order_number, status, payment_status, subtotal, shipping_fee, discount_amount, total_amount,
         customer_name, customer_phone, shipping_address, created_at, updated_at)
     VALUES
        (:order_number, :status, :payment_status, :subtotal, 0, 0, :total_amount,
         :customer_name, :customer_phone, :shipping_address, :created_at, :updated_at)'
)->execute([
    ':order_number' => 'PAYOS-TEST-1',
    ':status' => 'pending',
    ':payment_status' => 'pending',
    ':subtotal' => 10000,
    ':total_amount' => 10000,
    ':customer_name' => 'Test Customer',
    ':customer_phone' => '0900000000',
    ':shipping_address' => 'Test Address',
    ':created_at' => $timestamp,
    ':updated_at' => $timestamp,
]);
$orderId = (int) $db->lastInsertId();
$token = str_repeat('a', 64);

$payments = new PaymentRepository();
$payments->upsertForOrder($orderId, [
    'provider' => 'payos',
    'provider_reference' => 'payment-link-test',
    'provider_order_code' => (string) $orderId,
    'public_token_hash' => hash('sha256', $token),
    'amount' => 10000,
    'status' => 'pending',
    'notes' => 'initial',
]);

$paid = $payments->applyPayosState($orderId, [
    'status' => 'paid',
    'paid_at' => '2026-07-27 01:02:03',
    'notes' => 'paid-evidence',
    'provider_payload' => '{"event":"paid"}',
], 'paid');

assert_test(($paid['payment']['status'] ?? null) === 'paid', 'Payment was not marked paid.');
assert_test(($paid['order']['payment_status'] ?? null) === 'paid', 'Order payment status was not marked paid.');
assert_test(($paid['order']['status'] ?? null) === 'confirmed', 'Pending order was not confirmed atomically.');

$db->prepare("UPDATE orders SET status = 'pending', payment_status = 'pending' WHERE id = :id")
    ->execute([':id' => $orderId]);
$repaired = $payments->applyPayosState($orderId, [
    'status' => 'paid',
    'paid_at' => '2026-07-27 01:02:03',
    'notes' => 'paid-evidence',
    'provider_payload' => '{"event":"paid"}',
], 'paid');

assert_test(($repaired['order']['payment_status'] ?? null) === 'paid', 'Duplicate webhook did not repair order payment status.');
assert_test(($repaired['order']['status'] ?? null) === 'confirmed', 'Duplicate webhook did not repair order status.');

$lateFailure = $payments->applyPayosState($orderId, [
    'status' => 'failed',
    'paid_at' => null,
    'notes' => 'late-failure',
    'provider_payload' => '{"event":"late-failure"}',
], 'failed');

assert_test(($lateFailure['payment']['status'] ?? null) === 'paid', 'Late failure downgraded a paid payment.');
assert_test(($lateFailure['payment']['notes'] ?? null) === 'paid-evidence', 'Late failure overwrote paid evidence.');
assert_test(($lateFailure['payment']['paid_at'] ?? null) === '2026-07-27 01:02:03', 'Late failure cleared paid_at.');

$orders = new OrderRepository();
$refunded = $orders->applyPaymentOutcome($orderId, [
    'provider' => 'payos',
    'status' => 'refunded',
    'paid_at' => null,
    'notes' => 'admin-refund',
], 'refunded');

assert_test(($refunded['payment']['status'] ?? null) === 'refunded', 'Paid payment could not transition to refunded.');
assert_test(($refunded['payment']['paid_at'] ?? null) === '2026-07-27 01:02:03', 'Refund cleared original paid_at.');
assert_test(($refunded['order']['payment_status'] ?? null) === 'refunded', 'Order was not marked refunded.');

$latePaid = $payments->applyPayosState($orderId, [
    'status' => 'paid',
    'notes' => 'late-paid',
    'provider_payload' => '{"event":"late-paid"}',
], 'paid');

assert_test(($latePaid['payment']['status'] ?? null) === 'refunded', 'Late paid webhook downgraded refunded state.');
assert_test(($latePaid['payment']['notes'] ?? null) === 'admin-refund', 'Late paid webhook overwrote refund evidence.');

$tokenLookup = $orders->findByPayosOrderCodeAndTokenHash((string) $orderId, hash('sha256', $token));
$invalidTokenLookup = $orders->findByPayosOrderCodeAndTokenHash((string) $orderId, hash('sha256', 'wrong-token'));

assert_test(($tokenLookup['id'] ?? null) === (string) $orderId, 'Valid public status token did not resolve the order.');
assert_test($invalidTokenLookup === null, 'Invalid public status token resolved an order.');

$paymentService = new PaymentService();
$checkoutKey = str_repeat('b', 64);
$derivedStatusToken = $paymentService->payosStatusTokenForCheckoutKey($checkoutKey);
assert_test(strlen($derivedStatusToken) === 64, 'Derived status token has an invalid length.');
assert_test($derivedStatusToken !== $checkoutKey, 'Checkout idempotency key leaked into the public status token.');
assert_test(
    $derivedStatusToken === $paymentService->payosStatusTokenForCheckoutKey($checkoutKey),
    'Status token derivation is not deterministic.'
);

$db->prepare(
    'INSERT INTO categories (name, slug, is_active, display_order, created_at, updated_at)
     VALUES (:name, :slug, 1, 0, :created_at, :updated_at)'
)->execute([
    ':name' => 'PayOS Integration Category',
    ':slug' => 'payos-integration-category',
    ':created_at' => $timestamp,
    ':updated_at' => $timestamp,
]);
$categoryId = (int) $db->lastInsertId();

$db->prepare(
    'INSERT INTO products (category_id, name, slug, price, stock, status, is_featured, created_at, updated_at)
     VALUES (:category_id, :name, :slug, :price, :stock, :status, 0, :created_at, :updated_at)'
)->execute([
    ':category_id' => $categoryId,
    ':name' => 'PayOS Inventory Fixture',
    ':slug' => 'payos-inventory-fixture',
    ':price' => 5000,
    ':stock' => 10,
    ':status' => 'published',
    ':created_at' => $timestamp,
    ':updated_at' => $timestamp,
]);
$productId = (int) $db->lastInsertId();
$idempotencyHash = hash('sha256', $checkoutKey);
$requestHash = hash('sha256', 'same-checkout-payload');
$orderPayload = [
    'items' => [['product_id' => $productId, 'quantity' => 2]],
    'customer_name' => 'Idempotent Customer',
    'customer_phone' => '0900000001',
    'shipping_address' => 'Idempotency Test Address',
    'status' => 'pending',
    'payment_status' => 'pending',
    'checkout_idempotency_hash' => $idempotencyHash,
    'checkout_request_hash' => $requestHash,
];
$idempotentOrder = $orders->createOrder($orderPayload);
$stockAfterFirstCreate = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test($stockAfterFirstCreate === 8, 'First idempotent order did not reserve stock exactly once.');

$duplicateRejected = false;

try {
    $orders->createOrder($orderPayload);
} catch (PDOException) {
    $duplicateRejected = true;
}

$stockAfterDuplicate = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
$replayedAttempt = $orders->findCheckoutAttemptByTokenHash($idempotencyHash);
assert_test($duplicateRejected, 'Duplicate checkout idempotency key was accepted.');
assert_test($stockAfterDuplicate === 8, 'Duplicate checkout changed inventory.');
assert_test(($replayedAttempt['request_hash'] ?? null) === $requestHash, 'Checkout replay request hash was not stored.');
assert_test(($replayedAttempt['order']['id'] ?? null) === $idempotentOrder['id'], 'Checkout replay did not resolve the original order.');

$payments->upsertForOrder((int) $idempotentOrder['id'], [
    'provider' => 'payos',
    'provider_order_code' => (string) $idempotentOrder['id'],
    'public_token_hash' => hash('sha256', $derivedStatusToken),
    'amount' => 10000,
    'status' => 'failed',
]);
$db->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = :id")
    ->execute([':id' => (int) $idempotentOrder['id']]);
$cancelledOrder = $orders->cancelUnpaidPayosOrder((int) $idempotentOrder['id']);
$stockAfterCancel = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test(($cancelledOrder['status'] ?? null) === 'cancelled', 'Verified failed PayOS order was not cancelled.');
assert_test($stockAfterCancel === 10, 'Verified PayOS cancellation did not restore stock.');

$orders->cancelUnpaidPayosOrder((int) $idempotentOrder['id']);
$stockAfterRepeatedCancel = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test($stockAfterRepeatedCancel === 10, 'Repeated PayOS cancellation restored stock twice.');

$paidOrder = $orders->createOrder(array_merge($orderPayload, [
    'items' => [['product_id' => $productId, 'quantity' => 1]],
    'checkout_idempotency_hash' => hash('sha256', str_repeat('c', 64)),
    'checkout_request_hash' => hash('sha256', 'paid-checkout-payload'),
]));
$payments->upsertForOrder((int) $paidOrder['id'], [
    'provider' => 'payos',
    'provider_order_code' => (string) $paidOrder['id'],
    'public_token_hash' => hash('sha256', str_repeat('d', 64)),
    'amount' => 5000,
    'status' => 'paid',
    'paid_at' => $timestamp,
]);
$db->prepare("UPDATE orders SET status = 'confirmed', payment_status = 'paid' WHERE id = :id")
    ->execute([':id' => (int) $paidOrder['id']]);
$paidCancelRejected = false;

try {
    $orders->cancelUnpaidPayosOrder((int) $paidOrder['id']);
} catch (RuntimeException) {
    $paidCancelRejected = true;
}

$stockAfterPaidCancel = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test($paidCancelRejected, 'Paid PayOS order was allowed to cancel.');
assert_test($stockAfterPaidCancel === 9, 'Rejected paid cancellation changed inventory.');

$unresolvedOrder = $orders->createOrder(array_merge($orderPayload, [
    'items' => [['product_id' => $productId, 'quantity' => 1]],
    'checkout_idempotency_hash' => hash('sha256', str_repeat('e', 64)),
    'checkout_request_hash' => hash('sha256', 'unresolved-checkout-payload'),
]));
$payments->upsertForOrder((int) $unresolvedOrder['id'], [
    'provider' => 'payos',
    'provider_order_code' => (string) $unresolvedOrder['id'],
    'public_token_hash' => hash('sha256', str_repeat('f', 64)),
    'amount' => 5000,
    'status' => 'pending',
    'notes' => 'ambiguous transport failure',
]);
$forceClosed = $orders->forceCloseUnresolvedPayosOrder(
    (int) $unresolvedOrder['id'],
    'Verified absent from PayOS dashboard',
    null
);
$stockAfterForceClose = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test(($forceClosed['status'] ?? null) === 'cancelled', 'Force close did not cancel unresolved order.');
assert_test(($forceClosed['payment_status'] ?? null) === 'failed', 'Force close did not fail unresolved payment.');
assert_test(str_contains((string) ($forceClosed['payment']['notes'] ?? ''), 'FORCE CLOSE AFTER PAYOS REVIEW'), 'Force close evidence was not stored.');
assert_test($stockAfterForceClose === 9, 'Force close did not restore unresolved order stock.');

$repeatedForceCloseRejected = false;

try {
    $orders->forceCloseUnresolvedPayosOrder(
        (int) $unresolvedOrder['id'],
        'Repeated force close must not restore twice',
        null
    );
} catch (RuntimeException) {
    $repeatedForceCloseRejected = true;
}

$stockAfterRepeatedForceClose = (int) $db->query('SELECT stock FROM products WHERE id = ' . $productId)->fetchColumn();
assert_test($repeatedForceCloseRejected, 'Repeated force close was accepted.');
assert_test($stockAfterRepeatedForceClose === 9, 'Repeated force close restored stock twice.');

fwrite(STDOUT, "payOS repository integration fixtures passed.\n");
