import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { Filter } from 'lucide-react'
import type { Product } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { useSite } from '../../../contexts/SiteContext'
import { ProductCard } from '../../components/user/ProductCard'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'

export function ProductsPage() {
  const { bootstrap } = useSite()
  const [searchParams, setSearchParams] = useSearchParams()
  const [products, setProducts] = useState<Product[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [showFilters, setShowFilters] = useState(false)

  const selectedCategory = searchParams.get('category') || ''
  const searchQuery = searchParams.get('search') || ''
  const priceRange = searchParams.get('price_range') || 'all'
  const sortBy = searchParams.get('sort') || 'latest'

  useEffect(() => {
    const loadProducts = async () => {
      setLoading(true)
      try {
        const response = await storefrontService.products({
          category: selectedCategory || undefined,
          search: searchQuery || undefined,
          price_range: priceRange !== 'all' ? priceRange : undefined,
          sort: sortBy !== 'latest' ? sortBy : undefined,
        })
        setProducts(response.items)
        setError('')
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải danh sách sản phẩm.'))
      } finally {
        setLoading(false)
      }
    }

    void loadProducts()
  }, [priceRange, searchQuery, selectedCategory, sortBy])

  const updateParam = (key: string, value: string) => {
    const next = new URLSearchParams(searchParams)
    if (!value || value === 'all' || value === 'latest') {
      next.delete(key)
    } else {
      next.set(key, value)
    }
    setSearchParams(next)
  }

  const categories = bootstrap?.categories || []

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between gap-4">
        <div>
          <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">Catalog</p>
          <h1 className="text-3xl font-bold text-slate-900">
            {searchQuery ? `Kết quả cho "${searchQuery}"` : 'Danh sách sản phẩm'}
          </h1>
        </div>
        <button
          type="button"
          onClick={() => setShowFilters((current) => !current)}
          className="flex items-center gap-2 rounded-2xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 md:hidden"
        >
          <Filter className="h-4 w-4" />
          Bộ lọc
        </button>
      </div>

      <div className="grid gap-6 md:grid-cols-[280px_1fr]">
        <aside
          className={`${showFilters ? 'block' : 'hidden'} rounded-[2rem] bg-white p-6 shadow-sm md:block`}
        >
          <div className="space-y-8">
            <div>
              <h3 className="mb-3 text-lg font-semibold text-slate-900">Danh mục</h3>
              <div className="grid gap-2">
                <button
                  type="button"
                  onClick={() => updateParam('category', '')}
                  className={`rounded-xl px-4 py-2 text-left text-sm ${selectedCategory === '' ? 'bg-blue-50 text-blue-600' : 'hover:bg-slate-50'}`}
                >
                  Tất cả
                </button>
                {categories.map((category) => (
                  <button
                    key={category.id}
                    type="button"
                    onClick={() => updateParam('category', category.slug)}
                    className={`rounded-xl px-4 py-2 text-left text-sm ${selectedCategory === category.slug ? 'bg-blue-50 text-blue-600' : 'hover:bg-slate-50'}`}
                  >
                    {category.name}
                  </button>
                ))}
              </div>
            </div>

            <div>
              <h3 className="mb-3 text-lg font-semibold text-slate-900">Mức giá</h3>
              <div className="grid gap-2 text-sm">
                {[
                  ['all', 'Tất cả'],
                  ['under10', 'Dưới 10 triệu'],
                  ['10to30', '10 - 30 triệu'],
                  ['over30', 'Trên 30 triệu'],
                ].map(([value, label]) => (
                  <button
                    key={value}
                    type="button"
                    onClick={() => updateParam('price_range', value)}
                    className={`rounded-xl px-4 py-2 text-left ${priceRange === value ? 'bg-blue-50 text-blue-600' : 'hover:bg-slate-50'}`}
                  >
                    {label}
                  </button>
                ))}
              </div>
            </div>

            <div>
              <h3 className="mb-3 text-lg font-semibold text-slate-900">Sắp xếp</h3>
              <select
                value={sortBy}
                onChange={(event) => updateParam('sort', event.target.value)}
                className="w-full rounded-xl border border-slate-200 px-4 py-3 outline-none focus:border-blue-500"
              >
                <option value="latest">Mới nhất</option>
                <option value="price-asc">Giá tăng dần</option>
                <option value="price-desc">Giá giảm dần</option>
              </select>
            </div>
          </div>
        </aside>

        <div>
          <div className="mb-4 flex items-center justify-between text-sm text-slate-500">
            <span>Hiển thị {products.length} sản phẩm</span>
          </div>

          {loading ? (
            <PageLoader />
          ) : error ? (
            <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>
          ) : products.length > 0 ? (
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
              {products.map((product) => (
                <ProductCard key={product.id} product={product} />
              ))}
            </div>
          ) : (
            <div className="rounded-[2rem] bg-white p-12 text-center text-slate-500 shadow-sm">
              Không tìm thấy sản phẩm phù hợp với bộ lọc hiện tại.
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
