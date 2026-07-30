import { useEffect, useState } from 'react'
import { ChevronDown, ChevronUp, Package } from 'lucide-react'
import type { Order } from '../../../types'
import { accountService } from '../../services/account'
import { PaymentInstructions } from '../../components/user/PaymentInstructions'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatCurrency, formatDateTime, statusColor, statusLabel } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function OrdersPage() {
  const [orders, setOrders] = useState<Order[]>([])
  const [orderDetails, setOrderDetails] = useState<Record<string, Order>>({})
  const [expandedOrderId, setExpandedOrderId] = useState<string | null>(null)
  const [detailLoading, setDetailLoading] = useState<string | null>(null)
  const [detailError, setDetailError] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const loadOrders = async () => {
      setLoading(true)
      try {
        const response = await accountService.orders()
        setOrders(response.items)
        setError('')
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải lịch sử đơn hàng.'))
      } finally {
        setLoading(false)
      }
    }

    void loadOrders()
  }, [])

  const toggleOrder = async (orderId: string) => {
    if (expandedOrderId === orderId) {
      setExpandedOrderId(null)
      return
    }

    setExpandedOrderId(orderId)
    setDetailError('')

    if (orderDetails[orderId]) {
      return
    }

    setDetailLoading(orderId)
    try {
      const response = await accountService.order(orderId)
      setOrderDetails((prev) => ({ ...prev, [orderId]: response.order }))
    } catch (err) {
      setDetailError(getErrorMessage(err, 'Không thể tải chi tiết thanh toán.'))
    } finally {
      setDetailLoading(null)
    }
  }

  if (loading) {
    return <PageLoader />
  }

  if (error) {
    return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>
  }

  if (orders.length === 0) {
    return (
      <div className="rounded-[2rem] bg-white p-16 text-center shadow-sm">
        <Package className="mx-auto mb-4 h-24 w-24 text-slate-300" />
        <h1 className="text-3xl font-bold text-slate-900">Chưa có đơn hàng nào</h1>
        <p className="mt-3 text-slate-500">
          Đơn hàng của bạn sẽ xuất hiện tại đây ngay sau khi checkout thành công.
        </p>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <h1 className="text-3xl font-bold text-slate-900">Lịch sử đơn hàng</h1>
      {orders.map((order) => {
        const isExpanded = expandedOrderId === order.id
        const detail = orderDetails[order.id]

        return (
          <div key={order.id} className="rounded-[2rem] bg-white p-6 shadow-sm">
            <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
              <div>
                <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
                  #{order.order_number}
                </p>
                <h2 className="mt-2 text-xl font-bold text-slate-900">{order.customer_name}</h2>
                <p className="text-sm text-slate-500">{formatDateTime(order.created_at)}</p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <span
                  className={`rounded-full px-3 py-1 text-sm font-semibold ${statusColor(order.status)}`}
                >
                  {statusLabel(order.status)}
                </span>
                <span
                  className={`rounded-full px-3 py-1 text-sm font-semibold ${statusColor(order.payment_status)}`}
                >
                  {statusLabel(order.payment_status)}
                </span>
                <button
                  type="button"
                  onClick={() => void toggleOrder(order.id)}
                  className="inline-flex items-center gap-2 rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                  Thanh toán / chi tiết
                  {isExpanded ? (
                    <ChevronUp className="h-4 w-4" />
                  ) : (
                    <ChevronDown className="h-4 w-4" />
                  )}
                </button>
              </div>
            </div>

            <div className="mt-6 grid gap-4 border-t border-slate-100 pt-4 text-sm text-slate-600 md:grid-cols-2">
              <div>
                <p className="font-semibold text-slate-900">Giao đến</p>
                <p>{order.shipping_address}</p>
                <p>
                  {order.shipping_district} {order.shipping_city}
                </p>
              </div>
              <div>
                <p className="font-semibold text-slate-900">Liên hệ</p>
                <p>{order.customer_phone}</p>
                <p>{order.customer_email}</p>
              </div>
            </div>

            <div className="mt-6 flex items-center justify-between border-t border-slate-100 pt-4">
              <span className="text-sm text-slate-500">Tổng thanh toán</span>
              <span className="text-2xl font-bold text-red-600">
                {formatCurrency(order.total_amount)}
              </span>
            </div>

            {isExpanded && (
              <div className="mt-6 border-t border-slate-100 pt-6">
                {detailLoading === order.id && (
                  <div className="rounded-2xl bg-slate-50 p-6 text-sm text-slate-500">
                    Đang tải chi tiết thanh toán...
                  </div>
                )}

                {detailError && !detail && (
                  <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">
                    {detailError}
                  </div>
                )}

                {detail && (
                  <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(320px,420px)]">
                    <div>
                      <h3 className="text-lg font-bold text-slate-900">Sản phẩm trong đơn</h3>
                      <div className="mt-4 space-y-3">
                        {detail.order_items && detail.order_items.length > 0 ? (
                          detail.order_items.map((item) => (
                            <div
                              key={item.id}
                              className="flex items-center justify-between gap-4 rounded-2xl bg-slate-50 px-4 py-3 text-sm"
                            >
                              <div className="min-w-0">
                                <p className="truncate font-semibold text-slate-900">
                                  {item.product_name}
                                </p>
                                <p className="text-slate-500">Số lượng: {item.quantity}</p>
                              </div>
                              <p className="shrink-0 font-semibold text-slate-900">
                                {formatCurrency(item.subtotal)}
                              </p>
                            </div>
                          ))
                        ) : (
                          <div className="rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">
                            Chưa có chi tiết sản phẩm.
                          </div>
                        )}
                      </div>
                    </div>

                    <aside className="rounded-2xl border border-slate-100 p-5">
                      <PaymentInstructions order={detail} payment={detail.payment} compact />
                    </aside>
                  </div>
                )}
              </div>
            )}
          </div>
        )
      })}
    </div>
  )
}
