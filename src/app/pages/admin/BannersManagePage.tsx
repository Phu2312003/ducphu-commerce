import { useEffect, useState } from 'react'
import { Edit, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { Banner } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { ImageUploader } from '../../components/shared/ImageUploader'
import { Input } from '../../components/shared/Input'
import { Modal } from '../../components/shared/Modal'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'
import { notifyBootstrapUpdated } from '../../utils/events'

const emptyForm = {
  title: '',
  subtitle: '',
  image_url: '',
  link_url: '',
  position: 'home_hero',
  display_order: 0,
  is_active: true,
}

export function BannersManagePage() {
  const [banners, setBanners] = useState<Banner[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [editingBanner, setEditingBanner] = useState<Banner | null>(null)
  const [isModalOpen, setIsModalOpen] = useState(false)
  const [formData, setFormData] = useState(emptyForm)

  const loadData = async () => {
    setLoading(true)
    try {
      const response = await adminService.banners()
      setBanners(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải banner.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const openModal = (banner?: Banner) => {
    if (banner) {
      setEditingBanner(banner)
      setFormData({
        title: banner.title || '',
        subtitle: banner.subtitle || '',
        image_url: banner.image_url,
        link_url: banner.link_url || '',
        position: banner.position || 'home_hero',
        display_order: banner.display_order,
        is_active: banner.is_active,
      })
    } else {
      setEditingBanner(null)
      setFormData({ ...emptyForm, display_order: banners.length + 1 })
    }
    setIsModalOpen(true)
  }

  const closeModal = () => {
    setEditingBanner(null)
    setIsModalOpen(false)
    setFormData(emptyForm)
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    try {
      await adminService.saveBanner(formData, editingBanner?.id)
      closeModal()
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể lưu banner.'))
    }
  }

  const deleteBanner = async (id: string) => {
    try {
      await adminService.deleteBanner(id)
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa banner.'))
    }
  }

  const removeBanner = (id: string) => {
    toast.warning('Xác nhận xóa banner này?', {
      action: {
        label: 'Xóa',
        onClick: () => void deleteBanner(id),
      },
    })
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Banner & slider trang chủ</h2>
        <Button onClick={() => openModal()}>
          <Plus className="mr-2 h-4 w-4" />
          Thêm banner
        </Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        {banners.map((banner) => (
          <div key={banner.id} className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
            <img
              src={banner.image_url}
              alt={banner.title || 'Banner'}
              className="h-56 w-full object-cover"
            />
            <div className="p-5">
              <div className="flex items-start justify-between gap-4">
                <div>
                  <h3 className="text-xl font-bold text-slate-900">
                    {banner.title || 'Banner không tiêu đề'}
                  </h3>
                  <p className="mt-2 text-sm text-slate-500">{banner.subtitle}</p>
                </div>
                <span
                  className={`rounded-full px-3 py-1 text-xs font-semibold ${banner.is_active ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600'}`}
                >
                  {banner.is_active ? 'Hiển thị' : 'Ẩn'}
                </span>
              </div>
              <p className="mt-4 text-xs uppercase tracking-[0.2em] text-slate-400">
                Vị trí {banner.position}
              </p>
              <div className="mt-5 flex gap-2">
                <button
                  type="button"
                  onClick={() => openModal(banner)}
                  className="flex-1 rounded-xl border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-600 hover:bg-blue-50"
                >
                  <Edit className="mr-1 inline h-4 w-4" />
                  Sửa
                </button>
                <button
                  type="button"
                  onClick={() => void removeBanner(banner.id)}
                  className="flex-1 rounded-xl border border-red-200 px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50"
                >
                  <Trash2 className="mr-1 inline h-4 w-4" />
                  Xóa
                </button>
              </div>
            </div>
          </div>
        ))}
      </div>

      <Modal
        isOpen={isModalOpen}
        onClose={closeModal}
        title={editingBanner ? 'Cập nhật banner' : 'Thêm banner'}
      >
        <form onSubmit={submit} className="space-y-4">
          <Input
            label="Tiêu đề"
            value={formData.title}
            onChange={(event) => setFormData({ ...formData, title: event.target.value })}
          />
          <Input
            label="Phụ đề"
            value={formData.subtitle}
            onChange={(event) => setFormData({ ...formData, subtitle: event.target.value })}
          />
          <div>
            <label className="mb-2 block text-sm font-medium">Ảnh banner</label>
            <ImageUploader
              usage="banner"
              value={formData.image_url}
              aspect="banner"
              onUploaded={(url) => setFormData((current) => ({ ...current, image_url: url }))}
              onClear={() => setFormData((current) => ({ ...current, image_url: '' }))}
            />
            <div className="mt-3">
              <Input
                label="Hoặc dán URL ảnh *"
                value={formData.image_url}
                onChange={(event) => setFormData({ ...formData, image_url: event.target.value })}
                maxLength={255}
                required
              />
            </div>
          </div>
          <Input
            label="Link điều hướng"
            value={formData.link_url}
            onChange={(event) => setFormData({ ...formData, link_url: event.target.value })}
          />
          <div className="grid gap-4 md:grid-cols-2">
            <Input
              label="Vị trí"
              value={formData.position}
              onChange={(event) => setFormData({ ...formData, position: event.target.value })}
            />
            <Input
              label="Thứ tự"
              type="number"
              value={formData.display_order}
              onChange={(event) =>
                setFormData({ ...formData, display_order: Number(event.target.value) })
              }
            />
          </div>
          <label className="flex items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              checked={formData.is_active}
              onChange={(event) => setFormData({ ...formData, is_active: event.target.checked })}
            />
            Hiển thị banner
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
