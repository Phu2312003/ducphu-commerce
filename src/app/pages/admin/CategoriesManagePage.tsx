import { useEffect, useState } from 'react'
import { Edit, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { Category } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { ImageUploader } from '../../components/shared/ImageUploader'
import { Input } from '../../components/shared/Input'
import { Modal } from '../../components/shared/Modal'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'
import { notifyBootstrapUpdated } from '../../utils/events'

const emptyForm = {
  name: '',
  parent_id: '',
  description: '',
  image_url: '',
  display_order: 0,
  is_active: true,
}

export function CategoriesManagePage() {
  const [categories, setCategories] = useState<Category[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [isModalOpen, setIsModalOpen] = useState(false)
  const [editingCategory, setEditingCategory] = useState<Category | null>(null)
  const [formData, setFormData] = useState(emptyForm)

  const loadData = async () => {
    setLoading(true)
    try {
      const response = await adminService.categories()
      setCategories(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải danh mục.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const openModal = (category?: Category) => {
    if (category) {
      setEditingCategory(category)
      setFormData({
        name: category.name,
        parent_id: category.parent_id || '',
        description: category.description || '',
        image_url: category.image_url || '',
        display_order: category.display_order,
        is_active: category.is_active,
      })
    } else {
      setEditingCategory(null)
      setFormData({ ...emptyForm, display_order: categories.length + 1 })
    }
    setIsModalOpen(true)
  }

  const closeModal = () => {
    setIsModalOpen(false)
    setEditingCategory(null)
    setFormData(emptyForm)
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    try {
      if (editingCategory) {
        await adminService.updateCategory(editingCategory.id, formData)
      } else {
        await adminService.createCategory(formData)
      }

      closeModal()
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể lưu danh mục.'))
    }
  }

  const deleteCategory = async (id: string) => {
    try {
      await adminService.deleteCategory(id)
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa danh mục.'))
    }
  }

  const removeCategory = (id: string) => {
    toast.warning('Xác nhận xóa danh mục này?', {
      action: {
        label: 'Xóa',
        onClick: () => void deleteCategory(id),
      },
    })
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Danh mục sản phẩm</h2>
        <Button onClick={() => openModal()} className="shrink-0">
          <Plus className="h-4 w-4" />
          <span>Thêm danh mục</span>
        </Button>
      </div>

      <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        {categories.map((category) => (
          <div
            key={category.id}
            className="flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
          >
            <img
              src={category.image_url || '/images/placeholder-category.svg'}
              alt={category.name}
              className="h-40 w-full object-cover"
            />
            <div className="flex flex-1 flex-col p-5">
              <div className="flex items-start justify-between gap-4">
                <div className="min-w-0">
                  <h3 className="truncate text-xl font-bold text-slate-900">{category.name}</h3>
                  <p className="mt-2 line-clamp-2 min-h-[44px] text-sm leading-6 text-slate-500">
                    {category.description}
                  </p>
                </div>
                <span
                  className={`shrink-0 whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold ${category.is_active ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600'}`}
                >
                  {category.is_active ? 'Hiển thị' : 'Ẩn'}
                </span>
              </div>
              <p className="mt-4 text-xs uppercase tracking-[0.2em] text-slate-400">
                Thứ tự {category.display_order}
              </p>
              <div className="mt-5 flex gap-2">
                <button
                  type="button"
                  onClick={() => openModal(category)}
                  className="inline-flex flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-xl border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-600 hover:bg-blue-50"
                >
                  <Edit className="h-4 w-4" />
                  <span>Sửa</span>
                </button>
                <button
                  type="button"
                  onClick={() => void removeCategory(category.id)}
                  className="inline-flex flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-xl border border-red-200 px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50"
                >
                  <Trash2 className="h-4 w-4" />
                  <span>Xóa</span>
                </button>
              </div>
            </div>
          </div>
        ))}
      </div>

      <Modal
        isOpen={isModalOpen}
        onClose={closeModal}
        title={editingCategory ? 'Cập nhật danh mục' : 'Thêm danh mục mới'}
      >
        <form onSubmit={submit} className="space-y-4">
          <Input
            label="Tên danh mục"
            value={formData.name}
            onChange={(event) => setFormData({ ...formData, name: event.target.value })}
            required
          />
          <div>
            <label className="mb-1 block text-sm font-medium">Danh mục cha</label>
            <select
              value={formData.parent_id}
              onChange={(event) => setFormData({ ...formData, parent_id: event.target.value })}
              className="w-full rounded-lg border px-4 py-2"
            >
              <option value="">Không có</option>
              {categories
                .filter((item) => item.id !== editingCategory?.id)
                .map((category) => (
                  <option key={category.id} value={category.id}>
                    {category.name}
                  </option>
                ))}
            </select>
          </div>
          <Input
            label="Thứ tự hiển thị"
            type="number"
            value={formData.display_order}
            onChange={(event) =>
              setFormData({ ...formData, display_order: Number(event.target.value) })
            }
          />
          <div>
            <label className="mb-2 block text-sm font-medium">Ảnh danh mục</label>
            <ImageUploader
              usage="category"
              value={formData.image_url}
              aspect="landscape"
              onUploaded={(url) => setFormData((current) => ({ ...current, image_url: url }))}
              onClear={() => setFormData((current) => ({ ...current, image_url: '' }))}
            />
            <div className="mt-3">
              <Input
                label="Hoặc dán URL ảnh"
                value={formData.image_url}
                onChange={(event) => setFormData({ ...formData, image_url: event.target.value })}
                placeholder="https://..."
                maxLength={255}
              />
            </div>
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">Mô tả</label>
            <textarea
              value={formData.description}
              onChange={(event) => setFormData({ ...formData, description: event.target.value })}
              rows={4}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>
          <label className="flex items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              checked={formData.is_active}
              onChange={(event) => setFormData({ ...formData, is_active: event.target.checked })}
            />
            Hiển thị danh mục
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
