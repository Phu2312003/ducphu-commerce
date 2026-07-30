import { Link } from 'react-router'
import { Minus, Plus, ShoppingBag, Trash2 } from 'lucide-react'
import { useCart } from '../../../contexts/CartContext'
import { formatCurrency } from '../../utils/format'

export function CartPage() {
  const { items, total, updateQuantity, removeItem } = useCart()

  if (items.length === 0) {
    return (
      <div className="rounded-[2rem] bg-white p-16 text-center shadow-sm">
        <ShoppingBag className="mx-auto mb-4 h-24 w-24 text-slate-300" />
        <h1 className="text-3xl font-bold text-slate-900">Giỏ hàng đang trống</h1>
        <p className="mt-3 text-slate-500">Hãy thêm vài sản phẩm trước khi tiến hành đặt hàng.</p>
        <Link
          to="/products"
          className="mt-8 inline-flex rounded-2xl bg-blue-600 px-6 py-3 font-semibold text-white hover:bg-blue-700"
        >
          Tiếp tục mua sắm
        </Link>
      </div>
    )
  }

  return (
    <div className="grid gap-8 lg:grid-cols-[1fr_360px]">
      <div className="space-y-4">
        <h1 className="text-3xl font-bold text-slate-900">Giỏ hàng của bạn</h1>

        <div className="space-y-4">
          {items.map((item) => (
            <div
              key={item.product.id}
              className="flex flex-col gap-4 rounded-[2rem] bg-white p-6 shadow-sm sm:flex-row"
            >
              <img
                src={item.product.images[0] || '/images/placeholder-product.svg'}
                alt={item.product.name}
                className="h-32 w-32 rounded-2xl object-cover"
              />

              <div className="flex flex-1 flex-col justify-between gap-4">
                <div>
                  <Link
                    to={`/products/${item.product.slug}`}
                    className="text-xl font-semibold text-slate-900 hover:text-blue-600"
                  >
                    {item.product.name}
                  </Link>
                  <p className="mt-2 text-sm text-slate-500">
                    {item.product.short_description || item.product.description}
                  </p>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-4">
                  <div className="flex items-center gap-2 rounded-2xl border border-slate-200 px-2 py-2">
                    <button
                      type="button"
                      onClick={() => void updateQuantity(item.product.id, item.quantity - 1)}
                      className="rounded-xl p-2 hover:bg-slate-100"
                    >
                      <Minus className="h-4 w-4" />
                    </button>
                    <span className="min-w-10 text-center font-semibold">{item.quantity}</span>
                    <button
                      type="button"
                      onClick={() => void updateQuantity(item.product.id, item.quantity + 1)}
                      className="rounded-xl p-2 hover:bg-slate-100"
                    >
                      <Plus className="h-4 w-4" />
                    </button>
                  </div>

                  <button
                    type="button"
                    onClick={() => void removeItem(item.product.id)}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-red-600 hover:underline"
                  >
                    <Trash2 className="h-4 w-4" />
                    Xóa
                  </button>
                </div>
              </div>

              <div className="text-right">
                <p className="text-sm text-slate-500">Thành tiền</p>
                <p className="text-xl font-bold text-red-600">
                  {formatCurrency(item.subtotal ?? item.product.price * item.quantity)}
                </p>
              </div>
            </div>
          ))}
        </div>
      </div>

      <aside className="rounded-[2rem] bg-white p-6 shadow-sm lg:sticky lg:top-24 lg:h-fit">
        <h2 className="text-xl font-bold text-slate-900">Tóm tắt đơn hàng</h2>
        <div className="mt-6 space-y-3 text-sm">
          <div className="flex justify-between">
            <span>Tạm tính</span>
            <span>{formatCurrency(total)}</span>
          </div>
          <div className="flex justify-between">
            <span>Phí vận chuyển</span>
            <span>Miễn phí</span>
          </div>
          <div className="border-t border-slate-200 pt-3 text-lg font-bold text-slate-900">
            <div className="flex justify-between">
              <span>Tổng cộng</span>
              <span className="text-red-600">{formatCurrency(total)}</span>
            </div>
          </div>
        </div>

        <Link
          to="/checkout"
          className="mt-6 flex w-full items-center justify-center rounded-2xl bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700"
        >
          Tiến hành thanh toán
        </Link>
        <Link
          to="/products"
          className="mt-3 flex w-full items-center justify-center rounded-2xl border border-slate-200 px-5 py-3 font-semibold text-slate-700 hover:bg-slate-50"
        >
          Tiếp tục mua sắm
        </Link>
      </aside>
    </div>
  )
}
