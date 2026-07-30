import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Minus, Plus, ShoppingCart } from 'lucide-react'
import { toast } from 'sonner'
import type { Product } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { useCart } from '../../../contexts/CartContext'
import { ProductCard } from '../../components/user/ProductCard'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatCurrency } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function ProductDetailPage() {
  const { slug = '' } = useParams()
  const { addItem } = useCart()
  const [product, setProduct] = useState<Product | null>(null)
  const [relatedProducts, setRelatedProducts] = useState<Product[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [selectedImage, setSelectedImage] = useState(0)
  const [quantity, setQuantity] = useState(1)

  useEffect(() => {
    const loadProduct = async () => {
      setLoading(true)
      try {
        const response = await storefrontService.product(slug)
        setProduct(response.product)
        setRelatedProducts(response.related_products)
        setError('')
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải chi tiết sản phẩm.'))
      } finally {
        setLoading(false)
      }
    }

    void loadProduct()
  }, [slug])

  if (loading) {
    return <PageLoader />
  }

  if (error || !product) {
    return (
      <div className="rounded-[2rem] bg-white p-8 text-center shadow-sm">
        <p className="mb-4 text-red-600">{error || 'Không tìm thấy sản phẩm.'}</p>
        <Link to="/products" className="font-semibold text-blue-600 hover:underline">
          Quay lại danh sách sản phẩm
        </Link>
      </div>
    )
  }

  const handleAddToCart = async () => {
    try {
      await addItem(product, quantity)
      toast.success('Đã thêm sản phẩm vào giỏ hàng.')
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể thêm sản phẩm vào giỏ hàng.'))
    }
  }

  return (
    <div className="space-y-12">
      <Link
        to="/products"
        className="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:underline"
      >
        <ArrowLeft className="h-4 w-4" />
        Quay lại danh sách sản phẩm
      </Link>

      <section className="grid gap-8 lg:grid-cols-2">
        <div>
          <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
            <img
              src={product.images[selectedImage] || '/images/placeholder-product.svg'}
              alt={product.name}
              className="h-[28rem] w-full object-cover"
            />
          </div>

          {product.images.length > 1 && (
            <div className="mt-4 grid grid-cols-4 gap-3">
              {product.images.map((image, index) => (
                <button
                  key={`${image}-${index}`}
                  type="button"
                  onClick={() => setSelectedImage(index)}
                  className={`overflow-hidden rounded-2xl border-2 ${selectedImage === index ? 'border-blue-600' : 'border-transparent'}`}
                >
                  <img
                    src={image}
                    alt={`${product.name}-${index}`}
                    className="h-24 w-full object-cover"
                  />
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="rounded-[2rem] bg-white p-8 shadow-sm">
          {product.category && (
            <Link
              to={`/products?category=${product.category.slug}`}
              className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600"
            >
              {product.category.name}
            </Link>
          )}
          <h1 className="mt-3 text-4xl font-black text-slate-900">{product.name}</h1>
          <p className="mt-4 text-sm leading-7 text-slate-600">
            {product.short_description || product.description}
          </p>

          <div className="mt-6 flex items-end gap-3">
            <span className="text-4xl font-black text-red-600">
              {formatCurrency(product.price)}
            </span>
            {product.compare_at_price && (
              <span className="pb-1 text-lg text-slate-400 line-through">
                {formatCurrency(product.compare_at_price)}
              </span>
            )}
          </div>

          <div className="mt-6 grid gap-3 rounded-2xl bg-slate-50 p-5 text-sm text-slate-600">
            <p>
              <span className="font-semibold text-slate-900">Tình trạng:</span>{' '}
              {product.stock > 0 ? `Còn ${product.stock} sản phẩm` : 'Hết hàng'}
            </p>
            {product.sku && (
              <p>
                <span className="font-semibold text-slate-900">SKU:</span> {product.sku}
              </p>
            )}
          </div>

          {product.stock > 0 && (
            <div className="mt-6">
              <p className="mb-3 text-sm font-semibold uppercase tracking-[0.2em] text-slate-500">
                Số lượng
              </p>
              <div className="flex items-center gap-3">
                <button
                  type="button"
                  onClick={() => setQuantity((current) => Math.max(1, current - 1))}
                  className="rounded-xl border border-slate-200 p-3"
                >
                  <Minus className="h-4 w-4" />
                </button>
                <input
                  type="number"
                  min={1}
                  max={product.stock}
                  value={quantity}
                  onChange={(event) =>
                    setQuantity(
                      Math.max(1, Math.min(product.stock, Number(event.target.value) || 1))
                    )
                  }
                  className="w-20 rounded-xl border border-slate-200 px-3 py-3 text-center font-semibold outline-none focus:border-blue-500"
                />
                <button
                  type="button"
                  onClick={() => setQuantity((current) => Math.min(product.stock, current + 1))}
                  className="rounded-xl border border-slate-200 p-3"
                >
                  <Plus className="h-4 w-4" />
                </button>
              </div>
            </div>
          )}

          <div className="mt-8 flex flex-col gap-3 sm:flex-row">
            <button
              type="button"
              onClick={handleAddToCart}
              disabled={product.stock <= 0}
              className="flex flex-1 items-center justify-center gap-2 rounded-2xl bg-blue-600 px-5 py-4 font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300"
            >
              <ShoppingCart className="h-5 w-5" />
              {product.stock <= 0 ? 'Tạm hết hàng' : 'Thêm vào giỏ hàng'}
            </button>
            <Link
              to="/cart"
              className="flex items-center justify-center rounded-2xl border border-blue-200 px-5 py-4 font-semibold text-blue-600 hover:bg-blue-50"
            >
              Xem giỏ hàng
            </Link>
          </div>
        </div>
      </section>

      <section className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h2 className="text-2xl font-bold text-slate-900">Mô tả chi tiết</h2>
        <div className="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600">
          {product.description || 'Sản phẩm hiện chưa có mô tả chi tiết.'}
        </div>
      </section>

      {relatedProducts.length > 0 && (
        <section>
          <h2 className="mb-6 text-2xl font-bold text-slate-900">Sản phẩm liên quan</h2>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {relatedProducts.map((item) => (
              <ProductCard key={item.id} product={item} />
            ))}
          </div>
        </section>
      )}
    </div>
  )
}
