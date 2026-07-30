import { useEffect, useState } from 'react'
import { Package, ShoppingBag, TrendingUp, Users } from 'lucide-react'
import type { Order, Product } from '../../../types'
import { adminService } from '../../services/admin'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatCurrency, statusColor, statusLabel } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

interface Overview {
  total_revenue: number
  total_orders: number
  total_products: number
  low_stock_count: number
  total_users: number
  recent_orders: Order[]
  low_stock_products: Product[]
}

export function DashboardPage() {
  const [overview, setOverview] = useState<Overview | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await adminService.dashboard()
        setOverview(response.overview)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải dashboard.'))
      } finally {
        setLoading(false)
      }
    }

    void load()
  }, [])

  if (loading) return <PageLoader />
  if (error || !overview)
    return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  const stats = [
    {
      title: 'Tổng doanh thu',
      value: formatCurrency(overview.total_revenue),
      icon: TrendingUp,
      color: 'bg-emerald-500',
    },
    {
      title: 'Đơn hàng',
      value: String(overview.total_orders),
      icon: ShoppingBag,
      color: 'bg-blue-500',
    },
    {
      title: 'Sản phẩm',
      value: String(overview.total_products),
      icon: Package,
      color: 'bg-violet-500',
    },
    {
      title: 'Người dùng',
      value: String(overview.total_users),
      icon: Users,
      color: 'bg-amber-500',
    },
  ]

  return (
    <div className="space-y-8">
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        {stats.map((stat) => {
          const Icon = stat.icon
          return (
            <div
              key={stat.title}
              className="min-w-0 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
            >
              <div className="flex min-w-0 items-center justify-between gap-4">
                <div className="min-w-0">
                  <p className="text-sm text-slate-500">{stat.title}</p>
                  <p
                    className="mt-3 break-words text-[clamp(1.35rem,1.8vw,1.9rem)] font-black leading-tight tracking-normal text-slate-900"
                    title={stat.value}
                  >
                    {stat.value}
                  </p>
                </div>
                <div
                  className={`flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl ${stat.color}`}
                >
                  <Icon className="h-6 w-6 text-white" />
                </div>
              </div>
            </div>
          )
        })}
      </div>

      <div className="grid gap-6 xl:grid-cols-2">
        <div className="rounded-[2rem] bg-white p-6 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-xl font-bold text-slate-900">Đơn hàng mới</h2>
            <span className="rounded-full bg-blue-50 px-3 py-1 text-sm font-semibold text-blue-600">
              {overview.total_orders} đơn
            </span>
          </div>
          <div className="space-y-3">
            {overview.recent_orders.map((order) => (
              <div key={order.id} className="rounded-2xl border border-slate-100 p-4">
                <div className="flex items-center justify-between gap-4">
                  <div>
                    <p className="font-semibold text-slate-900">#{order.order_number}</p>
                    <p className="text-sm text-slate-500">{order.customer_name}</p>
                  </div>
                  <div className="text-right">
                    <p className="font-bold text-red-600">{formatCurrency(order.total_amount)}</p>
                    <span
                      className={`mt-2 inline-flex rounded-full px-3 py-1 text-xs font-semibold ${statusColor(order.status)}`}
                    >
                      {statusLabel(order.status)}
                    </span>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>

        <div className="rounded-[2rem] bg-white p-6 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-xl font-bold text-slate-900">Sản phẩm sắp hết hàng</h2>
            <span className="rounded-full bg-amber-50 px-3 py-1 text-sm font-semibold text-amber-600">
              {overview.low_stock_count} sản phẩm
            </span>
          </div>
          <div className="space-y-3">
            {overview.low_stock_products.map((product) => (
              <div
                key={product.id}
                className="flex items-center justify-between rounded-2xl border border-slate-100 p-4"
              >
                <div className="flex items-center gap-3">
                  <img
                    src={product.images[0] || '/images/placeholder-product.svg'}
                    alt={product.name}
                    className="h-14 w-14 rounded-2xl object-cover"
                  />
                  <div>
                    <p className="font-semibold text-slate-900">{product.name}</p>
                    <p className="text-sm text-slate-500">{formatCurrency(product.price)}</p>
                  </div>
                </div>
                <span className="rounded-full bg-red-50 px-3 py-1 text-sm font-semibold text-red-600">
                  {product.stock} còn lại
                </span>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  )
}
