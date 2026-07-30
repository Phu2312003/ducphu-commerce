<?php

declare(strict_types=1);

namespace App\Controllers\User;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CartRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\UserRepository;
use App\Services\PaymentService;
use App\Support\Jwt;
use App\Support\RateLimiter;
use PDOException;
use RuntimeException;
use Throwable;

final class OrderController extends Controller
{
    public function index(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $items = (new OrderRepository())->list([], (int) $user['id']);
        Response::success(['items' => $items]);
    }

    public function show(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $order = (new OrderRepository())->findById((int) $params['id']);

        if (!$order) {
            Response::error('Không tìm thấy đơn hàng.', 404);
        }

        if (($user['role'] ?? 'user') !== 'admin' && ($order['user_id'] ?? null) !== $user['id']) {
            Response::error('Bạn không có quyền xem đơn hàng này.', 403);
        }

        Response::success(['order' => $order]);
    }

    public function store(Request $request, array $params): never
    {
        if (!RateLimiter::attempt('checkout-submit', 10, 300)) {
            Response::error('Bạn tạo đơn quá nhanh. Vui lòng thử lại sau ít phút.', 429);
        }

        $data = $this->validate($request, [
            'customer_name' => ['required', 'min:2', 'max:190'],
            'customer_phone' => ['required', 'min:8', 'max:20'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'shipping_address' => ['required', 'min:5', 'max:255'],
            'shipping_city' => ['nullable', 'min:2', 'max:120'],
            'shipping_district' => ['nullable', 'min:2', 'max:120'],
            'shipping_ward' => ['nullable', 'max:120'],
            'notes' => ['nullable', 'max:2000'],
            'items' => ['nullable', 'array', 'max:50'],
            'payment_method' => ['nullable', 'in:bank_qr,cod,payos'],
        ]);
        $data['shipping_ward'] = trim((string) $request->body('shipping_ward', '')) ?: null;
        $data['notes'] = trim((string) $request->body('notes', '')) ?: null;

        $user = $this->resolveOptionalAuthUser($request);
        $items = $request->body('items', []);

        if ((!is_array($items) || $items === []) && $user) {
            $items = (new CartRepository())->getCartItemsForOrder((int) $user['id']);
        }

        if (!is_array($items) || $items === []) {
            Response::error('Đơn hàng phải có ít nhất một sản phẩm.', 422);
        }

        foreach ($items as $item) {
            if (!is_array($item)
                || filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT) === false
                || (int) $item['product_id'] <= 0
                || filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT) === false
                || (int) $item['quantity'] <= 0
                || (int) $item['quantity'] > 99) {
                Response::error('Danh sách sản phẩm không hợp lệ.', 422);
            }
        }

        $orders = new OrderRepository();
        $order = null;
        $paymentMethod = (string) ($request->body('payment_method') ?: 'bank_qr');
        $paymentService = new PaymentService();
        $statusToken = null;
        $checkoutKey = null;
        $checkoutRequestHash = null;

        if ($paymentMethod === 'payos') {
            $candidateToken = strtolower(trim((string) $request->header(
                'idempotency-key',
                $request->body('checkout_token', '')
            )));

            if ($candidateToken !== '' && !preg_match('/^[a-f0-9]{64}$/', $candidateToken)) {
                Response::error('Mã bảo vệ thanh toán PayOS không hợp lệ.', 422);
            }

            $checkoutKey = $candidateToken !== '' ? $candidateToken : null;

            if ($checkoutKey !== null) {
                $statusToken = $paymentService->payosStatusTokenForCheckoutKey($checkoutKey);
                $checkoutRequestHash = $this->checkoutRequestHash($data, $items, $paymentMethod, $user);
                $existingAttempt = $orders->findCheckoutAttemptByTokenHash(hash('sha256', $checkoutKey));

                if ($existingAttempt) {
                    if (!hash_equals((string) $existingAttempt['request_hash'], $checkoutRequestHash)) {
                        Response::error('Mã bảo vệ này đã được dùng cho một yêu cầu đặt hàng khác.', 409);
                    }

                    $existingOrder = $existingAttempt['order'] ?? null;
                    $existingPayment = is_array($existingOrder) ? ($existingOrder['payment'] ?? null) : null;
                    $existingPaymentStatus = is_array($existingPayment)
                        ? (string) ($existingPayment['status'] ?? 'pending')
                        : 'pending';

                    if ($existingPaymentStatus === 'failed') {
                        Response::error('Link thanh toán PayOS trước đó đã bị hủy hoặc hết hạn. Vui lòng gửi lại để tạo giao dịch mới.', 410);
                    }

                    $paymentReady = is_array($existingPayment)
                        && (in_array($existingPaymentStatus, ['paid', 'refunded'], true)
                            || ($existingPaymentStatus === 'pending'
                                && trim((string) ($existingPayment['provider_reference'] ?? '')) !== ''
                                && trim((string) ($existingPayment['checkout_url'] ?? '')) !== ''));

                    if (is_array($existingOrder) && $paymentReady) {
                        $publicPayment = is_array($existingOrder['payment'] ?? null)
                            ? $existingOrder['payment']
                            : [];
                        $publicPayment['status_token'] = $statusToken;

                        Response::success([
                            'order' => $existingOrder,
                            'payment' => $publicPayment,
                        ], 'Yêu cầu đặt hàng này đã được xử lý trước đó.');
                    }

                    header('Retry-After: 2');
                    Response::error('Đơn hàng đang được khởi tạo. Vui lòng thử lại sau vài giây.', 409);
                }
            }
        }

        try {
            if ($paymentMethod === 'payos') {
                $paymentService->assertPayosAvailable();
            }

            $order = $orders->createOrder(array_merge($data, [
                'user_id' => $user['id'] ?? null,
                'items' => $items,
                'payment_status' => 'pending',
                'status' => 'pending',
                'checkout_idempotency_hash' => $checkoutKey !== null ? hash('sha256', $checkoutKey) : null,
                'checkout_request_hash' => $checkoutRequestHash,
            ]));

            $payment = $paymentService->createOrderPayment($order, $paymentMethod, $statusToken);

            if ($user) {
                try {
                    (new CartRepository())->clear((int) $user['id']);
                } catch (Throwable) {
                    // The order already exists, so cart cleanup must not turn success into a retry.
                }
            }

            $order = $orders->findById((int) $order['id']);

            Response::success([
                'order' => $order,
                'payment' => $payment,
            ], 'Đặt hàng thành công.', 201);
        } catch (Throwable $exception) {
            $shouldDeleteOrder = isset($order['id']) && $paymentMethod !== 'payos';

            if (isset($order['id']) && $paymentMethod === 'payos') {
                try {
                    $payosPlaceholder = (new PaymentRepository())->findByOrderId((int) $order['id']);
                    $shouldDeleteOrder = !is_array($payosPlaceholder)
                        || ($payosPlaceholder['provider'] ?? '') !== 'payos';
                } catch (Throwable) {
                    // Fail closed: retain the order if placeholder state cannot be inspected safely.
                    $shouldDeleteOrder = false;
                }
            }

            if ($shouldDeleteOrder) {
                try {
                    $orders->deleteIfAllowed((int) $order['id']);
                } catch (Throwable) {
                    // Preserve the original checkout error; cleanup can be reconciled by Admin.
                }
            }

            if ($exception instanceof PDOException && $checkoutKey !== null && $statusToken !== null && $checkoutRequestHash !== null) {
                try {
                    $existingAttempt = $orders->findCheckoutAttemptByTokenHash(hash('sha256', $checkoutKey));

                    if ($existingAttempt && !hash_equals((string) $existingAttempt['request_hash'], $checkoutRequestHash)) {
                        Response::error('Mã bảo vệ này đã được dùng cho một yêu cầu đặt hàng khác.', 409);
                    }

                    if ($existingAttempt && hash_equals((string) $existingAttempt['request_hash'], $checkoutRequestHash)) {
                        $existingOrder = $existingAttempt['order'] ?? null;
                        $existingPayment = is_array($existingOrder) ? ($existingOrder['payment'] ?? null) : null;
                        $existingPaymentStatus = is_array($existingPayment)
                            ? (string) ($existingPayment['status'] ?? 'pending')
                            : 'pending';

                        if ($existingPaymentStatus === 'failed') {
                            Response::error('Link thanh toán PayOS trước đó đã bị hủy hoặc hết hạn. Vui lòng gửi lại để tạo giao dịch mới.', 410);
                        }

                        $paymentReady = is_array($existingPayment)
                            && (in_array($existingPaymentStatus, ['paid', 'refunded'], true)
                                || ($existingPaymentStatus === 'pending'
                                    && trim((string) ($existingPayment['provider_reference'] ?? '')) !== ''
                                    && trim((string) ($existingPayment['checkout_url'] ?? '')) !== ''));

                        if (is_array($existingOrder) && $paymentReady) {
                            $existingPayment['status_token'] = $statusToken;
                            Response::success([
                                'order' => $existingOrder,
                                'payment' => $existingPayment,
                            ], 'Yêu cầu đặt hàng này đã được xử lý trước đó.');
                        }

                        header('Retry-After: 2');
                        Response::error('Đơn hàng đang được khởi tạo. Vui lòng thử lại sau vài giây.', 409);
                    }
                } catch (PDOException) {
                    // Preserve the original database exception when replay lookup is unavailable.
                }
            }

            if ($exception instanceof PDOException) {
                throw $exception;
            }

            if ($exception instanceof RuntimeException) {
                Response::error($exception->getMessage(), 422);
            }

            throw $exception;
        }
    }

    private function checkoutRequestHash(array $data, array $items, string $paymentMethod, ?array $user): string
    {
        $normalizedItems = array_map(static fn (array $item): array => [
            'product_id' => (int) ($item['product_id'] ?? 0),
            'quantity' => (int) ($item['quantity'] ?? 0),
        ], $items);
        $payload = [
            'user_id' => isset($user['id']) ? (int) $user['id'] : null,
            'payment_method' => $paymentMethod,
            'customer_name' => trim((string) ($data['customer_name'] ?? '')),
            'customer_email' => strtolower(trim((string) ($data['customer_email'] ?? ''))),
            'customer_phone' => trim((string) ($data['customer_phone'] ?? '')),
            'shipping_address' => trim((string) ($data['shipping_address'] ?? '')),
            'shipping_city' => trim((string) ($data['shipping_city'] ?? '')),
            'shipping_district' => trim((string) ($data['shipping_district'] ?? '')),
            'shipping_ward' => trim((string) ($data['shipping_ward'] ?? '')),
            'notes' => trim((string) ($data['notes'] ?? '')),
            'items' => $normalizedItems,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function resolveOptionalAuthUser(Request $request): ?array
    {
        $token = $request->bearerToken();

        if (!$token) {
            return null;
        }

        try {
            $payload = Jwt::decode($token, (string) config('app.jwt_secret'));
        } catch (\Throwable) {
            return null;
        }

        return (new UserRepository())->findById((int) ($payload['sub'] ?? 0));
    }
}
