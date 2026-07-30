<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use RuntimeException;

final class PaymentService
{
    private const PLACEHOLDER_ACCOUNTS = ['0123456789', '0000000000', 'YOUR_REAL_ACCOUNT_NUMBER'];

    private PaymentRepository $payments;

    public function __construct()
    {
        $this->payments = new PaymentRepository();
    }

    public function assertPayosAvailable(): void
    {
        if (env('PAYOS_ENABLED', false) !== true) {
            throw new RuntimeException('Thanh toán PayOS hiện chưa được bật.');
        }

        $this->payosCredentials();
    }

    public function payosStatusTokenForCheckoutKey(string $checkoutKey): string
    {
        $checkoutKey = strtolower(trim($checkoutKey));

        if (!preg_match('/^[a-f0-9]{64}$/', $checkoutKey)) {
            throw new RuntimeException('Mã bảo vệ thanh toán PayOS không hợp lệ.');
        }

        return hash('sha256', "payos-status\0" . $checkoutKey);
    }

    public function createOrderPayment(array $order, string $method = 'bank_qr', ?string $statusToken = null): array
    {
        if (!in_array($method, ['bank_qr', 'cod', 'payos'], true)) {
            throw new RuntimeException('Phương thức thanh toán không hợp lệ.');
        }

        if ($method === 'payos') {
            $this->assertPayosAvailable();
            return $this->createPayosPayment($order, $statusToken);
        }

        $provider = $method === 'cod' ? 'cash_on_delivery' : 'vietqr';

        $payment = [
            'provider' => $provider,
            'provider_reference' => $order['order_number'] ?? null,
            'amount' => (int) $order['total_amount'],
            'status' => 'pending',
        ];

        if ($method !== 'cod') {
            $reference = $order['order_number'];
            $config = $this->vietQrConfig();
            $qr = $this->generateVietQrPayload($reference, (int) $order['total_amount']);

            $payment = array_merge($payment, [
                'provider_reference' => $reference,
                'bank_code' => $config['bank_code'],
                'bank_account_number' => $config['account_no'],
                'bank_account_name' => $config['account_name'],
                'qr_payload' => $qr['qr_payload'],
                'qr_image_url' => $qr['qr_image_url'],
            ]);
        }

        return $this->payments->upsertForOrder((int) $order['id'], $payment);
    }

    public function confirmPayment(int $orderId, string $status, ?int $confirmedBy = null): array
    {
        return $this->payments->upsertForOrder($orderId, [
            'status' => $status,
            'paid_at' => $status === 'paid' ? now() : null,
            'confirmed_by' => $confirmedBy,
        ]);
    }

    public function syncPayosPayment(int $orderId): array
    {
        [$clientId, $apiKey] = $this->payosCredentials();

        $orders = new OrderRepository();
        $order = $orders->findById($orderId);

        if (!$order) {
            throw new RuntimeException('Không tìm thấy đơn hàng.');
        }

        $payment = $order['payment'] ?? $this->payments->findByOrderId($orderId);

        if (!$payment || ($payment['provider'] ?? '') !== 'payos') {
            throw new RuntimeException('Đơn hàng này không phải thanh toán PayOS.');
        }

        $orderCode = (string) ($payment['provider_order_code'] ?? '');

        if ($orderCode === '') {
            throw new RuntimeException('Đơn PayOS chưa có orderCode để đồng bộ.');
        }

        $response = $this->payosRequest('GET', '/v2/payment-requests/' . rawurlencode($orderCode), null, $clientId, $apiKey);

        if (($response['code'] ?? '') !== '00') {
            throw new RuntimeException((string) ($response['desc'] ?? 'Không thể lấy trạng thái PayOS.'));
        }

        $data = $this->verifiedPayosResponseData($response);
        $this->assertPayosPaymentIdentity($data, $orderCode, (int) $payment['amount']);

        $payosStatus = strtoupper((string) ($data['status'] ?? 'PENDING'));
        $paymentStatus = $this->mapPayosStatus($payosStatus);

        $updated = $this->payments->applyPayosState($orderId, [
            'provider' => 'payos',
            'provider_reference' => $data['id'] ?? $data['paymentLinkId'] ?? ($payment['provider_reference'] ?? null),
            'provider_order_code' => (string) ($data['orderCode'] ?? $orderCode),
            'checkout_url' => $data['checkoutUrl'] ?? ($payment['checkout_url'] ?? null),
            'qr_payload' => $data['qrCode'] ?? ($payment['qr_payload'] ?? null),
            'amount' => (int) ($data['amount'] ?? $payment['amount']),
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === 'paid' ? ($payment['paid_at'] ?? now()) : null,
            'notes' => $data['cancellationReason'] ?? ('PayOS status: ' . $payosStatus),
            'provider_payload' => json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $paymentStatus);

        if (in_array($payosStatus, ['CANCELLED', 'CANCELED', 'EXPIRED'], true)) {
            $updated['order'] = $orders->cancelUnpaidPayosOrder($orderId);
        }

        return [
            'order' => $updated['order'],
            'payment' => $updated['payment'],
            'payos_status' => $payosStatus,
        ];
    }

    /**
     * Cancel the remote PayOS link, then atomically cancel the still-unpaid local order.
     */
    public function cancelPayosPayment(int $orderId, string $reason = 'Order cancelled by merchant'): array
    {
        [$clientId, $apiKey] = $this->payosCredentials();

        $orders = new OrderRepository();
        $order = $orders->findById($orderId);
        $payment = $order['payment'] ?? $this->payments->findByOrderId($orderId);

        if (!$order || !$payment || ($payment['provider'] ?? '') !== 'payos') {
            throw new RuntimeException('Không tìm thấy thanh toán PayOS để hủy.');
        }

        if (in_array((string) ($order['status'] ?? 'pending'), ['shipping', 'completed'], true)) {
            throw new RuntimeException('Không thể hủy link PayOS của đơn đang giao hoặc đã hoàn tất.');
        }

        if (($payment['status'] ?? 'pending') === 'paid') {
            throw new RuntimeException('Thanh toán PayOS đã hoàn tất và không thể hủy.');
        }

        $orderCode = trim((string) ($payment['provider_order_code'] ?? ''));

        if ($orderCode === '') {
            throw new RuntimeException('Đơn PayOS chưa có orderCode để hủy.');
        }

        $synced = $this->syncPayosPayment($orderId);
        $syncedPayosStatus = strtoupper((string) ($synced['payos_status'] ?? 'PENDING'));

        if ($syncedPayosStatus === 'PAID') {
            throw new RuntimeException('PayOS báo giao dịch đã thanh toán; không được hủy đơn hàng local.');
        }

        if (in_array($syncedPayosStatus, ['CANCELLED', 'CANCELED', 'EXPIRED'], true)) {
            $synced['order'] = $orders->cancelUnpaidPayosOrder($orderId);
            return $synced;
        }

        $payment = is_array($synced['payment'] ?? null) ? $synced['payment'] : $payment;

        $response = $this->payosRequest(
            'POST',
            '/v2/payment-requests/' . rawurlencode($orderCode) . '/cancel',
            ['cancellationReason' => mb_substr(trim($reason), 0, 255, 'UTF-8')],
            $clientId,
            $apiKey
        );

        if (($response['code'] ?? '') !== '00') {
            throw new RuntimeException((string) ($response['desc'] ?? 'Không thể hủy link thanh toán PayOS.'));
        }

        $data = $this->verifiedPayosResponseData($response);
        $this->assertPayosPaymentIdentity($data, $orderCode, (int) $payment['amount']);
        $payosStatus = strtoupper((string) ($data['status'] ?? ''));

        if (!in_array($payosStatus, ['CANCELLED', 'CANCELED', 'PAID'], true)) {
            throw new RuntimeException('PayOS chưa xác nhận link thanh toán đã được hủy.');
        }

        $paymentStatus = $this->mapPayosStatus($payosStatus);
        $updated = $this->payments->applyPayosState($orderId, [
            'provider_reference' => $data['id'] ?? $data['paymentLinkId'] ?? ($payment['provider_reference'] ?? null),
            'provider_order_code' => (string) ($data['orderCode'] ?? $orderCode),
            'amount' => (int) ($data['amount'] ?? $payment['amount']),
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === 'paid' ? ($payment['paid_at'] ?? now()) : null,
            'notes' => $data['cancellationReason'] ?? $reason,
            'provider_payload' => json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], $paymentStatus);

        if ($payosStatus === 'PAID') {
            throw new RuntimeException('PayOS báo giao dịch đã thanh toán; không được hủy đơn hàng local.');
        }

        $updated['order'] = $orders->cancelUnpaidPayosOrder($orderId);

        return [
            'order' => $updated['order'],
            'payment' => $updated['payment'],
            'payos_status' => $payosStatus,
        ];
    }

    /**
     * Reconcile and cancel stale PayOS links. Intended for a short cPanel Cron run.
     */
    public function reconcileStalePayosPayments(int $timeoutMinutes = 30, int $limit = 50): array
    {
        $timeoutMinutes = max(5, min($timeoutMinutes, 1440));
        $limit = max(1, min($limit, 100));
        $updatedBefore = gmdate('Y-m-d H:i:s', time() - ($timeoutMinutes * 60));
        $candidates = $this->payments->listStalePendingPayos($updatedBefore, $limit);
        $summary = [
            'checked' => 0,
            'cancelled' => 0,
            'paid' => 0,
            'errors' => [],
        ];

        foreach ($candidates as $candidate) {
            $orderId = (int) ($candidate['order_id'] ?? 0);

            if ($orderId <= 0) {
                continue;
            }

            $summary['checked']++;

            try {
                $result = $this->cancelPayosPayment($orderId, 'PayOS link expired by checkout timeout');
                $status = (string) ($result['payment']['status'] ?? 'pending');

                if ($status === 'paid') {
                    $summary['paid']++;
                } elseif (($result['order']['status'] ?? '') === 'cancelled') {
                    $summary['cancelled']++;
                }
            } catch (RuntimeException $exception) {
                $payment = $this->payments->findByOrderId($orderId);

                if (($payment['status'] ?? '') === 'paid') {
                    $summary['paid']++;
                    continue;
                }

                $summary['errors'][] = [
                    'order_id' => $orderId,
                    'message' => mb_substr($exception->getMessage(), 0, 240, 'UTF-8'),
                ];
            }
        }

        return $summary;
    }

    public function handlePayosWebhook(array $payload): array
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $signature = (string) ($payload['signature'] ?? '');

        if ($data === [] || $signature === '') {
            throw new RuntimeException('Webhook PayOS không hợp lệ.');
        }

        if (!$this->verifyPayosSignature($data, $signature)) {
            throw new RuntimeException('Chữ ký webhook PayOS không hợp lệ.');
        }

        $orderCode = isset($data['orderCode']) ? (string) $data['orderCode'] : '';

        if ($orderCode === '') {
            return ['ignored' => true, 'reason' => 'missing_order_code'];
        }

        $payment = $this->payments->findByProviderOrderCode('payos', $orderCode);

        if (!$payment) {
            return ['ignored' => true, 'reason' => 'payment_not_found', 'order_code' => $orderCode];
        }

        $this->assertPayosPaymentIdentity($data, $orderCode, (int) $payment['amount'], true);

        $incomingPaymentLinkId = trim((string) ($data['paymentLinkId'] ?? ''));
        $expectedPaymentLinkId = trim((string) ($payment['provider_reference'] ?? ''));

        if ($expectedPaymentLinkId !== '' && !hash_equals($expectedPaymentLinkId, $incomingPaymentLinkId)) {
            throw new RuntimeException('paymentLinkId PayOS không khớp đơn hàng.');
        }

        $success = (bool) ($payload['success'] ?? false);
        $code = (string) ($payload['code'] ?? ($data['code'] ?? ''));
        $dataCode = (string) ($data['code'] ?? '');

        if (!$success || $code !== '00' || ($dataCode !== '' && $dataCode !== '00')) {
            return [
                'ignored' => true,
                'reason' => 'non_success_event',
                'order_code' => $orderCode,
            ];
        }

        $updated = $this->payments->applyPayosState((int) $payment['order_id'], [
            'status' => 'paid',
            'paid_at' => $this->payosPaidAt($data['transactionDateTime'] ?? null),
            'provider_reference' => $data['paymentLinkId'] ?? ($payment['provider_reference'] ?? null),
            'provider_payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'notes' => $data['reference'] ?? null,
        ], 'paid');

        return [
            'ignored' => false,
            'status' => 'paid',
            'already_paid' => ($payment['status'] ?? 'pending') === 'paid',
            'order' => $updated['order'],
        ];
    }

    private function createPayosPayment(array $order, ?string $statusToken = null): array
    {
        [$clientId, $apiKey] = $this->payosCredentials();

        $orderCode = (int) $order['id'];
        $amount = (int) $order['total_amount'];
        $statusToken = strtolower(trim((string) $statusToken));

        if ($statusToken === '') {
            $statusToken = bin2hex(random_bytes(32));
        } elseif (!preg_match('/^[a-f0-9]{64}$/', $statusToken)) {
            throw new RuntimeException('Mã bảo vệ thanh toán PayOS không hợp lệ.');
        }

        $statusTokenHash = hash('sha256', $statusToken);
        $description = substr($this->normalizeVietQrText('DH' . $orderCode), 0, 9) ?: ('DH' . $orderCode);
        $frontendUrl = rtrim((string) config('app.frontend_url', ''), '/');
        $returnUrl = $this->appendQueryParameter(
            trim((string) env('PAYOS_RETURN_URL', '')) ?: $frontendUrl . '/payment-result',
            'token',
            $statusToken
        );
        $cancelUrl = $this->appendQueryParameter(
            trim((string) env('PAYOS_CANCEL_URL', '')) ?: $frontendUrl . '/payment-result?cancel=true',
            'token',
            $statusToken
        );
        $signatureData = [
            'amount' => $amount,
            'cancelUrl' => $cancelUrl,
            'description' => $description,
            'orderCode' => $orderCode,
            'returnUrl' => $returnUrl,
        ];

        $body = [
            'orderCode' => $orderCode,
            'amount' => $amount,
            'description' => $description,
            'cancelUrl' => $cancelUrl,
            'returnUrl' => $returnUrl,
            'expiredAt' => time() + ($this->payosExpireMinutes() * 60),
            'signature' => $this->payosSignature($signatureData),
        ];

        foreach (['buyerName' => 'customer_name', 'buyerEmail' => 'customer_email', 'buyerPhone' => 'customer_phone'] as $payosKey => $orderKey) {
            $value = trim((string) ($order[$orderKey] ?? ''));

            if ($value !== '') {
                $body[$payosKey] = $value;
            }
        }

        if (!empty($order['order_items']) && is_array($order['order_items'])) {
            $body['items'] = array_map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['product_name'] ?? 'San pham'), 0, 120, 'UTF-8'),
                'quantity' => (int) ($item['quantity'] ?? 1),
                'price' => (int) ($item['product_price'] ?? 0),
            ], $order['order_items']);
        }

        $this->payments->upsertForOrder((int) $order['id'], [
            'provider' => 'payos',
            'provider_order_code' => (string) $orderCode,
            'public_token_hash' => $statusTokenHash,
            'amount' => $amount,
            'status' => 'pending',
            'notes' => 'PayOS initialization pending.',
        ]);

        $response = $this->payosRequest('POST', '/v2/payment-requests', $body, $clientId, $apiKey);

        if (($response['code'] ?? '') !== '00') {
            throw new RuntimeException((string) ($response['desc'] ?? 'Không thể tạo link thanh toán PayOS.'));
        }

        $data = $this->verifiedPayosResponseData($response);
        $this->assertPayosPaymentIdentity($data, (string) $orderCode, $amount, true);

        if (empty($data['paymentLinkId']) || empty($data['checkoutUrl'])) {
            throw new RuntimeException('PayOS trả về link thanh toán không đầy đủ.');
        }

        $payment = $this->payments->upsertForOrder((int) $order['id'], [
            'provider' => 'payos',
            'provider_reference' => $data['paymentLinkId'] ?? null,
            'provider_order_code' => (string) ($data['orderCode'] ?? $orderCode),
            'public_token_hash' => $statusTokenHash,
            'checkout_url' => $data['checkoutUrl'] ?? null,
            'qr_payload' => $data['qrCode'] ?? null,
            'amount' => $amount,
            'status' => 'pending',
            'notes' => 'PayOS status: ' . strtoupper((string) ($data['status'] ?? 'PENDING')),
            'provider_payload' => json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        unset($payment['public_token_hash'], $payment['provider_payload']);
        $payment['status_token'] = $statusToken;

        return $payment;
    }

    private function generateVietQrPayload(string $reference, int $amount): array
    {
        if ($amount <= 0) {
            throw new RuntimeException('Số tiền thanh toán không hợp lệ.');
        }

        $config = $this->vietQrConfig();
        $accountNo = $config['account_no'];
        $accountName = rawurlencode($config['account_name']);
        $template = $config['template'];
        $description = substr($this->normalizeVietQrText($reference), 0, 25) ?: $reference;
        $bankId = $config['bank_id'];
        $quickLink = sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png?amount=%d&addInfo=%s&accountName=%s',
            rawurlencode($bankId),
            rawurlencode($accountNo),
            rawurlencode($template),
            $amount,
            rawurlencode($description),
            $accountName
        );

        $clientId = (string) env('VIETQR_CLIENT_ID', '');
        $apiKey = (string) env('VIETQR_API_KEY', '');
        $bankBin = $config['bank_bin'];

        if ($clientId === '' || $apiKey === '' || !function_exists('curl_init')) {
            return [
                'qr_payload' => $description,
                'qr_image_url' => $quickLink,
            ];
        }

        if (!preg_match('/^\d{6}$/', $bankBin)) {
            throw new RuntimeException('QR_BANK_BIN phải là mã BIN ngân hàng gồm 6 chữ số để dùng VietQR API.');
        }

        $body = json_encode([
            'accountNo' => $accountNo,
            'accountName' => substr($this->normalizeVietQrText($config['account_name']), 0, 50),
            'acqId' => (int) $bankBin,
            'amount' => $amount,
            'addInfo' => $description,
            'format' => 'text',
            'template' => $template,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($body === false) {
            throw new RuntimeException('Không thể tạo payload QR.');
        }

        $ch = curl_init('https://api.vietqr.io/v2/generate');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-client-id: ' . $clientId,
                'x-api-key: ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 15,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode >= 400) {
            return [
                'qr_payload' => $description,
                'qr_image_url' => $quickLink,
                'note' => $error ?: 'Fallback sang Quick Link.',
            ];
        }

        $decoded = json_decode($response, true);
        $data = is_array($decoded) ? ($decoded['data'] ?? []) : [];

        return [
            'qr_payload' => $data['qrCode'] ?? $description,
            'qr_image_url' => $data['qrDataURL'] ?? $quickLink,
        ];
    }

    private function vietQrConfig(): array
    {
        $accountNo = trim((string) env('QR_ACCOUNT_NUMBER', ''));
        $accountName = trim((string) env('QR_ACCOUNT_NAME', ''));
        $bankBin = trim((string) env('QR_BANK_BIN', ''));
        $bankId = trim((string) env('QR_BANK_ID', $bankBin));
        $bankCode = trim((string) env('QR_BANK_CODE', $bankId));
        $template = trim((string) env('QR_TEMPLATE', 'compact2')) ?: 'compact2';

        if ($accountNo === '' || in_array($accountNo, self::PLACEHOLDER_ACCOUNTS, true) || !preg_match('/^\d{6,19}$/', $accountNo)) {
            throw new RuntimeException('Chưa cấu hình số tài khoản VietQR thật. Vui lòng cập nhật QR_ACCOUNT_NUMBER trong backend/.env.');
        }

        $normalizedAccountName = $this->normalizeVietQrText($accountName);

        if ($accountName === '' || strpos($normalizedAccountName, 'YOUR') !== false || strpos($normalizedAccountName, 'ACCOUNT NAME') !== false || strlen($normalizedAccountName) < 5) {
            throw new RuntimeException('Chưa cấu hình tên chủ tài khoản VietQR hợp lệ. Vui lòng cập nhật QR_ACCOUNT_NAME trong backend/.env.');
        }

        if ($bankId === '') {
            throw new RuntimeException('Chưa cấu hình ngân hàng nhận tiền. Vui lòng cập nhật QR_BANK_ID hoặc QR_BANK_BIN trong backend/.env.');
        }

        return [
            'account_no' => $accountNo,
            'account_name' => $accountName,
            'bank_bin' => $bankBin,
            'bank_id' => $bankId,
            'bank_code' => $bankCode !== '' ? strtoupper($bankCode) : strtoupper($bankId),
            'template' => $template,
        ];
    }

    private function payosCredentials(): array
    {
        $clientId = trim((string) env('PAYOS_CLIENT_ID', ''));
        $apiKey = trim((string) env('PAYOS_API_KEY', ''));
        $checksumKey = trim((string) env('PAYOS_CHECKSUM_KEY', ''));

        if ($clientId === '' || $apiKey === '' || $checksumKey === '') {
            throw new RuntimeException('Chưa cấu hình PayOS. Vui lòng cập nhật PAYOS_CLIENT_ID, PAYOS_API_KEY và PAYOS_CHECKSUM_KEY.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Máy chủ chưa bật PHP cURL để gọi PayOS.');
        }

        return [$clientId, $apiKey, $checksumKey];
    }

    private function payosExpireMinutes(): int
    {
        return max(5, min((int) env('PAYOS_EXPIRE_MINUTES', 30), 1440));
    }

    private function payosRequest(string $method, string $path, ?array $body, string $clientId, string $apiKey): array
    {
        $ch = curl_init('https://api-merchant.payos.vn' . $path);

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-client-id: ' . $clientId,
                'x-api-key: ' . $apiKey,
            ],
            CURLOPT_TIMEOUT => 20,
        ];

        if ($body !== null) {
            $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($encoded === false) {
                throw new RuntimeException('Không thể tạo payload PayOS.');
            }

            $options[CURLOPT_POSTFIELDS] = $encoded;
        }

        curl_setopt_array($ch, $options);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode >= 400) {
            throw new RuntimeException($error ?: 'PayOS trả về lỗi HTTP ' . $httpCode . '.');
        }

        $decoded = json_decode((string) $response, true);

        if (!is_array($decoded)) {
            throw new RuntimeException('PayOS trả về dữ liệu không hợp lệ.');
        }

        return $decoded;
    }

    private function mapPayosStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'PAID' => 'paid',
            'CANCELLED', 'CANCELED', 'EXPIRED' => 'failed',
            default => 'pending',
        };
    }

    private function verifiedPayosResponseData(array $response): array
    {
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $signature = trim((string) ($response['signature'] ?? ''));

        if ($data === [] || $signature === '') {
            throw new RuntimeException('PayOS trả về dữ liệu hoặc chữ ký không hợp lệ.');
        }

        if (!$this->verifyPayosSignature($data, $signature)) {
            throw new RuntimeException('Chữ ký phản hồi PayOS không hợp lệ.');
        }

        return $data;
    }

    private function assertPayosPaymentIdentity(array $data, string $orderCode, int $amount, bool $requireCurrency = false): void
    {
        if (!array_key_exists('orderCode', $data) || (string) $data['orderCode'] !== $orderCode) {
            throw new RuntimeException('orderCode PayOS không khớp đơn hàng.');
        }

        if (!array_key_exists('amount', $data) || (int) $data['amount'] !== $amount) {
            throw new RuntimeException('Số tiền PayOS không khớp đơn hàng.');
        }

        $currency = strtoupper(trim((string) ($data['currency'] ?? '')));

        if (($requireCurrency && $currency === '') || ($currency !== '' && $currency !== 'VND')) {
            throw new RuntimeException('Đơn vị tiền tệ PayOS không hợp lệ.');
        }
    }

    private function appendQueryParameter(string $url, string $name, string $value): string
    {
        $fragment = '';
        $fragmentPosition = strpos($url, '#');

        if ($fragmentPosition !== false) {
            $fragment = substr($url, $fragmentPosition);
            $url = substr($url, 0, $fragmentPosition);
        }

        if (str_ends_with($url, '?') || str_ends_with($url, '&')) {
            $separator = '';
        } else {
            $separator = str_contains($url, '?') ? '&' : '?';
        }

        return $url . $separator . rawurlencode($name) . '=' . rawurlencode($value) . $fragment;
    }

    private function payosSignature(array $data): string
    {
        return hash_hmac('sha256', $this->payosSignatureSource($data), trim((string) env('PAYOS_CHECKSUM_KEY', '')));
    }

    private function verifyPayosSignature(array $data, string $signature): bool
    {
        return hash_equals($this->payosSignature($data), strtolower(trim($signature)));
    }

    private function payosSignatureSource(array $data): string
    {
        ksort($data);
        $pairs = [];

        foreach ($data as $key => $value) {
            $pairs[] = $key . '=' . $this->payosValueToString($value);
        }

        return implode('&', $pairs);
    }

    private function payosValueToString(mixed $value): string
    {
        if ($value === null || (is_string($value) && in_array(strtolower($value), ['null', 'undefined'], true))) {
            return '';
        }

        if (is_array($value)) {
            if (!array_is_list($value)) {
                return '[object Object]';
            }

            $normalized = array_map(function (mixed $item): mixed {
                if (is_object($item)) {
                    $item = (array) $item;
                }

                if (is_array($item) && !array_is_list($item)) {
                    ksort($item);
                }

                return $item;
            }, $value);

            $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($encoded === false) {
                throw new RuntimeException('Không thể chuẩn hóa dữ liệu chữ ký PayOS.');
            }

            return $encoded;
        }

        if (is_object($value)) {
            return '[object Object]';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }

    private function payosPaidAt(mixed $value): string
    {
        if (is_string($value) && $value !== '') {
            $timestamp = strtotime($value);

            if ($timestamp !== false) {
                return gmdate('Y-m-d H:i:s', $timestamp);
            }
        }

        return now();
    }

    private function normalizeVietQrText(string $value): string
    {
        $value = strtr($value, ['Đ' => 'D', 'đ' => 'd']);
        $converted = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : false;

        if ($converted !== false) {
            $value = $converted;
        }

        $value = strtoupper($value);
        $value = preg_replace('/[^A-Z0-9 ]/', '', $value) ?: '';
        $value = preg_replace('/\s+/', ' ', $value) ?: '';

        return trim($value);
    }
}
