import { useEffect, useState } from 'react'
import type { PageContent } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { ImageUploader } from '../../components/shared/ImageUploader'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'
import { notifyBootstrapUpdated } from '../../utils/events'

const pageOptions = [
  { slug: 'about', label: 'Trang giới thiệu' },
  { slug: 'contact', label: 'Trang liên hệ' },
]

export function PagesManagePage() {
  const [activeSlug, setActiveSlug] = useState<'about' | 'contact'>('about')
  const [page, setPage] = useState<PageContent | null>(null)
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const loadPage = async (slug: 'about' | 'contact') => {
    setLoading(true)
    try {
      const response = await adminService.page(slug)
      setPage(
        response.page || {
          slug,
          title: '',
          summary: '',
          content: '',
          banner_url: '',
          is_active: true,
        }
      )
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải nội dung trang.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadPage(activeSlug)
  }, [activeSlug])

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    if (!page) return
    setMessage('')
    setError('')
    try {
      await adminService.updatePage(activeSlug, page)
      notifyBootstrapUpdated()
      setMessage('Đã lưu nội dung trang.')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể lưu nội dung trang.'))
    }
  }

  if (loading) return <PageLoader />
  if (!page) return null

  return (
    <form onSubmit={submit} className="space-y-6 rounded-[2rem] bg-white p-8 shadow-sm">
      <div className="flex flex-wrap gap-3">
        {pageOptions.map((option) => (
          <button
            key={option.slug}
            type="button"
            onClick={() => setActiveSlug(option.slug as 'about' | 'contact')}
            className={`rounded-full px-4 py-2 text-sm font-semibold ${activeSlug === option.slug ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600'}`}
          >
            {option.label}
          </button>
        ))}
      </div>

      <Input
        label="Tiêu đề"
        value={page.title}
        onChange={(event) => setPage({ ...page, title: event.target.value })}
        required
      />
      <Input
        label="Tóm tắt"
        value={page.summary || ''}
        onChange={(event) => setPage({ ...page, summary: event.target.value })}
      />
      <div>
        <label className="mb-2 block text-sm font-medium">Banner</label>
        <ImageUploader
          usage="page"
          value={page.banner_url}
          aspect="banner"
          onUploaded={(url) =>
            setPage((current) => (current ? { ...current, banner_url: url } : current))
          }
          onClear={() => setPage((current) => (current ? { ...current, banner_url: '' } : current))}
        />
        <div className="mt-3">
          <Input
            label="Hoặc dán URL ảnh"
            value={page.banner_url || ''}
            onChange={(event) => setPage({ ...page, banner_url: event.target.value })}
            maxLength={255}
          />
        </div>
      </div>
      <div>
        <label className="mb-1 block text-sm font-medium">Nội dung</label>
        <textarea
          value={page.content || ''}
          onChange={(event) => setPage({ ...page, content: event.target.value })}
          rows={12}
          className="w-full rounded-lg border px-4 py-2"
        />
      </div>
      <label className="flex items-center gap-2 text-sm font-medium">
        <input
          type="checkbox"
          checked={page.is_active}
          onChange={(event) => setPage({ ...page, is_active: event.target.checked })}
        />
        Hiển thị trang ngoài website
      </label>

      {message && (
        <div className="rounded-2xl bg-green-50 p-4 text-sm text-green-700">{message}</div>
      )}
      {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}

      <Button type="submit" size="lg">
        Lưu nội dung
      </Button>
    </form>
  )
}
