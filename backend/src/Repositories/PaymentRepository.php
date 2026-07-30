<?php

declare(strict_types=1);

namespace App\Repositories;

use LogicException;

final class PaymentRepository extends BaseRepository
{
    public function upsertForOrder(int $orderId, array $payload): array
    {
        $existing = $this->fetchOne('SELECT * FROM payments WHERE order_id = :order_id LIMIT 1', [':order_id' => $orderId]);

        $data = [
            ':order_id' => $orderId,
            ':provider' => $payload['provider'] ?? ($existing['provider'] ?? 'manual'),
            ':provider_reference' => array_key_exists('provider_reference', $payload) ? $payload['provider_reference'] : ($existing['provider_reference'] ?? null),
            ':provider_order_code' => array_key_exists('provider_order_code', $payload) ? $payload['provider_order_code'] : ($existing['provider_order_code'] ?? null),
            ':public_token_hash' => array_key_exists('public_token_hash', $payload) ? $payload['public_token_hash'] : ($existing['public_token_hash'] ?? null),
            ':checkout_url' => array_key_exists('checkout_url', $payload) ? $payload['checkout_url'] : ($existing['checkout_url'] ?? null),
            ':bank_code' => array_key_exists('bank_code', $payload) ? $payload['bank_code'] : ($existing['bank_code'] ?? null),
            ':bank_account_number' => array_key_exists('bank_account_number', $payload) ? $payload['bank_account_number'] : ($existing['bank_account_number'] ?? null),
            ':bank_account_name' => array_key_exists('bank_account_name', $payload) ? $payload['bank_account_name'] : ($existing['bank_account_name'] ?? null),
            ':qr_payload' => array_key_exists('qr_payload', $payload) ? $payload['qr_payload'] : ($existing['qr_payload'] ?? null),
            ':qr_image_url' => array_key_exists('qr_image_url', $payload) ? $payload['qr_image_url'] : ($existing['qr_image_url'] ?? null),
            ':amount' => array_key_exists('amount', $payload) ? (int) $payload['amount'] : (int) ($existing['amount'] ?? 0),
            ':status' => $payload['status'] ?? ($existing['status'] ?? 'pending'),
            ':paid_at' => array_key_exists('paid_at', $payload) ? $payload['paid_at'] : ($existing['paid_at'] ?? null),
            ':confirmed_by' => array_key_exists('confirmed_by', $payload)
                ? (!empty($payload['confirmed_by']) ? (int) $payload['confirmed_by'] : null)
                : ($existing['confirmed_by'] ?? null),
            ':notes' => array_key_exists('notes', $payload) ? $payload['notes'] : ($existing['notes'] ?? null),
            ':provider_payload' => array_key_exists('provider_payload', $payload) ? $payload['provider_payload'] : ($existing['provider_payload'] ?? null),
            ':updated_at' => now(),
        ];

        if ($existing) {
            unset($data[':order_id']);
            $data[':id'] = $existing['id'];
            $this->statement(
                'UPDATE payments
                 SET provider = :provider,
                     provider_reference = :provider_reference,
                     provider_order_code = :provider_order_code,
                     public_token_hash = :public_token_hash,
                     checkout_url = :checkout_url,
                     bank_code = :bank_code,
                     bank_account_number = :bank_account_number,
                     bank_account_name = :bank_account_name,
                     qr_payload = :qr_payload,
                     qr_image_url = :qr_image_url,
                     amount = :amount,
                     status = :status,
                     paid_at = :paid_at,
                     confirmed_by = :confirmed_by,
                     notes = :notes,
                     provider_payload = :provider_payload,
                     updated_at = :updated_at
                 WHERE id = :id',
                $data
            );
        } else {
            $data[':created_at'] = now();
            $this->statement(
                'INSERT INTO payments (order_id, provider, provider_reference, provider_order_code, public_token_hash, checkout_url, bank_code, bank_account_number, bank_account_name, qr_payload, qr_image_url, amount, status, paid_at, confirmed_by, notes, provider_payload, created_at, updated_at)
                 VALUES (:order_id, :provider, :provider_reference, :provider_order_code, :public_token_hash, :checkout_url, :bank_code, :bank_account_number, :bank_account_name, :qr_payload, :qr_image_url, :amount, :status, :paid_at, :confirmed_by, :notes, :provider_payload, :created_at, :updated_at)',
                $data
            );
        }

        return $this->findByOrderId($orderId) ?? [];
    }

    public function findByOrderId(int $orderId): ?array
    {
        return $this->fetchOne('SELECT * FROM payments WHERE order_id = :order_id LIMIT 1', [':order_id' => $orderId]);
    }

    public function findByProviderOrderCode(string $provider, string $providerOrderCode): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM payments WHERE provider = :provider AND provider_order_code = :provider_order_code LIMIT 1',
            [
                ':provider' => $provider,
                ':provider_order_code' => $providerOrderCode,
            ]
        );
    }

    public function findByPublicTokenHash(string $tokenHash): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM payments
             WHERE provider = 'payos' AND public_token_hash = :token_hash
             LIMIT 1",
            [':token_hash' => $tokenHash]
        );
    }

    public function listStalePendingPayos(string $updatedBefore, int $limit = 50): array
    {
        $limit = max(1, min($limit, 100));

        return $this->fetchAll(
            "SELECT p.order_id, p.provider_order_code, p.updated_at
             FROM payments p
             INNER JOIN orders o ON o.id = p.order_id
             WHERE p.provider = 'payos'
               AND p.status = 'pending'
               AND o.status = 'pending'
               AND p.updated_at <= :updated_before
             ORDER BY p.updated_at ASC
             LIMIT " . $limit,
            [':updated_before' => $updatedBefore]
        );
    }

    /**
     * Apply a PayOS state to both payment and order in one transaction.
     * Paid/refunded payments are monotonic: delayed provider events cannot downgrade them.
     */
    public function applyPayosState(int $orderId, array $payload, string $status): array
    {
        $this->db->beginTransaction();

        try {
            $order = $this->fetchOne(
                'SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE',
                [':id' => $orderId]
            );
            $existing = $this->fetchOne(
                'SELECT * FROM payments WHERE order_id = :order_id LIMIT 1 FOR UPDATE',
                [':order_id' => $orderId]
            );

            if (!$order || !$existing || ($existing['provider'] ?? '') !== 'payos') {
                throw new LogicException('Không tìm thấy thanh toán PayOS để cập nhật.');
            }

            $existingStatus = (string) ($existing['status'] ?? 'pending');
            $terminalStateIsLocked = in_array($existingStatus, ['paid', 'refunded'], true)
                && $status !== $existingStatus;
            $effectiveStatus = $terminalStateIsLocked ? $existingStatus : $status;

            if ($terminalStateIsLocked) {
                $payload = [];
            }

            $payload['provider'] = 'payos';
            $payload['status'] = $effectiveStatus;

            if ($effectiveStatus === 'paid') {
                $payload['paid_at'] = $existing['paid_at'] ?? ($payload['paid_at'] ?? now());
            } elseif ($effectiveStatus === 'refunded') {
                $payload['paid_at'] = $existing['paid_at'] ?? null;
            }

            $payment = $this->upsertForOrder($orderId, $payload);
            $nextOrderStatus = (string) ($order['status'] ?? 'pending');

            if ($effectiveStatus === 'paid' && $nextOrderStatus === 'pending') {
                $nextOrderStatus = 'confirmed';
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
                    ':status' => $nextOrderStatus,
                    ':updated_at' => now(),
                ]
            );

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }

        return [
            'order' => (new OrderRepository())->findById($orderId) ?? [],
            'payment' => $this->findByOrderId($orderId) ?? $payment,
        ];
    }
}
