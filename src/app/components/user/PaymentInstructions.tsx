import { useState } from 'react'
import { Banknote, Check, Copy, CreditCard, ExternalLink, QrCode, Truck } from 'lucide-react'
import type { Order, Payment } from '../../../types'
import { formatCurrency, statusColor, statusLabel } from '../../utils/format'

interface PaymentInstructionsProps {
  order: Order
  payment?: Payment | null
  compact?: boolean
}

interface CopyRow {
  key: string
  label: string
  value: string
  copyValue?: string
}

export function PaymentInstructions({ order, payment, compact = false }: PaymentInstructionsProps) {
  const [copiedKey, setCopiedKey] = useState<string | null>(null)
  const isCod = payment?.provider === 'cash_on_delivery'
  const isPayos = payment?.provider === 'payos'
  const reference = payment?.provider_reference || order.order_number
  const amount = payment?.amount || order.total_amount

  const copyToClipboard = async (key: string, value?: string | null) => {
    if (!value) return

    try {
      await navigator.clipboard.writeText(value)
      setCopiedKey(key)
      window.setTimeout(() => setCopiedKey(null), 1600)
    } catch {
      setCopiedKey(null)
    }
  }

  if (isCod) {
    return (
      <div className="space-y-4">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-100 text-amber-700">
            <Truck className="h-5 w-5" />
          </span>
          <div>
            <h2 className={`${compact ? 'text-lg' : 'text-xl'} font-bold text-slate-900`}>
              Thanh toán khi nhận hàng
            </h2>
            <p className="text-sm text-slate-500">Shop sẽ liên hệ xác nhận trước khi giao hàng.</p>
          </div>
        </div>
        <div className="rounded-2xl bg-amber-50 p-4 text-sm leading-6 text-amber-800">
          Bạn chuẩn bị đúng số tiền {formatCurrency(order.total_amount)} khi nhận hàng. Admin sẽ cập
          nhật trạng thái thanh toán sau khi đơn hoàn tất.
        </div>
      </div>
    )
  }

  if (isPayos) {
    return (
      <div className="space-y-4">
        <div className="flex items-start justify-between gap-4">
          <div className="flex items-center gap-3">
            <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
              <CreditCard className="h-5 w-5" />
            </span>
            <div>
              <h2 className={`${compact ? 'text-lg' : 'text-xl'} font-bold text-slate-900`}>
                Thanh toán online PayOS
              </h2>
              <p className="text-sm text-slate-500">
                Sau khi khách thanh toán, hệ thống sẽ tự xác nhận đơn qua webhook.
              </p>
            </div>
          </div>
          <span
            className={`shrink-0 rounded-full px-3 py-1 text-xs font-semibold ${statusColor(payment?.status || order.payment_status)}`}
          >
            {statusLabel(payment?.status || order.payment_status)}
          </span>
        </div>

        <div className="rounded-2xl bg-emerald-50 p-4 text-sm leading-6 text-emerald-800">
          Số tiền cần thanh toán: <span className="font-bold">{formatCurrency(amount)}</span>. Nếu
          chưa mở trang thanh toán, bấm nút bên dưới để tiếp tục.
        </div>

        {payment?.checkout_url ? (
          <a
            href={payment.checkout_url}
            target="_blank"
            rel="noreferrer"
            className="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 py-3 font-semibold text-white hover:bg-emerald-700"
          >
            <ExternalLink className="h-4 w-4" />
            Mở trang thanh toán PayOS
          </a>
        ) : (
          <div className="rounded-2xl bg-red-50 p-4 text-sm leading-6 text-red-700">
            Chưa có link thanh toán PayOS. Vui lòng liên hệ shop hoặc chọn phương thức thanh toán
            khác.
          </div>
        )}
      </div>
    )
  }

  const rows: CopyRow[] = [
    {
      key: 'amount',
      label: 'Số tiền',
      value: formatCurrency(amount),
      copyValue: String(amount),
    },
    {
      key: 'bank',
      label: 'Ngân hàng',
      value: payment?.bank_code || 'Chưa cấu hình',
    },
    {
      key: 'account',
      label: 'Số tài khoản',
      value: payment?.bank_account_number || 'Chưa cấu hình',
      copyValue: payment?.bank_account_number || undefined,
    },
    {
      key: 'owner',
      label: 'Chủ tài khoản',
      value: payment?.bank_account_name || 'Chưa cấu hình',
    },
    {
      key: 'reference',
      label: 'Nội dung chuyển khoản',
      value: reference,
      copyValue: reference,
    },
  ]

  return (
    <div className="space-y-5">
      <div className="flex items-start justify-between gap-4">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-100 text-blue-700">
            <QrCode className="h-5 w-5" />
          </span>
          <div>
            <h2 className={`${compact ? 'text-lg' : 'text-xl'} font-bold text-slate-900`}>
              Chuyển khoản QR
            </h2>
            <p className="text-sm text-slate-500">
              Vui lòng chuyển đúng số tiền và nội dung đơn hàng.
            </p>
          </div>
        </div>
        <span
          className={`shrink-0 rounded-full px-3 py-1 text-xs font-semibold ${statusColor(payment?.status || order.payment_status)}`}
        >
          {statusLabel(payment?.status || order.payment_status)}
        </span>
      </div>

      {payment?.qr_image_url ? (
        <div className="grid gap-5 md:grid-cols-[220px_1fr]">
          <div className="rounded-2xl bg-slate-50 p-3">
            <img
              src={payment.qr_image_url}
              alt="QR thanh toán"
              className="w-full rounded-xl border border-slate-200 bg-white"
            />
          </div>

          <div className="space-y-2">
            {rows.map((row) => (
              <div
                key={row.key}
                className="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3 text-sm"
              >
                <div className="min-w-0">
                  <p className="text-slate-500">{row.label}</p>
                  <p className="truncate font-semibold text-slate-900">{row.value}</p>
                </div>
                {row.copyValue && (
                  <button
                    type="button"
                    onClick={() => void copyToClipboard(row.key, row.copyValue)}
                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-blue-50 hover:text-blue-700"
                    aria-label={`Sao chép ${row.label}`}
                  >
                    {copiedKey === row.key ? (
                      <Check className="h-4 w-4" />
                    ) : (
                      <Copy className="h-4 w-4" />
                    )}
                  </button>
                )}
              </div>
            ))}
          </div>
        </div>
      ) : (
        <div className="rounded-2xl bg-red-50 p-4 text-sm leading-6 text-red-700">
          Chưa có mã QR thanh toán. Bạn cần cấu hình thông tin ngân hàng trong file{' '}
          <span className="font-semibold">backend/.env</span> rồi tạo lại đơn hàng hoặc liên hệ shop
          để được hỗ trợ.
        </div>
      )}

      <div className="flex items-start gap-3 rounded-2xl bg-blue-50 p-4 text-sm leading-6 text-blue-800">
        <Banknote className="mt-0.5 h-5 w-5 shrink-0" />
        <p>
          Sau khi chuyển khoản, admin sẽ đối soát và cập nhật trạng thái thanh toán. Nội dung chuyển
          khoản nên giữ đúng <span className="font-semibold">{reference}</span> để shop xác nhận
          nhanh.
        </p>
      </div>
    </div>
  )
}
