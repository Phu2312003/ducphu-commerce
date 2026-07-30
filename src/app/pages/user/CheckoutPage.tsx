import { useMemo, useRef, useState } from 'react'
import { Link } from 'react-router'
import type { Order, Payment } from '../../../types'
import { useCart } from '../../../contexts/CartContext'
import { useAuth } from '../../../contexts/AuthContext'
import { accountService } from '../../services/account'
import { ApiError } from '../../lib/api'
import { PaymentInstructions } from '../../components/user/PaymentInstructions'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { formatCurrency } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

type PaymentMethod = 'bank_qr' | 'cod' | 'payos'
const PAYOS_ENABLED = import.meta.env.VITE_PAYOS_ENABLED === 'true'
const PAYOS_ATTEMPT_STORAGE_KEY = 'shoppe-pay-os-checkout-attempt'

function createCheckoutToken(): string {
  if (!globalThis.crypto?.getRandomValues) {
    throw new Error('Trình duyệt không hỗ trợ tạo mã bảo vệ thanh toán an toàn.')
  }

  const bytes = new Uint8Array(32)
  globalThis.crypto.getRandomValues(bytes)
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')
}

function loadCheckoutAttempt(fingerprint: string): { fingerprint: string; token: string } | null {
  try {
    const value = globalThis.sessionStorage?.getItem(PAYOS_ATTEMPT_STORAGE_KEY)
    const parsed = value ? (JSON.parse(value) as { fingerprint?: unknown; token?: unknown }) : null

    if (
      parsed?.fingerprint === fingerprint &&
      typeof parsed.token === 'string' &&
      /^[a-f0-9]{64}$/.test(parsed.token)
    ) {
      return { fingerprint, token: parsed.token }
    }
  } catch {
    // Session storage is optional; the in-memory token still protects normal retries.
  }

  return null
}

function saveCheckoutAttempt(attempt: { fingerprint: string; token: string } | null): void {
  try {
    if (attempt) {
      globalThis.sessionStorage?.setItem(PAYOS_ATTEMPT_STORAGE_KEY, JSON.stringify(attempt))
    } else {
      globalThis.sessionStorage?.removeItem(PAYOS_ATTEMPT_STORAGE_KEY)
    }
  } catch {
    // Some privacy modes disable storage; checkout can continue safely in this tab.
  }
}

export function CheckoutPage() {
  const { items, total, clearCart } = useCart()
  const { user } = useAuth()
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>(
    PAYOS_ENABLED ? 'payos' : 'bank_qr'
  )
  const [result, setResult] = useState<{ order: Order; payment: Payment | null } | null>(null)
  const checkoutAttemptRef = useRef<{ fingerprint: string; token: string } | null>(null)
  const [formData, setFormData] = useState({
    customer_name: user?.full_name || '',
    customer_email: user?.email || '',
    customer_phone: user?.phone || '',
    shipping_address: '',
    shipping_city: '',
    shipping_district: '',
    shipping_ward: '',
    notes: '',
  })

  const payloadItems = useMemo(
    () =>
      items.map((item) => ({
        product_id: item.product.id,
        quantity: item.quantity,
      })),
    [items]
  )

  if (items.length === 0 && !result) {
    return (
      <div className="rounded-[2rem] bg-white p-16 text-center shadow-sm">
        <h1 className="text-3xl font-bold text-slate-900">Giỏ hàng của bạn đang trống</h1>
        <p className="mt-3 text-slate-500">
          Vui lòng thêm sản phẩm trước khi tiến hành thanh toán.
        </p>
        <Link
          to="/products"
          className="mt-8 inline-flex rounded-2xl bg-blue-600 px-6 py-3 font-semibold text-white hover:bg-blue-700"
        >
          Xem sản phẩm
        </Link>
      </div>
    )
  }

  const submitOrder = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')

    try {
      const fingerprint = JSON.stringify({
        userId: user?.id ?? null,
        formData,
        items: payloadItems,
        paymentMethod,
      })
      let checkoutToken: string | undefined

      if (paymentMethod === 'payos') {
        if (checkoutAttemptRef.current?.fingerprint !== fingerprint) {
          checkoutAttemptRef.current = loadCheckoutAttempt(fingerprint) ?? {
            fingerprint,
            token: createCheckoutToken(),
          }
          saveCheckoutAttempt(checkoutAttemptRef.current)
        }

        checkoutToken = checkoutAttemptRef.current.token
      }

      const response = await accountService.createOrder(
        {
          ...formData,
          items: payloadItems,
          payment_method: paymentMethod,
        },
        checkoutToken
      )

      if (paymentMethod === 'payos') {
        saveCheckoutAttempt(null)
        checkoutAttemptRef.current = null
      }

      try {
        await clearCart()
      } catch {
        // The order already exists, so cart cleanup must not turn success into a retryable failure.
      }

      setResult({
        order: response.order,
        payment: response.payment || response.order.payment || null,
      })
    } catch (err) {
      if (err instanceof ApiError && err.status === 410) {
        checkoutAttemptRef.current = null
        saveCheckoutAttempt(null)
      }

      setError(getErrorMessage(err, 'Đặt hàng thất bại.'))
    } finally {
      setLoading(false)
    }
  }

  if (result) {
    return (
      <div className="space-y-6">
        <div className="rounded-[2rem] bg-white p-8 shadow-sm">
          <p className="text-sm font-semibold uppercase tracking-[0.2em] text-green-600">
            Đặt hàng thành công
          </p>
          <h1 className="mt-3 text-3xl font-bold text-slate-900">
            Mã đơn hàng #{result.order.order_number}
          </h1>
          <p className="mt-3 text-sm leading-7 text-slate-600">
            Đơn hàng đã được tạo.{' '}
            {paymentMethod === 'bank_qr'
              ? 'Vui lòng quét mã QR bên dưới để chuyển khoản đúng số tiền và nội dung đơn hàng.'
              : paymentMethod === 'payos'
                ? 'Vui lòng mở link PayOS để thanh toán online. Khi thanh toán thành công, hệ thống sẽ tự xác nhận đơn.'
                : 'Bạn có thể thanh toán khi nhận hàng (COD).'}
          </p>
        </div>

        <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
          <div className="rounded-[2rem] bg-white p-8 shadow-sm">
            <h2 className="text-2xl font-bold text-slate-900">Thông tin đơn hàng</h2>
            <div className="mt-6 grid gap-4 sm:grid-cols-2">
              <div>
                <p className="text-sm text-slate-500">Khách hàng</p>
                <p className="font-semibold text-slate-900">{result.order.customer_name}</p>
                <p className="text-sm text-slate-600">{result.order.customer_phone}</p>
              </div>
              <div>
                <p className="text-sm text-slate-500">Giao tới</p>
                <p className="font-semibold text-slate-900">
                  {result.order.shipping_address}
                  {result.order.shipping_district ? `, ${result.order.shipping_district}` : ''}
                  {result.order.shipping_city ? `, ${result.order.shipping_city}` : ''}
                </p>
              </div>
            </div>

            <div className="mt-6 rounded-2xl bg-slate-50 p-5">
              <div className="flex items-center justify-between text-lg font-bold text-slate-900">
                <span>Tổng thanh toán</span>
                <span className="text-red-600">{formatCurrency(result.order.total_amount)}</span>
              </div>
              <p className="mt-2 text-sm text-slate-500">
                Trạng thái đơn hàng: {result.order.status}
              </p>
              <p className="text-sm text-slate-500">
                Trạng thái thanh toán: {result.order.payment_status}
              </p>
            </div>
          </div>

          <aside className="rounded-[2rem] bg-white p-6 shadow-sm">
            <PaymentInstructions order={result.order} payment={result.payment} compact />

            <div className="mt-6 grid gap-3">
              {paymentMethod === 'payos' &&
                result.payment?.provider_order_code &&
                result.payment?.status_token && (
                  <Link
                    to={`/payment-result?orderCode=${encodeURIComponent(result.payment.provider_order_code)}&token=${encodeURIComponent(result.payment.status_token)}`}
                    className="flex items-center justify-center rounded-2xl bg-emerald-600 px-4 py-3 font-semibold text-white hover:bg-emerald-700"
                  >
                    Theo dõi thanh toán PayOS
                  </Link>
                )}
              {user && (
                <Link
                  to="/orders"
                  className="flex items-center justify-center rounded-2xl bg-blue-600 px-4 py-3 font-semibold text-white hover:bg-blue-700"
                >
                  Xem lịch sử đơn hàng
                </Link>
              )}
              <Link
                to="/products"
                className="flex items-center justify-center rounded-2xl border border-slate-200 px-4 py-3 font-semibold text-slate-700 hover:bg-slate-50"
              >
                Tiếp tục mua sắm
              </Link>
            </div>
          </aside>
        </div>
      </div>
    )
  }

  return (
    <form onSubmit={submitOrder} className="grid gap-8 lg:grid-cols-[1fr_360px]">
      <div className="space-y-6">
        <div className="rounded-[2rem] bg-white p-8 shadow-sm">
          <h1 className="text-3xl font-bold text-slate-900">Thông tin thanh toán</h1>
          <div className="mt-6 grid gap-4 md:grid-cols-2">
            <Input
              label="Họ và tên *"
              value={formData.customer_name}
              onChange={(event) => setFormData({ ...formData, customer_name: event.target.value })}
              required
            />
            <Input
              label="Số điện thoại *"
              value={formData.customer_phone}
              onChange={(event) => setFormData({ ...formData, customer_phone: event.target.value })}
              required
            />
            <div className="md:col-span-2">
              <Input
                label="Email"
                type="email"
                value={formData.customer_email}
                onChange={(event) =>
                  setFormData({ ...formData, customer_email: event.target.value })
                }
              />
            </div>
            <div className="md:col-span-2">
              <Input
                label="Địa chỉ giao hàng *"
                value={formData.shipping_address}
                onChange={(event) =>
                  setFormData({ ...formData, shipping_address: event.target.value })
                }
                required
              />
            </div>
            <Input
              label="Quận/Huyện"
              value={formData.shipping_district}
              onChange={(event) =>
                setFormData({ ...formData, shipping_district: event.target.value })
              }
            />
            <Input
              label="Tỉnh/Thành phố"
              value={formData.shipping_city}
              onChange={(event) => setFormData({ ...formData, shipping_city: event.target.value })}
            />
            <Input
              label="Phường/Xã"
              value={formData.shipping_ward}
              onChange={(event) => setFormData({ ...formData, shipping_ward: event.target.value })}
            />
            <div className="md:col-span-2">
              <label className="mb-2 block text-sm font-medium text-slate-700">Ghi chú</label>
              <textarea
                value={formData.notes}
                onChange={(event) => setFormData({ ...formData, notes: event.target.value })}
                rows={4}
                className="w-full rounded-2xl border border-slate-200 px-4 py-3 outline-none focus:border-blue-500"
              />
            </div>
          </div>
        </div>

        <div className="rounded-[2rem] bg-white p-8 shadow-sm">
          <h2 className="text-2xl font-bold text-slate-900">Phương thức thanh toán</h2>
          <div className="mt-5 grid gap-4">
            {PAYOS_ENABLED && (
              <label
                className={`rounded-2xl border p-5 ${paymentMethod === 'payos' ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200'}`}
              >
                <input
                  type="radio"
                  className="mr-3"
                  checked={paymentMethod === 'payos'}
                  onChange={() => setPaymentMethod('payos')}
                />
                <span className="font-semibold text-slate-900">QR tự động xác nhận qua PayOS</span>
                <p className="mt-2 text-sm text-slate-500">
                  Khách quét QR trên trang PayOS; webhook đã xác thực sẽ tự cập nhật đơn sang trạng
                  thái đã thanh toán.
                </p>
              </label>
            )}
            <label
              className={`rounded-2xl border p-5 ${paymentMethod === 'bank_qr' ? 'border-blue-500 bg-blue-50' : 'border-slate-200'}`}
            >
              <input
                type="radio"
                className="mr-3"
                checked={paymentMethod === 'bank_qr'}
                onChange={() => setPaymentMethod('bank_qr')}
              />
              <span className="font-semibold text-slate-900">
                Chuyển khoản QR xác nhận thủ công
              </span>
              <p className="mt-2 text-sm text-slate-500">
                Dùng QR ngân hàng trực tiếp; Admin cần tự đối soát và xác nhận thanh toán.
              </p>
            </label>
            <label
              className={`rounded-2xl border p-5 ${paymentMethod === 'cod' ? 'border-blue-500 bg-blue-50' : 'border-slate-200'}`}
            >
              <input
                type="radio"
                className="mr-3"
                checked={paymentMethod === 'cod'}
                onChange={() => setPaymentMethod('cod')}
              />
              <span className="font-semibold text-slate-900">Thanh toán khi nhận hàng (COD)</span>
            </label>
          </div>
        </div>
      </div>

      <aside className="rounded-[2rem] bg-white p-6 shadow-sm lg:sticky lg:top-24 lg:h-fit">
        <h2 className="text-xl font-bold text-slate-900">Đơn hàng của bạn</h2>
        <div className="mt-5 space-y-4">
          {items.map((item) => (
            <div key={item.product.id} className="flex items-start justify-between gap-3 text-sm">
              <div className="flex-1">
                <p className="font-semibold text-slate-900">{item.product.name}</p>
                <p className="text-slate-500">x{item.quantity}</p>
              </div>
              <span className="font-semibold text-slate-900">
                {formatCurrency(item.subtotal ?? item.product.price * item.quantity)}
              </span>
            </div>
          ))}
        </div>

        <div className="mt-6 space-y-3 border-t border-slate-200 pt-4 text-sm">
          <div className="flex justify-between">
            <span>Tạm tính</span>
            <span>{formatCurrency(total)}</span>
          </div>
          <div className="flex justify-between">
            <span>Phí vận chuyển</span>
            <span>Miễn phí</span>
          </div>
          <div className="flex justify-between text-lg font-bold text-slate-900">
            <span>Tổng thanh toán</span>
            <span className="text-red-600">{formatCurrency(total)}</span>
          </div>
        </div>

        {error && (
          <div className="mt-4 rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>
        )}

        <Button type="submit" size="lg" className="mt-6 w-full" disabled={loading}>
          {loading ? 'Đang tạo đơn hàng...' : 'Xác nhận đặt hàng'}
        </Button>
      </aside>
    </form>
  )
}
