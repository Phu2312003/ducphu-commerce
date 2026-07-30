import { useCallback, useEffect, useState } from 'react'
import { AlertTriangle, Eye, RefreshCw, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { Order } from '../../../types'
import { adminService } from '../../services/admin'
import { Modal } from '../../components/shared/Modal'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatCurrency, formatDateTime, statusColor, statusLabel } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function OrdersManagePage() {
  const [orders, setOrders] = useState<Order[]>([])
  const [selectedOrder, setSelectedOrder] = useState<Order | null>(null)
  const [statusFilter, setStatusFilter] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [syncingPayosId, setSyncingPayosId] = useState<string | null>(null)

  const loadData = useCallback(async () => {
    setLoading(true)
    try {
      const response = await adminService.orders(statusFilter || undefined)
      setOrders(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải danh sách đơn hàng.'))
    } finally {
      setLoading(false)
    }
  }, [statusFilter])

  useEffect(() => {
    void loadData()
  }, [loadData])

  const openOrder = async (id: string) => {
    try {
      const response = await adminService.order(id)
      setSelectedOrder(response.order)
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể tải chi tiết đơn hàng.'))
    }
  }

  const updateStatus = async (status: string) => {
    if (!selectedOrder) return
    try {
      const response = await adminService.updateOrderStatus(selectedOrder.id, status)
      setSelectedOrder(response.order)
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể cập nhật trạng thái đơn hàng.'))
    }
  }

  const updatePayment = async (status: string) => {
    if (!selectedOrder) return

    let notes: string | undefined

    if (status === 'refunded') {
      const reference = window.prompt(
        'Chỉ chọn sau khi bạn đã hoàn tiền thực tế bên ngoài hệ thống. Nhập mã giao dịch hoặc bằng chứng hoàn tiền:'
      )

      if (reference === null) return
      notes = reference.trim()

      if (!notes) {
        toast.error('Cần nhập mã giao dịch hoặc bằng chứng hoàn tiền.')
        return
      }
    }

    try {
      const response = await adminService.updateOrderPayment(selectedOrder.id, status, notes)
      setSelectedOrder(response.order)
      toast.success(
        status === 'refunded' ? 'Đã ghi nhận việc hoàn tiền bên ngoài.' : 'Đã cập nhật thanh toán.'
      )
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể cập nhật thanh toán đơn hàng.'))
    }
  }

  const syncPayos = async (order: Order) => {
    setSyncingPayosId(order.id)
    try {
      const response = await adminService.syncPayosOrder(order.id)
      toast.success(
        `Đã đồng bộ PayOS: ${response.payos_status || statusLabel(response.order.payment_status)}`
      )
      if (selectedOrder?.id === order.id) {
        setSelectedOrder(response.order)
      }
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể đồng bộ PayOS.'))
    } finally {
      setSyncingPayosId(null)
    }
  }

  const deleteOrder = async (order: Order) => {
    if (
      !window.confirm(
        `Hủy/xóa đơn hàng #${order.order_number}? Với PayOS, link thanh toán sẽ bị hủy và đơn được giữ lại để đối soát.`
      )
    ) {
      return
    }

    try {
      const response = await adminService.deleteOrder(order.id)

      if (response.retained) {
        toast.success('Đã hủy link PayOS, hoàn lại tồn kho và giữ đơn để đối soát.')
        if (selectedOrder?.id === order.id) {
          setSelectedOrder(response.order)
        }
      } else {
        toast.success('Đã xóa đơn hàng và hoàn lại tồn kho.')
      }

      if (!response.retained && selectedOrder?.id === order.id) {
        setSelectedOrder(null)
      }
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa đơn hàng.'))
    }
  }

  const forceClosePayos = async (order: Order) => {
    if (
      !window.confirm(
        'Chỉ tiếp tục khi dashboard PayOS cho thấy link KHÔNG TỒN TẠI hoặc đã CANCELLED/EXPIRED, đồng thời chắc chắn chưa nhận tiền. Không đóng cưỡng bức link vẫn còn PENDING.'
      )
    ) {
      return
    }

    const confirmation = window.prompt(`Nhập chính xác mã đơn ${order.order_number} để xác nhận:`)
    if (confirmation === null) return

    const reason = window.prompt('Nhập lý do/ghi chú đối soát (ít nhất 10 ký tự):')
    if (reason === null) return

    try {
      const response = await adminService.forceClosePayosOrder(
        order.id,
        confirmation.trim(),
        reason.trim()
      )
      setSelectedOrder(response.order)
      toast.success('Đã đóng đơn PayOS và hoàn lại tồn kho sau đối soát.')
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể đóng cưỡng bức đơn PayOS.'))
    }
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Danh sách đơn hàng</h2>
        <select
          value={statusFilter}
          onChange={(event) => setStatusFilter(event.target.value)}
          className="rounded-xl border border-slate-200 px-4 py-2"
        >
          <option value="">Tất cả trạng thái</option>
          <option value="pending">Chờ xác nhận</option>
          <option value="confirmed">Đã xác nhận</option>
          <option value="shipping">Đang giao</option>
          <option value="completed">Hoàn thành</option>
          <option value="cancelled">Đã hủy</option>
        </select>
      </div>

      <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="min-w-[1120px] w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-500">
              <tr>
                <th className="px-5 py-4 whitespace-nowrap">Mã đơn</th>
                <th className="px-5 py-4 whitespace-nowrap">Khách hàng</th>
                <th className="px-5 py-4 whitespace-nowrap">SĐT</th>
                <th className="px-5 py-4 whitespace-nowrap">Tổng tiền</th>
                <th className="px-5 py-4 whitespace-nowrap">Trạng thái</th>
                <th className="px-5 py-4 whitespace-nowrap">Thanh toán</th>
                <th className="px-5 py-4 whitespace-nowrap">Ngày tạo</th>
                <th className="px-5 py-4 text-right whitespace-nowrap">Thao tác</th>
              </tr>
            </thead>
            <tbody>
              {orders.map((order) => (
                <tr key={order.id} className="border-t border-slate-100">
                  <td className="px-5 py-4 font-semibold whitespace-nowrap text-slate-900">
                    #{order.order_number}
                  </td>
                  <td className="px-5 py-4 whitespace-nowrap">{order.customer_name}</td>
                  <td className="px-5 py-4 whitespace-nowrap">{order.customer_phone}</td>
                  <td className="px-5 py-4 font-semibold whitespace-nowrap text-red-600">
                    {formatCurrency(order.total_amount)}
                  </td>
                  <td className="px-5 py-4">
                    <span
                      className={`inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${statusColor(order.status)}`}
                    >
                      {statusLabel(order.status)}
                    </span>
                  </td>
                  <td className="px-5 py-4">
                    <span
                      className={`inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${statusColor(order.payment_status)}`}
                    >
                      {statusLabel(order.payment_status)}
                    </span>
                  </td>
                  <td className="px-5 py-4 whitespace-nowrap">
                    {formatDateTime(order.created_at)}
                  </td>
                  <td className="px-5 py-4">
                    <div className="flex justify-end gap-2">
                      {order.payment?.provider === 'payos' && (
                        <button
                          type="button"
                          onClick={() => void syncPayos(order)}
                          disabled={syncingPayosId === order.id}
                          className="rounded-xl p-2 text-emerald-600 hover:bg-emerald-50 disabled:opacity-60"
                          aria-label="Đồng bộ PayOS"
                          title="Đồng bộ PayOS"
                        >
                          <RefreshCw
                            className={`h-4 w-4 ${syncingPayosId === order.id ? 'animate-spin' : ''}`}
                          />
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => void openOrder(order.id)}
                        className="rounded-xl p-2 text-blue-600 hover:bg-blue-50"
                      >
                        <Eye className="h-4 w-4" />
                      </button>
                      <button
                        type="button"
                        onClick={() => void deleteOrder(order)}
                        className="rounded-xl p-2 text-red-600 hover:bg-red-50"
                        aria-label="Xóa đơn hàng"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <Modal
        isOpen={!!selectedOrder}
        onClose={() => setSelectedOrder(null)}
        title={selectedOrder ? `Đơn hàng #${selectedOrder.order_number}` : ''}
        maxWidth="2xl"
      >
        {selectedOrder && (
          <div className="space-y-6">
            <div className="grid gap-4 md:grid-cols-2">
              <div className="rounded-2xl bg-slate-50 p-4">
                <p className="text-sm text-slate-500">Khách hàng</p>
                <p className="mt-1 font-semibold text-slate-900">{selectedOrder.customer_name}</p>
                <p className="text-sm text-slate-600">{selectedOrder.customer_phone}</p>
                <p className="text-sm text-slate-600">{selectedOrder.customer_email}</p>
              </div>
              <div className="rounded-2xl bg-slate-50 p-4">
                <p className="text-sm text-slate-500">Giao tới</p>
                <p className="mt-1 font-semibold text-slate-900">
                  {selectedOrder.shipping_address}
                </p>
                <p className="text-sm text-slate-600">
                  {selectedOrder.shipping_district} {selectedOrder.shipping_city}
                </p>
              </div>
            </div>

            <div className="space-y-3">
              {selectedOrder.order_items?.map((item) => (
                <div
                  key={item.id}
                  className="flex items-center justify-between rounded-2xl border border-slate-100 px-4 py-3 text-sm"
                >
                  <div>
                    <p className="font-semibold text-slate-900">{item.product_name}</p>
                    <p className="text-slate-500">Số lượng: {item.quantity}</p>
                  </div>
                  <p className="font-semibold text-slate-900">{formatCurrency(item.subtotal)}</p>
                </div>
              ))}
            </div>

            <div className="grid gap-4 md:grid-cols-2">
              <div>
                <p className="mb-3 text-sm font-semibold uppercase tracking-[0.2em] text-slate-500">
                  Trạng thái đơn hàng
                </p>
                <div className="flex flex-wrap gap-2">
                  {['pending', 'confirmed', 'shipping', 'completed', 'cancelled'].map((status) => (
                    <button
                      key={status}
                      type="button"
                      onClick={() => void updateStatus(status)}
                      className={`rounded-full px-4 py-2 text-sm font-semibold ${selectedOrder.status === status ? statusColor(status) : 'bg-slate-100 text-slate-600'}`}
                    >
                      {statusLabel(status)}
                    </button>
                  ))}
                </div>
              </div>
              <div>
                <p className="mb-3 text-sm font-semibold uppercase tracking-[0.2em] text-slate-500">
                  Thanh toán
                </p>
                <div className="flex flex-wrap gap-2">
                  {(selectedOrder.payment?.provider === 'payos'
                    ? ['refunded']
                    : ['pending', 'paid', 'failed', 'refunded']
                  ).map((status) => (
                    <button
                      key={status}
                      type="button"
                      onClick={() => void updatePayment(status)}
                      className={`rounded-full px-4 py-2 text-sm font-semibold ${selectedOrder.payment_status === status ? statusColor(status) : 'bg-slate-100 text-slate-600'}`}
                    >
                      {status === 'refunded' ? 'Ghi nhận đã hoàn bên ngoài' : statusLabel(status)}
                    </button>
                  ))}
                </div>
                {selectedOrder.payment?.provider === 'payos' && (
                  <p className="mt-2 text-xs leading-5 text-amber-700">
                    Trạng thái PayOS được xác nhận bằng webhook/đồng bộ. Nút hoàn tiền chỉ ghi nhận
                    sau khi bạn đã chuyển trả tiền thực tế.
                  </p>
                )}
              </div>
            </div>

            <div className="rounded-2xl bg-blue-50 p-4">
              <p className="text-sm text-slate-600">Tổng thanh toán</p>
              <p className="text-3xl font-black text-red-600">
                {formatCurrency(selectedOrder.total_amount)}
              </p>
              {selectedOrder.payment?.qr_image_url && (
                <img
                  src={selectedOrder.payment.qr_image_url}
                  alt="QR payment"
                  className="mt-4 w-48 rounded-2xl border border-blue-100"
                />
              )}
              {selectedOrder.payment?.checkout_url && (
                <a
                  href={selectedOrder.payment.checkout_url}
                  target="_blank"
                  rel="noreferrer"
                  className="mt-4 inline-flex rounded-2xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                >
                  Mở link PayOS
                </a>
              )}
              {selectedOrder.payment?.provider === 'payos' && (
                <button
                  type="button"
                  onClick={() => void syncPayos(selectedOrder)}
                  disabled={syncingPayosId === selectedOrder.id}
                  className="ml-3 mt-4 inline-flex items-center gap-2 rounded-2xl border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-60"
                >
                  <RefreshCw
                    className={`h-4 w-4 ${syncingPayosId === selectedOrder.id ? 'animate-spin' : ''}`}
                  />
                  Đồng bộ PayOS
                </button>
              )}
              {selectedOrder.payment?.provider === 'payos' &&
                selectedOrder.status === 'pending' &&
                ['pending', 'failed'].includes(selectedOrder.payment_status) && (
                  <button
                    type="button"
                    onClick={() => void forceClosePayos(selectedOrder)}
                    className="ml-3 mt-4 inline-flex items-center gap-2 rounded-2xl border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-50"
                  >
                    <AlertTriangle className="h-4 w-4" />
                    Đóng sau khi đối chiếu PayOS
                  </button>
                )}
            </div>

            <div className="flex justify-end">
              <button
                type="button"
                onClick={() => void deleteOrder(selectedOrder)}
                className="inline-flex items-center gap-2 rounded-2xl border border-red-200 px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50"
              >
                <Trash2 className="h-4 w-4" />
                Xóa đơn hàng
              </button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  )
}
