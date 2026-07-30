import { useEffect, useMemo, useState } from 'react'
import { CheckCircle2, Clock3, ExternalLink, RefreshCw, ShoppingBag, XCircle } from 'lucide-react'
import { Link, useSearchParams } from 'react-router'
import type { Payment } from '../../../types'
import { accountService, type PublicPaymentResultOrder } from '../../services/account'
import { formatCurrency, formatDateTime, statusColor, statusLabel } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

type PaymentResultState = {
  order: PublicPaymentResultOrder
  payment: Payment | null
}

type ResultKind = 'paid' | 'failed' | 'pending'

const resultContent: Record<ResultKind, { title: string; description: string; tone: string }> = {
  paid: {
    title: 'Đơn hàng đã thanh toán',
    description:
      'Hệ thống đã ghi nhận thanh toán PayOS và đang chuyển đơn sang bước xử lý tiếp theo.',
    tone: 'text-emerald-700 bg-emerald-50',
  },
  failed: {
    title: 'Thanh toán chưa hoàn tất',
    description:
      'Giao dịch PayOS đã bị hủy hoặc chưa thành công. Bạn có thể mở lại link thanh toán nếu đơn vẫn còn hiệu lực.',
    tone: 'text-red-700 bg-red-50',
  },
  pending: {
    title: 'Thanh toán đang được xác nhận',
    description:
      'Nếu bạn vừa thanh toán xong, vui lòng chờ vài giây để webhook PayOS cập nhật trạng thái đơn hàng.',
    tone: 'text-amber-700 bg-amber-50',
  },
}

function ResultIcon({ kind }: { kind: ResultKind }) {
  if (kind === 'paid') {
    return <CheckCircle2 className="h-12 w-12 text-emerald-600" />
  }

  if (kind === 'failed') {
    return <XCircle className="h-12 w-12 text-red-600" />
  }

  return <Clock3 className="h-12 w-12 text-amber-600" />
}

export function PaymentResultPage() {
  const [searchParams] = useSearchParams()
  const orderCode = useMemo(
    () => searchParams.get('orderCode') || searchParams.get('order_code') || '',
    [searchParams]
  )
  const statusToken = useMemo(() => searchParams.get('token') || '', [searchParams])
  const [result, setResult] = useState<PaymentResultState | null>(null)
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let ignore = false
    let timer: number | undefined
    let attempts = 0

    if (!orderCode || !statusToken) {
      setError('Đường dẫn kiểm tra thanh toán PayOS không hợp lệ hoặc đã thiếu mã bảo vệ.')
      setLoading(false)
      return () => {
        ignore = true
      }
    }

    const loadStatus = async (showInitialLoader = false) => {
      let terminal = false

      if (showInitialLoader) {
        setLoading(true)
      }

      try {
        const response = await accountService.payosStatus(orderCode, statusToken)
        terminal =
          ['paid', 'failed', 'refunded'].includes(response.order.payment_status) ||
          Boolean(
            response.payment && ['paid', 'failed', 'refunded'].includes(response.payment.status)
          )

        if (!ignore) {
          setResult(response)
          setError('')
        }
      } catch (err) {
        if (!ignore) {
          setError(getErrorMessage(err, 'Không thể kiểm tra trạng thái thanh toán.'))
        }
      } finally {
        if (!ignore) {
          setLoading(false)
        }
      }

      if (!ignore && !terminal && attempts < 12) {
        const delay = Math.min(5000 + attempts * 2500, 30000)
        attempts += 1
        timer = window.setTimeout(() => void loadStatus(false), delay)
      }
    }

    void loadStatus(true)

    return () => {
      ignore = true
      if (timer !== undefined) {
        window.clearTimeout(timer)
      }
    }
  }, [orderCode, statusToken])

  const refreshNow = async () => {
    if (!orderCode || !statusToken) return
    setRefreshing(true)
    try {
      const response = await accountService.payosStatus(orderCode, statusToken)
      setResult(response)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể kiểm tra trạng thái thanh toán.'))
    } finally {
      setRefreshing(false)
      setLoading(false)
    }
  }

  const isPaid = result?.order.payment_status === 'paid' || result?.payment?.status === 'paid'
  const isFailed = result?.order.payment_status === 'failed' || result?.payment?.status === 'failed'
  const kind: ResultKind = isPaid ? 'paid' : isFailed ? 'failed' : 'pending'
  const content = resultContent[kind]
  const checkoutUrl = result?.payment?.checkout_url

  if (loading) {
    return (
      <div className="rounded-[2rem] bg-white p-10 text-center shadow-sm">
        <RefreshCw className="mx-auto h-10 w-10 animate-spin text-blue-600" />
        <p className="mt-4 font-semibold text-slate-700">Đang kiểm tra trạng thái thanh toán...</p>
      </div>
    )
  }

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <section className="rounded-[2rem] bg-white p-8 shadow-sm">
        <div className="flex flex-col gap-5 sm:flex-row sm:items-start">
          <div
            className={`flex h-20 w-20 shrink-0 items-center justify-center rounded-3xl ${content.tone}`}
          >
            <ResultIcon kind={kind} />
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-semibold uppercase tracking-[0.18em] text-slate-500">
              Kết quả thanh toán PayOS
            </p>
            <h1 className="mt-3 text-3xl font-black text-slate-900">{content.title}</h1>
            <p className="mt-3 leading-7 text-slate-600">{content.description}</p>
          </div>
        </div>

        {error && (
          <div className="mt-6 rounded-2xl bg-red-50 p-4 text-sm text-red-700">{error}</div>
        )}
      </section>

      {result && (
        <section className="rounded-[2rem] bg-white p-8 shadow-sm">
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="rounded-2xl bg-slate-50 p-4">
              <p className="text-sm text-slate-500">Mã đơn hàng</p>
              <p className="mt-1 font-bold text-slate-900">#{result.order.order_number}</p>
            </div>
            <div className="rounded-2xl bg-slate-50 p-4">
              <p className="text-sm text-slate-500">Số tiền</p>
              <p className="mt-1 font-bold text-red-600">
                {formatCurrency(result.order.total_amount)}
              </p>
            </div>
            <div className="rounded-2xl bg-slate-50 p-4">
              <p className="text-sm text-slate-500">Trạng thái thanh toán</p>
              <span
                className={`mt-2 inline-flex rounded-full px-3 py-1 text-xs font-semibold ${statusColor(result.order.payment_status)}`}
              >
                {statusLabel(result.order.payment_status)}
              </span>
            </div>
            <div className="rounded-2xl bg-slate-50 p-4">
              <p className="text-sm text-slate-500">Thời gian tạo đơn</p>
              <p className="mt-1 font-semibold text-slate-900">
                {formatDateTime(result.order.created_at)}
              </p>
            </div>
          </div>
        </section>
      )}

      <div className="flex flex-col gap-3 sm:flex-row">
        <button
          type="button"
          onClick={() => void refreshNow()}
          disabled={refreshing}
          className="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-5 py-3 font-semibold text-slate-700 shadow-sm hover:bg-slate-50 disabled:opacity-60"
        >
          <RefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} />
          Kiểm tra lại
        </button>
        {checkoutUrl && kind !== 'paid' && (
          <a
            href={checkoutUrl}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-5 py-3 font-semibold text-white shadow-sm hover:bg-emerald-700"
          >
            <ExternalLink className="h-4 w-4" />
            Mở lại PayOS
          </a>
        )}
        <Link
          to="/products"
          className="inline-flex items-center justify-center gap-2 rounded-2xl bg-blue-600 px-5 py-3 font-semibold text-white shadow-sm hover:bg-blue-700"
        >
          <ShoppingBag className="h-4 w-4" />
          Tiếp tục mua sắm
        </Link>
      </div>
    </div>
  )
}
