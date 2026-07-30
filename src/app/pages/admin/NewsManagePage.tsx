import { useEffect, useState } from 'react'
import { Edit, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { NewsArticle } from '../../../types'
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
  excerpt: '',
  content: '',
  thumbnail_url: '',
  status: 'draft' as NewsArticle['status'],
}

export function NewsManagePage() {
  const [articles, setArticles] = useState<NewsArticle[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [editingArticle, setEditingArticle] = useState<NewsArticle | null>(null)
  const [isModalOpen, setIsModalOpen] = useState(false)
  const [formData, setFormData] = useState(emptyForm)

  const loadData = async () => {
    setLoading(true)
    try {
      const response = await adminService.news()
      setArticles(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải bài viết.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const openModal = (article?: NewsArticle) => {
    if (article) {
      setEditingArticle(article)
      setFormData({
        title: article.title,
        excerpt: article.excerpt || '',
        content: article.content || '',
        thumbnail_url: article.thumbnail_url || '',
        status: article.status,
      })
    } else {
      setEditingArticle(null)
      setFormData(emptyForm)
    }
    setIsModalOpen(true)
  }

  const closeModal = () => {
    setEditingArticle(null)
    setIsModalOpen(false)
    setFormData(emptyForm)
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    try {
      await adminService.saveNews(formData, editingArticle?.id)
      closeModal()
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể lưu bài viết.'))
    }
  }

  const deleteArticle = async (id: string) => {
    try {
      await adminService.deleteNews(id)
      notifyBootstrapUpdated()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa bài viết.'))
    }
  }

  const removeArticle = (id: string) => {
    toast.warning('Xác nhận xóa bài viết này?', {
      action: {
        label: 'Xóa',
        onClick: () => void deleteArticle(id),
      },
    })
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Quản lý tin tức</h2>
        <Button onClick={() => openModal()}>
          <Plus className="mr-2 h-4 w-4" />
          Thêm bài viết
        </Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        {articles.map((article) => (
          <div key={article.id} className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
            <img
              src={article.thumbnail_url || '/images/placeholder-news.svg'}
              alt={article.title}
              className="h-52 w-full object-cover"
            />
            <div className="p-5">
              <div className="flex items-start justify-between gap-4">
                <div>
                  <h3 className="text-xl font-bold text-slate-900">{article.title}</h3>
                  <p className="mt-2 text-sm text-slate-500">{article.excerpt}</p>
                </div>
                <span
                  className={`rounded-full px-3 py-1 text-xs font-semibold ${article.status === 'published' ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600'}`}
                >
                  {article.status === 'published' ? 'Published' : 'Draft'}
                </span>
              </div>
              <div className="mt-5 flex gap-2">
                <button
                  type="button"
                  onClick={() => openModal(article)}
                  className="flex-1 rounded-xl border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-600 hover:bg-blue-50"
                >
                  <Edit className="mr-1 inline h-4 w-4" />
                  Sửa
                </button>
                <button
                  type="button"
                  onClick={() => void removeArticle(article.id)}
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
        title={editingArticle ? 'Cập nhật bài viết' : 'Tạo bài viết mới'}
        maxWidth="2xl"
      >
        <form onSubmit={submit} className="space-y-4">
          <Input
            label="Tiêu đề"
            value={formData.title}
            onChange={(event) => setFormData({ ...formData, title: event.target.value })}
            required
          />
          <div>
            <label className="mb-2 block text-sm font-medium">Ảnh đại diện</label>
            <ImageUploader
              usage="news"
              value={formData.thumbnail_url}
              aspect="landscape"
              onUploaded={(url) => setFormData((current) => ({ ...current, thumbnail_url: url }))}
              onClear={() => setFormData((current) => ({ ...current, thumbnail_url: '' }))}
            />
            <div className="mt-3">
              <Input
                label="Hoặc dán URL ảnh"
                value={formData.thumbnail_url}
                onChange={(event) =>
                  setFormData({ ...formData, thumbnail_url: event.target.value })
                }
                maxLength={255}
              />
            </div>
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">Tóm tắt</label>
            <textarea
              value={formData.excerpt}
              onChange={(event) => setFormData({ ...formData, excerpt: event.target.value })}
              rows={3}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">Nội dung</label>
            <textarea
              value={formData.content}
              onChange={(event) => setFormData({ ...formData, content: event.target.value })}
              rows={8}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">Trạng thái</label>
            <select
              value={formData.status}
              onChange={(event) =>
                setFormData({ ...formData, status: event.target.value as 'draft' | 'published' })
              }
              className="w-full rounded-lg border px-4 py-2"
            >
              <option value="draft">Draft</option>
              <option value="published">Published</option>
            </select>
          </div>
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
