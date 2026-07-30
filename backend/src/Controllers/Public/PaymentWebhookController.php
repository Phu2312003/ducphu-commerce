<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\OrderRepository;
use App\Services\AuditService;
use App\Services\PaymentService;
use App\Support\RateLimiter;
use PDOException;
use RuntimeException;
use Throwable;

final class PaymentWebhookController extends Controller
{
    public function status(Request $request, array $params): never
    {
        $orderCode = trim((string) $request->query('order_code', $request->query('orderCode', '')));
        $token = trim((string) $request->query('token', ''));

        if (!RateLimiter::attempt('payos-status', 30, 60)) {
            Response::error('Bạn kiểm tra trạng thái quá nhanh. Vui lòng thử lại sau.', 429);
        }

        if ($orderCode === '' || !preg_match('/^[0-9]{1,20}$/', $orderCode) || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            Response::error('Không tìm thấy giao dịch thanh toán.', 404);
        }

        $order = (new OrderRepository())->findByPayosOrderCodeAndTokenHash(
            $orderCode,
            hash('sha256', $token)
        );

        if (!$order) {
            Response::error('Không tìm thấy giao dịch thanh toán.', 404);
        }

        $payment = $order['payment'] ?? null;

        Response::success([
            'order' => [
                'id' => $order['id'],
                'order_number' => $order['order_number'],
                'status' => $order['status'],
                'payment_status' => $order['payment_status'],
                'total_amount' => $order['total_amount'],
                'created_at' => $order['created_at'],
            ],
            'payment' => $payment ? [
                'id' => $payment['id'],
                'provider' => $payment['provider'],
                'provider_order_code' => $payment['provider_order_code'] ?? null,
                'checkout_url' => $payment['checkout_url'] ?? null,
                'amount' => $payment['amount'],
                'status' => $payment['status'],
                'paid_at' => $payment['paid_at'] ?? null,
                'notes' => $payment['notes'] ?? null,
            ] : null,
        ]);
    }

    public function payos(Request $request, array $params): never
    {
        try {
            $result = (new PaymentService())->handlePayosWebhook($request->body());
            (new AuditService())->recordSystem('payos_webhook', 'payment', isset($result['order']['id']) ? (string) $result['order']['id'] : null, 'PayOS webhook đã được xử lý.', $result);
            Response::success($result, 'Webhook PayOS đã được xử lý.');
        } catch (PDOException $exception) {
            error_log('PayOS webhook database error: ' . $exception->getMessage());
            (new AuditService())->recordSystem('payos_webhook_error', 'payment', null, 'PayOS webhook gặp lỗi máy chủ.', []);
            Response::error('Không thể xử lý webhook lúc này.', 500);
        } catch (RuntimeException $exception) {
            (new AuditService())->recordSystem('payos_webhook_failed', 'payment', null, 'PayOS webhook bị từ chối.', [
                'error' => $exception->getMessage(),
            ]);
            Response::error('Webhook PayOS không hợp lệ.', 400);
        } catch (Throwable $exception) {
            error_log('PayOS webhook internal error: ' . $exception->getMessage());
            (new AuditService())->recordSystem('payos_webhook_error', 'payment', null, 'PayOS webhook gặp lỗi máy chủ.', []);
            Response::error('Không thể xử lý webhook lúc này.', 500);
        }
    }
}
