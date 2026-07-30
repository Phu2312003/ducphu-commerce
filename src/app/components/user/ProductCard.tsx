import { Link } from 'react-router'
import { ShoppingCart } from 'lucide-react'
import { toast } from 'sonner'
import type { Product } from '../../../types'
import { useCart } from '../../../contexts/CartContext'
import { formatCurrency } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function ProductCard({ product }: { product: Product }) {
  const { addItem } = useCart()

  const discountPercent = product.compare_at_price
    ? Math.round(((product.compare_at_price - product.price) / product.compare_at_price) * 100)
    : 0

  const handleAddToCart = async (event: React.MouseEvent) => {
    event.preventDefault()
    try {
      await addItem(product)
      toast.success('Đã thêm sản phẩm vào giỏ hàng.')
    } catch (error) {
      toast.error(getErrorMessage(error, 'Không thể thêm sản phẩm vào giỏ hàng.'))
    }
  }

  return (
    <div className="group flex h-full min-w-0 flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
      <Link to={`/products/${product.slug}`} className="block">
        <div className="relative overflow-hidden bg-slate-100">
          <img
            src={product.images[0] || '/images/placeholder-product.svg'}
            alt={product.name}
            className="h-52 w-full object-cover transition duration-500 group-hover:scale-105"
          />
          {discountPercent > 0 && (
            <span className="absolute right-3 top-3 rounded-full bg-red-500 px-3 py-1 text-xs font-bold text-white">
              -{discountPercent}%
            </span>
          )}
          {product.stock <= 0 && (
            <div className="absolute inset-0 flex items-center justify-center bg-slate-950/55">
              <span className="rounded-full bg-white px-4 py-2 text-sm font-bold text-red-600">
                Hết hàng
              </span>
            </div>
          )}
        </div>
      </Link>

      <div className="flex min-w-0 flex-1 flex-col p-5">
        {product.category && (
          <p className="mb-2 truncate text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">
            {product.category.name}
          </p>
        )}
        <Link to={`/products/${product.slug}`}>
          <h3 className="line-clamp-2 min-h-[56px] text-lg font-semibold leading-7 text-slate-900 transition hover:text-blue-600">
            {product.name}
          </h3>
        </Link>

        <p className="mt-2 line-clamp-2 min-h-[44px] text-sm leading-6 text-slate-500">
          {product.short_description ||
            product.description ||
            'Sản phẩm công nghệ chính hãng, tối ưu trải nghiệm sử dụng hàng ngày.'}
        </p>

        <div className="mt-4 min-h-[56px] min-w-0">
          <div className="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1">
            <span className="max-w-full whitespace-nowrap text-xl font-bold leading-7 text-red-600">
              {formatCurrency(product.price)}
            </span>
            {product.compare_at_price && (
              <span className="max-w-full whitespace-nowrap text-sm leading-5 text-slate-400 line-through">
                {formatCurrency(product.compare_at_price)}
              </span>
            )}
          </div>
        </div>

        <button
          type="button"
          onClick={handleAddToCart}
          disabled={product.stock <= 0}
          className="mt-5 flex w-full min-w-0 items-center justify-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300"
        >
          <ShoppingCart className="h-4 w-4 shrink-0" />
          {product.stock <= 0 ? 'Tạm hết hàng' : 'Thêm vào giỏ'}
        </button>
      </div>
    </div>
  )
}
