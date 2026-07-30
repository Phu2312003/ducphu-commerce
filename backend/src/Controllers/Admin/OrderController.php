<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\OrderRepository;
use App\Services\AuditService;
use App\Services\PaymentService;
use RuntimeException;

final class OrderController extends Controller
{
    public function index(Request $request, array $params): never
    {
        Response::success(['items' => (new OrderRepository())->list(['status' => $request->query('status')])]);
    }

    public function show(Request $request, array $params): never
    {
        $order = (new OrderRepository())->findById((int) $params['id']);

        if (!$order) {
            Response::error('Không tìm thấy đơn hàng.', 404);
        }

        Response::success(['order' => $order]);
    }

    public function updateStatus(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'status' => ['required', 'in:pending,confirmed,shipping,completed,cancelled'],
        ]);

        try {
            $orderId = (int) $params['id'];
            $orders = new OrderRepository();
            $current = $orders->findById($orderId);

            if (!$current) {
                throw new RuntimeException('Không tìm thấy đơn hàng.');
            }

            if ((string) $data['status'] === 'cancelled'
                && (string) ($current['status'] ?? '') !== 'cancelled'
                && ($current['payment']['provider'] ?? '') === 'payos') {
                $order = $this->cancelPendingPayosLink($current);
            } else {
                $order = $orders->updateStatus($orderId, (string) $data['status']);
            }
            (new AuditService())->record($request, 'update_status', 'order', (string) $params['id'], 'Admin cập nhật trạng thái đơn hàng.', [
                'status' => $data['status'],
            ]);
            Response::success(['order' => $order], 'Cập nhật trạng thái đơn hàng thành công.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function updatePayment(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'status' => ['required', 'in:pending,paid,failed,refunded'],
        ]);

        $orders = new OrderRepository();
        $order = $orders->findById((int) $params['id']);

        if (!$order) {
            Response::error('Không tìm thấy đơn hàng.', 404);
        }

        $existingPayment = $order['payment'] ?? null;
        $paymentStatus = (string) $data['status'];
        $notes = trim((string) $request->body('notes', ''));

        if (($existingPayment['provider'] ?? '') === 'payos'
            && $paymentStatus !== (string) ($existingPayment['status'] ?? 'pending')
            && $paymentStatus !== 'refunded') {
            Response::error('Thanh toán PayOS phải được cập nhật bằng webhook hoặc nút Đồng bộ PayOS.', 422);
        }

        if ($paymentStatus === 'refunded' && $notes === '') {
            Response::error('Vui lòng nhập mã tham chiếu hoặc bằng chứng đã hoàn tiền bên ngoài.', 422);
        }

        $paidAt = in_array($paymentStatus, ['paid', 'refunded'], true)
            ? ($existingPayment['paid_at'] ?? ($paymentStatus === 'paid' ? now() : null))
            : null;

        $outcome = $orders->applyPaymentOutcome((int) $order['id'], [
            'provider' => $existingPayment['provider'] ?? 'vietqr',
            'provider_reference' => $existingPayment['provider_reference'] ?? $order['order_number'],
            'provider_order_code' => $existingPayment['provider_order_code'] ?? null,
            'checkout_url' => $existingPayment['checkout_url'] ?? null,
            'bank_code' => $existingPayment['bank_code'] ?? null,
            'bank_account_number' => $existingPayment['bank_account_number'] ?? null,
            'bank_account_name' => $existingPayment['bank_account_name'] ?? null,
            'qr_payload' => $existingPayment['qr_payload'] ?? null,
            'qr_image_url' => $existingPayment['qr_image_url'] ?? null,
            'amount' => $existingPayment['amount'] ?? $order['total_amount'],
            'status' => $paymentStatus,
            'paid_at' => $paidAt,
            'confirmed_by' => (int) ($this->authUser($request)['id'] ?? 0),
            'notes' => $notes !== '' ? $notes : null,
        ], $paymentStatus);
        $updatedOrder = $outcome['order'];

        (new AuditService())->record($request, 'update_payment', 'order', (string) $params['id'], 'Admin cập nhật thanh toán đơn hàng.', [
            'payment_status' => $paymentStatus,
        ]);

        Response::success(['order' => $updatedOrder], 'Cập nhật thanh toán thành công.');
    }

    public function syncPayos(Request $request, array $params): never
    {
        try {
            $result = (new PaymentService())->syncPayosPayment((int) $params['id']);
            (new AuditService())->record($request, 'sync_payos', 'order', (string) $params['id'], 'Admin đồng bộ trạng thái PayOS.', [
                'payos_status' => $result['payos_status'] ?? null,
                'payment_status' => $result['order']['payment_status'] ?? null,
            ]);

            Response::success($result, 'Đã đồng bộ trạng thái PayOS.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function forceClosePayos(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'confirmation' => ['required'],
            'reason' => ['required', 'min:10'],
        ]);
        $orderId = (int) $params['id'];
        $orders = new OrderRepository();
        $order = $orders->findById($orderId);

        if (!$order) {
            Response::error('Không tìm thấy đơn hàng.', 404);
        }

        if (!hash_equals((string) $order['order_number'], trim((string) $data['confirmation']))) {
            Response::error('Mã đơn xác nhận không khớp.', 422);
        }

        try {
            $admin = $this->authUser($request);
            $updatedOrder = $orders->forceCloseUnresolvedPayosOrder(
                $orderId,
                (string) $data['reason'],
                isset($admin['id']) ? (int) $admin['id'] : null
            );
            (new AuditService())->record($request, 'force_close_payos', 'order', (string) $orderId, 'Admin đóng cưỡng bức đơn PayOS sau khi đối chiếu bên ngoài.', [
                'order_number' => $order['order_number'],
                'reason' => (string) $data['reason'],
            ]);

            Response::success([
                'order' => $updatedOrder,
            ], 'Đã đóng đơn PayOS, đánh dấu thất bại và hoàn lại tồn kho.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function destroy(Request $request, array $params): never
    {
        try {
            $orderId = (int) $params['id'];
            $orders = new OrderRepository();
            $current = $orders->findById($orderId);

            if (!$current) {
                throw new RuntimeException('Không tìm thấy đơn hàng.');
            }

            if (($current['payment']['provider'] ?? '') === 'payos') {
                if ((string) ($current['status'] ?? '') !== 'cancelled') {
                    $current = $this->cancelPendingPayosLink($current);
                }

                (new AuditService())->record($request, 'cancel_retain', 'order', (string) $params['id'], 'Admin hủy link PayOS và lưu đơn để đối soát.', [
                    'order_number' => $current['order_number'] ?? null,
                ]);
                Response::success([
                    'deleted' => false,
                    'retained' => true,
                    'order' => $current,
                ], 'Đã hủy đơn và link PayOS. Đơn được lưu lại để đối soát thanh toán.');
            }

            $deleted = $orders->deleteIfAllowed($orderId);
            (new AuditService())->record($request, 'delete', 'order', (string) $params['id'], 'Admin xóa đơn hàng chưa thanh toán.', [
                'order_number' => $deleted['order_number'] ?? null,
            ]);
            Response::success(['deleted' => true, 'order' => $deleted], 'Đã xóa đơn hàng và hoàn lại tồn kho.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function cancelPendingPayosLink(array $order): array
    {
        $payment = $order['payment'] ?? null;

        if (!is_array($payment) || ($payment['provider'] ?? '') !== 'payos') {
            return $order;
        }

        if (in_array((string) ($payment['status'] ?? 'pending'), ['paid', 'refunded'], true)) {
            throw new RuntimeException('Không thể hủy đơn vì giao dịch PayOS đã thanh toán hoặc hoàn tiền.');
        }

        $result = (new PaymentService())->cancelPayosPayment(
            (int) $order['id'],
            'Đơn hàng được quản trị viên hủy'
        );

        if (($result['payment']['status'] ?? 'pending') === 'paid') {
            throw new RuntimeException('PayOS đã ghi nhận thanh toán; đơn hàng không được hủy.');
        }

        return is_array($result['order'] ?? null) ? $result['order'] : $order;
    }
}
