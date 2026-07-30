import { useEffect, useState } from 'react'
import { ChevronLeft, ChevronRight, Edit, LoaderCircle, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { Category, Product } from '../../../types'
import { adminService } from '../../services/admin'
import { Modal } from '../../components/shared/Modal'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { ImageUploader } from '../../components/shared/ImageUploader'
import { SafeImage } from '../../components/shared/SafeImage'
import { formatCurrency } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'
import { notifyBootstrapUpdated } from '../../utils/events'

const MAX_PRODUCT_IMAGES = 24
const MAX_IMAGE_URL_LENGTH = 255
const CONTROL_CHARACTER_PATTERN = {
  test(value: string) {
    return Array.from(value).some((character) => {
      const code = character.charCodeAt(0)
      return code <= 31 || code === 127
    })
  },
}

function validateDirectImageUrl(value: string): string | null {
  if (value.length > MAX_IMAGE_URL_LENGTH)
    return `URL ảnh không được vượt quá ${MAX_IMAGE_URL_LENGTH} ký tự.`
  if (CONTROL_CHARACTER_PATTERN.test(value) || /\s/.test(value))
    return 'URL ảnh không được chứa khoảng trắng hoặc ký tự điều khiển.'
  if (value.startsWith('//')) return 'Không chấp nhận URL dạng //domain. Hãy dùng đầy đủ https://.'

  let decodedValue: string
  try {
    decodedValue = decodeURIComponent(value)
  } catch {
    return 'URL ảnh chứa chuỗi mã hóa không hợp lệ.'
  }

  if (CONTROL_CHARACTER_PATTERN.test(decodedValue))
    return 'URL ảnh chứa ký tự điều khiển không hợp lệ.'

  if (value.startsWith('/')) {
    if (!value.startsWith('/uploads/')) return 'Đường dẫn nội bộ phải bắt đầu bằng /uploads/.'
    if (
      value.includes('\\') ||
      value.includes('//') ||
      !/^\/uploads\/[A-Za-z0-9._/-]+$/.test(value)
    ) {
      return 'Đường dẫn /uploads/ không hợp lệ.'
    }

    const segments = value.slice('/uploads/'.length).split('/')
    if (segments.some((segment) => segment === '' || segment === '.' || segment === '..')) {
      return 'Đường dẫn /uploads/ không hợp lệ.'
    }
    return null
  }

  if (!/^https:\/\//i.test(value)) return 'Ảnh ngoài website phải dùng URL HTTPS.'

  try {
    const parsed = new URL(value)
    if (parsed.protocol !== 'https:' || !parsed.hostname)
      return 'Ảnh ngoài website phải dùng URL HTTPS hợp lệ.'
    if (parsed.username || parsed.password)
      return 'URL ảnh không được chứa tên đăng nhập hoặc mật khẩu.'
  } catch {
    return 'URL ảnh HTTPS không hợp lệ.'
  }

  return null
}

const emptyForm = {
  name: '',
  category_id: '',
  sku: '',
  price: 0,
  sale_price: 0,
  stock: 0,
  short_description: '',
  long_description: '',
  status: 'published',
  is_featured: true,
  images: [] as string[],
}

export function ProductsManagePage() {
  const [products, setProducts] = useState<Product[]>([])
  const [categories, setCategories] = useState<Category[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [isModalOpen, setIsModalOpen] = useState(false)
  const [editingProduct, setEditingProduct] = useState<Product | null>(null)
  const [formData, setFormData] = useState(emptyForm)
  const [imageUrlDraft, setImageUrlDraft] = useState('')
  const [loadingProductId, setLoadingProductId] = useState<string | null>(null)

  const loadData = async () => {
    setLoading(true)
    try {
      const [productResponse, categoryResponse] = await Promise.all([
        adminService.products(),
        adminService.categories(),
      ])
      setProducts(productResponse.items)
      setCategories(categoryResponse.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải dữ liệu sản phẩm.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const populateForm = (product: Product) => {
    const images = product.images?.length
      ? product.images
      : (product.gallery || []).map((image) => image.image_url)

    setEditingProduct(product)
    setFormData({
      name: product.name,
      category_id: product.category_id || '',
      sku: product.sku || '',
      price: product.compare_at_price || product.price,
      sale_price: product.compare_at_price ? product.price : 0,
      stock: product.stock,
      short_description: product.short_description || '',
      long_description: product.description || '',
      status: product.status || 'published',
      is_featured: product.is_featured,
      images: Array.from(new Set(images.filter(Boolean))),
    })
  }

  const openModal = async (product?: Product) => {
    setImageUrlDraft('')

    if (!product) {
      setEditingProduct(null)
      setFormData(emptyForm)
      setIsModalOpen(true)
      return
    }

    setLoadingProductId(product.id)
    try {
      const response = await adminService.product(product.id)
      populateForm(response.product)
      setIsModalOpen(true)
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể tải đầy đủ thông tin và gallery sản phẩm.'))
    } finally {
      setLoadingProductId(null)
    }
  }

  const closeModal = () => {
    setIsModalOpen(false)
    setEditingProduct(null)
    setFormData(emptyForm)
    setImageUrlDraft('')
  }

  const addImage = (url: string) => {
    const normalizedUrl = url.trim()
    if (!normalizedUrl) return

    setFormData((current) =>
      current.images.includes(normalizedUrl)
        ? current
        : current.images.length >= MAX_PRODUCT_IMAGES
          ? current
          : { ...current, images: [...current.images, normalizedUrl] }
    )
  }

  const addDirectImageUrl = () => {
    const url = imageUrlDraft.trim()
    if (!url) return

    if (formData.images.length >= MAX_PRODUCT_IMAGES) {
      toast.error(`Gallery chỉ được có tối đa ${MAX_PRODUCT_IMAGES} ảnh.`)
      return
    }

    const validationError = validateDirectImageUrl(url)
    if (validationError) {
      toast.error(validationError)
      return
    }

    addImage(url)
    setImageUrlDraft('')
  }

  const removeImage = (index: number) => {
    setFormData((current) => ({
      ...current,
      images: current.images.filter((_, imageIndex) => imageIndex !== index),
    }))
  }

  const moveImage = (index: number, direction: -1 | 1) => {
    setFormData((current) => {
      const targetIndex = index + direction
      if (targetIndex < 0 || targetIndex >= current.images.length) return current

      const images = [...current.images]
      const movedImage = images[index]
      images[index] = images[targetIndex]
      images[targetIndex] = movedImage
      return { ...current, images }
    })
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    if (formData.images.length > MAX_PRODUCT_IMAGES) {
      toast.error(`Gallery chỉ được có tối đa ${MAX_PRODUCT_IMAGES} ảnh.`)
      return
    }

    const payload = {
      name: formData.name,
      category_id: Number(formData.category_id),
      sku: formData.sku,
      price: Number(formData.price),
      sale_price: formData.sale_price ? Number(formData.sale_price) : null,
      stock: Number(formData.stock),
      short_description: formData.short_description,
      long_description: formData.long_description,
      status: formData.status,
      is_featured: formData.is_featured,
      images: formData.images.map((imageUrl, index) => ({
        image_url: imageUrl,
        is_primary: index === 0,
        display_order: index + 1,
      })),
    }

    try {
      if (editingProduct) {
        await adminService.updateProduct(editingProduct.id, payload)
      } else {
        await adminService.createProduct(payload)
      }

      closeModal()
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể lưu sản phẩm.'))
    }
  }

  const deleteProduct = async (id: string) => {
    try {
      const response = await adminService.deleteProduct(id)
      notifyBootstrapUpdated()
      await loadData()
      if (response.archived) {
        toast.success(response.message)
      }
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa sản phẩm.'))
    }
  }

  const removeProduct = (id: string) => {
    toast.warning('Xác nhận xóa sản phẩm này?', {
      action: {
        label: 'Xóa',
        onClick: () => void deleteProduct(id),
      },
    })
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Danh sách sản phẩm</h2>
        <Button type="button" onClick={() => void openModal()}>
          <Plus className="mr-2 h-4 w-4" />
          Thêm sản phẩm
        </Button>
      </div>

      <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-500">
              <tr>
                <th className="px-6 py-4">Sản phẩm</th>
                <th className="px-6 py-4">Danh mục</th>
                <th className="px-6 py-4">Giá</th>
                <th className="px-6 py-4">Tồn kho</th>
                <th className="px-6 py-4">Trạng thái</th>
                <th className="px-6 py-4 text-right">Thao tác</th>
              </tr>
            </thead>
            <tbody>
              {products.map((product) => (
                <tr key={product.id} className="border-t border-slate-100">
                  <td className="px-6 py-4">
                    <div className="flex items-center gap-3">
                      <SafeImage
                        src={product.images[0] || '/images/placeholder-product.svg'}
                        alt={product.name}
                        className="h-14 w-14 rounded-2xl object-contain"
                      />
                      <div>
                        <p className="font-semibold text-slate-900">{product.name}</p>
                        <p className="text-xs text-slate-500">{product.sku || product.slug}</p>
                      </div>
                    </div>
                  </td>
                  <td className="px-6 py-4">{product.category?.name || '-'}</td>
                  <td className="px-6 py-4 font-semibold text-red-600">
                    {formatCurrency(product.price)}
                  </td>
                  <td className="px-6 py-4">{product.stock}</td>
                  <td className="px-6 py-4">
                    <span
                      className={`rounded-full px-3 py-1 text-xs font-semibold ${product.is_active ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600'}`}
                    >
                      {product.is_active ? 'Hiển thị' : 'Nháp'}
                    </span>
                  </td>
                  <td className="px-6 py-4">
                    <div className="flex justify-end gap-2">
                      <button
                        type="button"
                        onClick={() => void openModal(product)}
                        disabled={loadingProductId !== null}
                        className="rounded-xl p-2 text-blue-600 transition hover:bg-blue-50 disabled:cursor-wait disabled:opacity-50"
                        aria-label={`Sửa ${product.name}`}
                      >
                        {loadingProductId === product.id ? (
                          <LoaderCircle className="h-4 w-4 animate-spin" />
                        ) : (
                          <Edit className="h-4 w-4" />
                        )}
                      </button>
                      <button
                        type="button"
                        onClick={() => void removeProduct(product.id)}
                        className="rounded-xl p-2 text-red-600 hover:bg-red-50"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <Modal
        isOpen={isModalOpen}
        onClose={closeModal}
        title={editingProduct ? 'Cập nhật sản phẩm' : 'Thêm sản phẩm'}
        maxWidth="2xl"
      >
        <form onSubmit={submit} className="space-y-4">
          <div className="grid gap-4 md:grid-cols-2">
            <Input
              label="Tên sản phẩm *"
              value={formData.name}
              onChange={(event) => setFormData({ ...formData, name: event.target.value })}
              required
            />
            <Input
              label="SKU"
              value={formData.sku}
              onChange={(event) => setFormData({ ...formData, sku: event.target.value })}
            />
            <div>
              <label className="mb-1 block text-sm font-medium">Danh mục</label>
              <select
                value={formData.category_id}
                onChange={(event) => setFormData({ ...formData, category_id: event.target.value })}
                className="w-full rounded-lg border px-4 py-2"
              >
                <option value="">Chọn danh mục</option>
                {categories.map((category) => (
                  <option key={category.id} value={category.id}>
                    {category.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium">Trạng thái</label>
              <select
                value={formData.status}
                onChange={(event) => setFormData({ ...formData, status: event.target.value })}
                className="w-full rounded-lg border px-4 py-2"
              >
                <option value="published">Hiển thị</option>
                <option value="draft">Nháp</option>
                <option value="archived">Lưu trữ</option>
              </select>
            </div>
            <Input
              label="Giá gốc"
              type="number"
              value={formData.price}
              onChange={(event) => setFormData({ ...formData, price: Number(event.target.value) })}
              required
            />
            <Input
              label="Giá khuyến mãi"
              type="number"
              value={formData.sale_price}
              onChange={(event) =>
                setFormData({ ...formData, sale_price: Number(event.target.value) })
              }
            />
            <Input
              label="Tồn kho"
              type="number"
              value={formData.stock}
              onChange={(event) => setFormData({ ...formData, stock: Number(event.target.value) })}
              required
            />
          </div>

          <Input
            label="Mô tả ngắn"
            value={formData.short_description}
            onChange={(event) =>
              setFormData({ ...formData, short_description: event.target.value })
            }
          />
          <div>
            <label className="mb-1 block text-sm font-medium">Mô tả chi tiết</label>
            <textarea
              value={formData.long_description}
              onChange={(event) =>
                setFormData({ ...formData, long_description: event.target.value })
              }
              rows={5}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>

          <div className="space-y-3">
            <div>
              <h4 className="text-sm font-semibold text-slate-900">Gallery sản phẩm</h4>
              <p className="mt-1 text-xs text-slate-500">
                Ảnh đầu tiên là ảnh chính. Có thể tải nhiều ảnh hoặc chọn lại ảnh trong dữ liệu.
              </p>
            </div>

            {formData.images.length > 0 && (
              <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {formData.images.map((imageUrl, index) => (
                  <div
                    key={`${imageUrl}-${index}`}
                    className="group overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 transition hover:border-blue-300"
                  >
                    <div className="relative aspect-square">
                      <SafeImage
                        src={imageUrl}
                        alt={`Ảnh sản phẩm ${index + 1}`}
                        className="h-full w-full object-contain"
                      />
                      <span
                        className={`absolute left-2 top-2 rounded-full px-2 py-1 text-[11px] font-semibold shadow-sm ${index === 0 ? 'bg-blue-600 text-white' : 'bg-white/95 text-slate-600'}`}
                      >
                        {index === 0 ? 'Ảnh chính' : `Ảnh ${index + 1}`}
                      </span>
                    </div>
                    <div className="flex items-center justify-between border-t border-slate-200 bg-white p-2">
                      <div className="flex gap-1">
                        <button
                          type="button"
                          onClick={() => moveImage(index, -1)}
                          disabled={index === 0}
                          className="rounded-lg p-1.5 text-slate-600 transition hover:bg-slate-100 disabled:opacity-30"
                          aria-label="Đưa ảnh sang trái"
                        >
                          <ChevronLeft className="h-4 w-4" />
                        </button>
                        <button
                          type="button"
                          onClick={() => moveImage(index, 1)}
                          disabled={index === formData.images.length - 1}
                          className="rounded-lg p-1.5 text-slate-600 transition hover:bg-slate-100 disabled:opacity-30"
                          aria-label="Đưa ảnh sang phải"
                        >
                          <ChevronRight className="h-4 w-4" />
                        </button>
                      </div>
                      <button
                        type="button"
                        onClick={() => removeImage(index)}
                        className="rounded-lg p-1.5 text-red-500 transition hover:bg-red-50"
                        aria-label="Bỏ ảnh"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}

            <ImageUploader
              usage="product"
              multiple
              selectedUrls={formData.images}
              maxItems={MAX_PRODUCT_IMAGES}
              onUploaded={addImage}
              aspect="product"
            />

            <div className="flex flex-col gap-2 sm:flex-row">
              <Input
                value={imageUrlDraft}
                maxLength={MAX_IMAGE_URL_LENGTH}
                onChange={(event) => setImageUrlDraft(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault()
                    addDirectImageUrl()
                  }
                }}
                placeholder="Hoặc dán URL ảnh rồi bấm Thêm"
              />
              <button
                type="button"
                onClick={addDirectImageUrl}
                className="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
              >
                Thêm URL
              </button>
            </div>
          </div>

          <label className="flex items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              checked={formData.is_featured}
              onChange={(event) => setFormData({ ...formData, is_featured: event.target.checked })}
            />
            Đánh dấu sản phẩm nổi bật
          </label>

          <div className="flex gap-3">
            <Button type="submit">Lưu</Button>
            <Button type="button" variant="secondary" onClick={closeModal}>
              Hủy
            </Button>
          </div>
        </form>
      </Modal>
    </div>
  )
}
