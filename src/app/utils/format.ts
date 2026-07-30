export function formatCurrency(value: number) {
  return value.toLocaleString('vi-VN') + 'đ'
}

export function formatDateTime(value?: string | null) {
  if (!value) return ''
  return new Date(value).toLocaleString('vi-VN', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export function formatDate(value?: string | null) {
  if (!value) return ''
  return new Date(value).toLocaleDateString('vi-VN')
}

export function statusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'Chờ xác nhận',
    confirmed: 'Đã xác nhận',
    shipping: 'Đang giao',
    completed: 'Hoàn thành',
    cancelled: 'Đã hủy',
    paid: 'Đã thanh toán',
    failed: 'Thất bại',
    refunded: 'Hoàn tiền',
  }

  return labels[status] || status
}

export function statusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'bg-yellow-100 text-yellow-800',
    confirmed: 'bg-blue-100 text-blue-800',
    shipping: 'bg-purple-100 text-purple-800',
    completed: 'bg-green-100 text-green-800',
    cancelled: 'bg-red-100 text-red-800',
    paid: 'bg-emerald-100 text-emerald-800',
    failed: 'bg-red-100 text-red-800',
    refunded: 'bg-slate-100 text-slate-800',
  }

  return colors[status] || 'bg-slate-100 text-slate-800'
}
