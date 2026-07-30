<?php

declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;

final class OrderRepository extends BaseRepository
{
    private ProductRepository $products;

    public function __construct()
    {
        parent::__construct();
        $this->products = new ProductRepository();
    }

    public function createOrder(array $payload): array
    {
        $items = $payload['items'] ?? [];

        if ($items === []) {
            throw new RuntimeException('Đơn hàng phải có ít nhất một sản phẩm.');
        }

        $this->db->beginTransaction();

        try {
            $orderNumber = 'ORD' . date('YmdHis') . random_int(100, 999);
            $orderId = $this->insertOrder($payload, $orderNumber);
            $totals = $this->insertOrderItems($orderId, $items);

            $shippingFee = 0;
            $discountAmount = 0;
            $total = $totals['subtotal'] + $shippingFee - $discountAmount;

            $this->statement(
                'UPDATE orders
                 SET subtotal = :subtotal,
                     shipping_fee = :shipping_fee,
                     discount_amount = :discount_amount,
                     total_amount = :total_amount,
                     updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => $orderId,
                    ':subtotal' => $totals['subtotal'],
                    ':shipping_fee' => $shippingFee,
                    ':discount_amount' => $discountAmount,
                    ':total_amount' => $total,
                    ':updated_at' => now(),
                ]
            );

            $this->db->commit();
            return $this->findById($orderId) ?? [];
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function list(array $filters = [], ?int $userId = null): array
    {
        $conditions = [];
        $bindings = [];

        if ($userId) {
            $conditions[] = 'o.user_id = :user_id';
            $bindings[':user_id'] = $userId;
        }

        if (!empty($filters['status'])) {
            $conditions[] = 'o.status = :status';
            $bindings[':status'] = $filters['status'];
        }

        $sql = 'SELECT o.*,
                       p.id AS payment_id,
                       p.provider AS payment_provider,
                       p.provider_reference AS payment_provider_reference,
                       p.provider_order_code AS payment_provider_order_code,
                       p.checkout_url AS payment_checkout_url,
                       p.amount AS payment_amount,
                       p.status AS payment_record_status,
                       p.paid_at AS payment_paid_at
                FROM orders o
                LEFT JOIN payments p ON p.order_id = o.id';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY o.created_at DESC';

        return array_map(fn (array $row) => $this->mapOrder($row, false), $this->fetchAll($sql, $bindings));
    }

    public function findById(int $id): ?array
    {
        $row = $this->fetchOne('SELECT * FROM orders WHERE id = :id LIMIT 1', [':id' => $id]);

        if (!$row) {
            return null;
        }

        $items = $this->fetchAll(
            'SELECT * FROM order_items WHERE order_id = :order_id ORDER BY id ASC',
            [':order_id' => $id]
        );

        $payment = $this->fetchOne('SELECT * FROM payments WHERE order_id = :order_id LIMIT 1', [':order_id' => $id]);

        return $this->mapOrder($row, true, $items, $payment);
    }

    public function findByPayosOrderCode(string $orderCode): ?array
    {
        $row = $this->fetchOne(
            "SELECT o.*
             FROM orders o
             INNER JOIN payments p ON p.order_id = o.id
             WHERE p.provider = 'payos' AND p.provider_order_code = :order_code
             LIMIT 1",
            [':order_code' => $orderCode]
        );

        if (!$row) {
            return null;
        }

        return $this->findById((int) $row['id']);
    }

    public function findByPayosOrderCodeAndTokenHash(string $orderCode, string $tokenHash): ?array
    {
        $row = $this->fetchOne(
            "SELECT o.*
             FROM orders o
             INNER JOIN payments p ON p.order_id = o.id
             WHERE p.provider = 'payos'
               AND p.provider_order_code = :order_code
               AND p.public_token_hash = :token_hash
             LIMIT 1",
            [
                ':order_code' => $orderCode,
                ':token_hash' => $tokenHash,
            ]
        );

        if (!$row) {
            return null;
        }

        return $this->findById((int) $row['id']);
    }

    public function findCheckoutAttemptByTokenHash(string $tokenHash): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, checkout_request_hash
             FROM orders
             WHERE checkout_idempotency_hash = :token_hash
             LIMIT 1',
            [':token_hash' => $tokenHash]
        );

        if (!$row) {
            return null;
        }

        return [
            'request_hash' => (string) ($row['checkout_request_hash'] ?? ''),
            'order' => $this->findById((int) $row['id']),
        ];
    }

    public function updateStatus(int $orderId, string $status): array
    {
        $this->db->beginTransaction();

        try {
            $current = $this->fetchOne('SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE', [':id' => $orderId]);

            if (!$current) {
                throw new RuntimeException('Không tìm thấy đơn hàng.');
            }

            $currentStatus = (string) ($current['status'] ?? 'pending');

            if ($currentStatus === 'cancelled' && $status !== 'cancelled') {
                throw new RuntimeException('Không thể chuyển đơn đã hủy sang trạng thái khác.');
            }

            if ($status === 'cancelled' && in_array($currentStatus, ['shipping', 'completed'], true)) {
                throw new RuntimeException('Không thể hủy đơn đang giao hoặc đã hoàn tất.');
            }

            $this->statement(
                'UPDATE orders SET status = :status, updated_at = :updated_at WHERE id = :id',
                [':id' => $orderId, ':status' => $status, ':updated_at' => now()]
            );

            if ($status === 'cancelled' && $currentStatus !== 'cancelled') {
                $this->restoreOrderStock($orderId);
            }

            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $this->findById($orderId) ?? [];
    }

    public function updatePaymentStatus(int $orderId, string $status): array
    {
        $this->statement(
            'UPDATE orders SET payment_status = :payment_status, updated_at = :updated_at WHERE id = :id',
            [':id' => $orderId, ':payment_status' => $status, ':updated_at' => now()]
        );

        return $this->findById($orderId) ?? [];
    }

    /**
     * Cancel an order only while its locked PayOS payment is still unpaid.
     * This closes the race between a remote cancellation and a paid webhook.
     */
    public function cancelUnpaidPayosOrder(int $orderId): array
    {
        $this->db->beginTransaction();

        try {
            $order = $this->fetchOne(
                'SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE',
                [':id' => $orderId]
            );
            $payment = $this->fetchOne(
                'SELECT * FROM payments WHERE order_id = :order_id LIMIT 1 FOR UPDATE',
                [':order_id' => $orderId]
            );

            if (!$order || !$payment || ($payment['provider'] ?? '') !== 'payos') {
                throw new RuntimeException('Không tìm thấy thanh toán PayOS để hủy đơn.');
            }

            if ((string) ($payment['status'] ?? 'pending') !== 'failed'
                || (string) ($order['payment_status'] ?? 'pending') !== 'failed') {
                throw new RuntimeException('PayOS chưa xác nhận link đã hủy hoặc hết hạn; đơn hàng không được hoàn tồn kho.');
            }

            $currentStatus = (string) ($order['status'] ?? 'pending');

            if (in_array($currentStatus, ['shipping', 'completed'], true)) {
                throw new RuntimeException('Không thể hủy đơn đang giao hoặc đã hoàn tất.');
            }

            if ($currentStatus !== 'cancelled') {
                $this->statement(
                    'UPDATE orders
                     SET status = :status,
                         payment_status = :payment_status,
                         updated_at = :updated_at
                     WHERE id = :id',
                    [
                        ':id' => $orderId,
                        ':status' => 'cancelled',
                        ':payment_status' => (string) ($payment['status'] ?? 'failed'),
                        ':updated_at' => now(),
                    ]
                );
                $this->restoreOrderStock($orderId);
            }

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }

        return $this->findById($orderId) ?? [];
    }

    /**
     * Last-resort operational close after an admin has verified PayOS externally.
     * Never call this automatically: it deliberately bypasses the remote status check.
     */
    public function forceCloseUnresolvedPayosOrder(int $orderId, string $reason, ?int $confirmedBy = null): array
    {
        $reason = trim($reason);

        if (mb_strlen($reason, 'UTF-8') < 10) {
            throw new RuntimeException('Lý do đóng cưỡng bức phải có ít nhất 10 ký tự.');
        }

        $this->db->beginTransaction();

        try {
            $order = $this->fetchOne(
                'SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE',
                [':id' => $orderId]
            );
            $payment = $this->fetchOne(
                'SELECT * FROM payments WHERE order_id = :order_id LIMIT 1 FOR UPDATE',
                [':order_id' => $orderId]
            );

            if (!$order || !$payment || ($payment['provider'] ?? '') !== 'payos') {
                throw new RuntimeException('Không tìm thấy thanh toán PayOS để đóng cưỡng bức.');
            }

            if ((string) ($order['status'] ?? '') !== 'pending') {
                throw new RuntimeException('Chỉ có thể đóng cưỡng bức đơn PayOS đang chờ xử lý.');
            }

            if (in_array((string) ($payment['status'] ?? 'pending'), ['paid', 'refunded'], true)
                || in_array((string) ($order['payment_status'] ?? 'pending'), ['paid', 'refunded'], true)) {
                throw new RuntimeException('Giao dịch đã thanh toán hoặc hoàn tiền; không được đóng cưỡng bức.');
            }

            $existingNotes = trim((string) ($payment['notes'] ?? ''));
            $forceCloseNote = '[FORCE CLOSE AFTER PAYOS REVIEW] ' . mb_substr($reason, 0, 500, 'UTF-8');

            $this->statement(
                'UPDATE payments
                 SET status = :status,
                     paid_at = NULL,
                     confirmed_by = :confirmed_by,
                     notes = :notes,
                     updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => (int) $payment['id'],
                    ':status' => 'failed',
                    ':confirmed_by' => $confirmedBy,
                    ':notes' => $existingNotes !== '' ? $existingNotes . "\n" . $forceCloseNote : $forceCloseNote,
                    ':updated_at' => now(),
                ]
            );
            $this->statement(
                'UPDATE orders
                 SET status = :status,
                     payment_status = :payment_status,
                     updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => $orderId,
                    ':status' => 'cancelled',
                    ':payment_status' => 'failed',
                    ':updated_at' => now(),
                ]
            );
            $this->restoreOrderStock($orderId);
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }

        return $this->findById($orderId) ?? [];
    }

    public function applyPaymentOutcome(int $orderId, array $paymentPayload, string $status): array
    {
        if (!in_array($status, ['pending', 'paid', 'failed', 'refunded'], true)) {
            throw new RuntimeException('Trạng thái thanh toán không hợp lệ.');
        }

        $this->db->beginTransaction();

        try {
            $currentOrder = $this->fetchOne(
                'SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE',
                [':id' => $orderId]
            );

            if (!$currentOrder) {
                throw new RuntimeException('Không tìm thấy đơn hàng.');
            }

            $currentPayment = $this->fetchOne(
                'SELECT * FROM payments WHERE order_id = :order_id LIMIT 1 FOR UPDATE',
                [':order_id' => $orderId]
            );
            $currentPaymentStatus = (string) ($currentPayment['status'] ?? 'pending');
            $effectiveStatus = $status;

            if ($status === 'refunded' && !in_array($currentPaymentStatus, ['paid', 'refunded'], true)) {
                throw new RuntimeException('Chỉ có thể hoàn tiền cho giao dịch đã thanh toán.');
            }

            $terminalStateIsLocked = ($currentPaymentStatus === 'refunded' && $status !== 'refunded')
                || ($currentPaymentStatus === 'paid' && !in_array($status, ['paid', 'refunded'], true));

            if ($terminalStateIsLocked) {
                $effectiveStatus = $currentPaymentStatus;
                $paymentPayload = [];
            }

            $paymentPayload['status'] = $effectiveStatus;

            if ($effectiveStatus === 'paid' && !array_key_exists('paid_at', $paymentPayload)) {
                $paymentPayload['paid_at'] = $currentPayment['paid_at'] ?? now();
            } elseif ($effectiveStatus === 'refunded') {
                $paymentPayload['paid_at'] = $currentPayment['paid_at'] ?? null;
            }

            $payments = new PaymentRepository();
            $updatedPayment = $payments->upsertForOrder($orderId, $paymentPayload);
            $orderStatus = (string) ($currentOrder['status'] ?? 'pending');

            if ($effectiveStatus === 'paid' && $orderStatus === 'pending') {
                $orderStatus = 'confirmed';
            }

            $this->statement(
                'UPDATE orders
                 SET payment_status = :payment_status,
                     status = :status,
                     updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => $orderId,
                    ':payment_status' => $effectiveStatus,
                    ':status' => $orderStatus,
                    ':updated_at' => now(),
                ]
            );

            $this->db->commit();

            return [
                'order' => $this->findById($orderId) ?? [],
                'payment' => $updatedPayment,
                'payment_status' => $effectiveStatus,
            ];
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function countOrders(): int
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS aggregate FROM orders');
        return (int) ($row['aggregate'] ?? 0);
    }

    public function sumRevenue(): int
    {
        $row = $this->fetchOne("SELECT COALESCE(SUM(total_amount), 0) AS aggregate FROM orders WHERE payment_status = 'paid' AND status != 'cancelled'");
        return (int) ($row['aggregate'] ?? 0);
    }

    public function deleteIfAllowed(int $orderId): array
    {
        $this->db->beginTransaction();

        try {
            $order = $this->fetchOne('SELECT * FROM orders WHERE id = :id LIMIT 1', [':id' => $orderId]);

            if (!$order) {
                throw new RuntimeException('Không tìm thấy đơn hàng.');
            }

            if (($order['payment_status'] ?? 'pending') !== 'pending') {
                throw new RuntimeException('Chỉ có thể xóa đơn hàng chưa thanh toán.');
            }

            if (in_array((string) $order['status'], ['shipping', 'completed'], true)) {
                throw new RuntimeException('Không thể xóa đơn hàng đang giao hoặc đã hoàn tất.');
            }

            if (($order['status'] ?? 'pending') !== 'cancelled') {
                $this->restoreOrderStock($orderId);
            }

            $this->statement('DELETE FROM orders WHERE id = :id', [':id' => $orderId]);
            $this->db->commit();

            return $this->mapOrder($order, false);
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    private function insertOrder(array $payload, string $orderNumber): int
    {
        $this->statement(
            'INSERT INTO orders (user_id, order_number, checkout_idempotency_hash, checkout_request_hash, status, payment_status, subtotal, shipping_fee, discount_amount, total_amount, customer_name, customer_email, customer_phone, shipping_address, shipping_city, shipping_district, shipping_ward, notes, created_at, updated_at)
             VALUES (:user_id, :order_number, :checkout_idempotency_hash, :checkout_request_hash, :status, :payment_status, 0, 0, 0, 0, :customer_name, :customer_email, :customer_phone, :shipping_address, :shipping_city, :shipping_district, :shipping_ward, :notes, :created_at, :updated_at)',
            [
                ':user_id' => !empty($payload['user_id']) ? (int) $payload['user_id'] : null,
                ':order_number' => $orderNumber,
                ':checkout_idempotency_hash' => $payload['checkout_idempotency_hash'] ?? null,
                ':checkout_request_hash' => $payload['checkout_request_hash'] ?? null,
                ':status' => $payload['status'] ?? 'pending',
                ':payment_status' => $payload['payment_status'] ?? 'pending',
                ':customer_name' => $payload['customer_name'],
                ':customer_email' => $payload['customer_email'] ?? null,
                ':customer_phone' => $payload['customer_phone'],
                ':shipping_address' => $payload['shipping_address'],
                ':shipping_city' => $payload['shipping_city'] ?? null,
                ':shipping_district' => $payload['shipping_district'] ?? null,
                ':shipping_ward' => $payload['shipping_ward'] ?? null,
                ':notes' => $payload['notes'] ?? null,
                ':created_at' => now(),
                ':updated_at' => now(),
            ]
        );

        return $this->lastInsertId();
    }

    private function insertOrderItems(int $orderId, array $items): array
    {
        $subtotal = 0;

        foreach ($items as $item) {
            $product = $this->products->findPurchasableRawById((int) $item['product_id']);

            if (!$product) {
                throw new RuntimeException('Sản phẩm không tồn tại hoặc hiện không được phép bán.');
            }

            $quantity = (int) $item['quantity'];

            if ($quantity <= 0) {
                throw new RuntimeException('Số lượng sản phẩm không hợp lệ.');
            }

            $regularPrice = (int) $product['price'];
            $salePrice = isset($product['sale_price']) && $product['sale_price'] !== null
                ? (int) $product['sale_price']
                : null;

            if ($regularPrice <= 0
                || ($salePrice !== null && ($salePrice <= 0 || $salePrice > $regularPrice))) {
                throw new RuntimeException(sprintf('Giá bán của sản phẩm "%s" không hợp lệ.', $product['name']));
            }

            $unitPrice = $salePrice ?? $regularPrice;
            $lineTotal = $unitPrice * $quantity;
            $subtotal += $lineTotal;

            $stockUpdate = $this->statement(
                'UPDATE products
                 SET stock = stock - :quantity, updated_at = :updated_at
                 WHERE id = :id AND status = :status AND stock >= :minimum_stock',
                [
                    ':id' => $product['id'],
                    ':quantity' => $quantity,
                    ':minimum_stock' => $quantity,
                    ':status' => 'published',
                    ':updated_at' => now(),
                ]
            );

            if ($stockUpdate->rowCount() !== 1) {
                throw new RuntimeException(sprintf('Sản phẩm "%s" không đủ tồn kho.', $product['name']));
            }

            $this->statement(
                'INSERT INTO order_items (order_id, product_id, product_name, product_slug, product_image, unit_price, quantity, subtotal, created_at)
                 VALUES (:order_id, :product_id, :product_name, :product_slug, :product_image, :unit_price, :quantity, :subtotal, :created_at)',
                [
                    ':order_id' => $orderId,
                    ':product_id' => $product['id'],
                    ':product_name' => $product['name'],
                    ':product_slug' => $product['slug'],
                    ':product_image' => $product['primary_image'] ?? null,
                    ':unit_price' => $unitPrice,
                    ':quantity' => $quantity,
                    ':subtotal' => $lineTotal,
                    ':created_at' => now(),
                ]
            );

        }

        return ['subtotal' => $subtotal];
    }

    private function restoreOrderStock(int $orderId): void
    {
        $items = $this->fetchAll('SELECT product_id, quantity FROM order_items WHERE order_id = :order_id', [':order_id' => $orderId]);

        foreach ($items as $item) {
            $this->statement(
                'UPDATE products SET stock = stock + :quantity, updated_at = :updated_at WHERE id = :id',
                [
                    ':id' => (int) $item['product_id'],
                    ':quantity' => (int) $item['quantity'],
                    ':updated_at' => now(),
                ]
            );
        }
    }

    private function mapOrder(array $row, bool $withItems = false, array $items = [], ?array $payment = null): array
    {
        $mapped = [
            'id' => (string) $row['id'],
            'order_number' => $row['order_number'],
            'user_id' => isset($row['user_id']) && $row['user_id'] !== null ? (string) $row['user_id'] : null,
            'status' => $row['status'],
            'payment_status' => $row['payment_status'],
            'subtotal' => (int) $row['subtotal'],
            'shipping_fee' => (int) $row['shipping_fee'],
            'discount_amount' => (int) $row['discount_amount'],
            'total_amount' => (int) $row['total_amount'],
            'customer_name' => $row['customer_name'],
            'customer_email' => $row['customer_email'] ?? null,
            'customer_phone' => $row['customer_phone'],
            'shipping_address' => $row['shipping_address'],
            'shipping_city' => $row['shipping_city'] ?? null,
            'shipping_district' => $row['shipping_district'] ?? null,
            'shipping_ward' => $row['shipping_ward'] ?? null,
            'notes' => $row['notes'] ?? null,
            'created_at' => $row['created_at'],
        ];

        if (!$withItems && isset($row['payment_id']) && $row['payment_id'] !== null) {
            $mapped['payment'] = [
                'id' => (string) $row['payment_id'],
                'provider' => $row['payment_provider'],
                'provider_reference' => $row['payment_provider_reference'] ?? null,
                'provider_order_code' => $row['payment_provider_order_code'] ?? null,
                'checkout_url' => $row['payment_checkout_url'] ?? null,
                'amount' => (int) ($row['payment_amount'] ?? $row['total_amount']),
                'status' => $row['payment_record_status'] ?? $row['payment_status'],
                'paid_at' => $row['payment_paid_at'] ?? null,
            ];
        }

        if ($withItems) {
            $mapped['order_items'] = array_map(static fn (array $item) => [
                'id' => (string) $item['id'],
                'product_id' => (string) $item['product_id'],
                'product_name' => $item['product_name'],
                'product_slug' => $item['product_slug'],
                'product_image' => $item['product_image'] ?? null,
                'product_price' => (int) $item['unit_price'],
                'quantity' => (int) $item['quantity'],
                'subtotal' => (int) $item['subtotal'],
            ], $items);

            $mapped['payment'] = $payment ? [
                'id' => (string) $payment['id'],
                'provider' => $payment['provider'],
                'provider_reference' => $payment['provider_reference'] ?? null,
                'provider_order_code' => $payment['provider_order_code'] ?? null,
                'checkout_url' => $payment['checkout_url'] ?? null,
                'bank_code' => $payment['bank_code'] ?? null,
                'bank_account_number' => $payment['bank_account_number'] ?? null,
                'bank_account_name' => $payment['bank_account_name'] ?? null,
                'qr_payload' => $payment['qr_payload'] ?? null,
                'qr_image_url' => $payment['qr_image_url'] ?? null,
                'amount' => (int) $payment['amount'],
                'status' => $payment['status'],
                'paid_at' => $payment['paid_at'] ?? null,
                'notes' => $payment['notes'] ?? null,
            ] : null;
        }

        return $mapped;
    }
}
