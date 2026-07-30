import { useEffect, useState } from 'react'
import type { PageContent } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'

export function ContactPage() {
  const [page, setPage] = useState<PageContent | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [formData, setFormData] = useState({
    name: '',
    email: '',
    phone: '',
    subject: '',
    message: '',
  })

  useEffect(() => {
    const load = async () => {
      try {
        const response = await storefrontService.page('contact')
        setPage(response.page)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải trang liên hệ.'))
      } finally {
        setLoading(false)
      }
    }
    void load()
  }, [])

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setError('')
    setSuccess('')

    try {
      await storefrontService.contact(formData)
      setSuccess('Yêu cầu liên hệ đã được gửi thành công.')
      setFormData({ name: '', email: '', phone: '', subject: '', message: '' })
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể gửi liên hệ.'))
    }
  }

  if (loading) return <PageLoader />

  return (
    <div className="grid gap-6 lg:grid-cols-[0.9fr_1.1fr]">
      <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
        {page?.banner_url && (
          <img src={page.banner_url} alt={page.title} className="h-72 w-full object-cover" />
        )}
        <div className="p-8">
          <h1 className="text-3xl font-bold text-slate-900">
            {page?.title || 'Liên hệ với chúng tôi'}
          </h1>
          <p className="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600">
            {page?.summary || page?.content}
          </p>
        </div>
      </div>

      <form onSubmit={submit} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h2 className="text-2xl font-bold text-slate-900">Gửi yêu cầu tư vấn</h2>
        <div className="mt-6 grid gap-4 md:grid-cols-2">
          <Input
            label="Họ và tên"
            value={formData.name}
            onChange={(event) => setFormData({ ...formData, name: event.target.value })}
            required
          />
          <Input
            label="Số điện thoại"
            value={formData.phone}
            onChange={(event) => setFormData({ ...formData, phone: event.target.value })}
          />
          <Input
            label="Email"
            type="email"
            value={formData.email}
            onChange={(event) => setFormData({ ...formData, email: event.target.value })}
          />
          <Input
            label="Chủ đề"
            value={formData.subject}
            onChange={(event) => setFormData({ ...formData, subject: event.target.value })}
          />
          <div className="md:col-span-2">
            <label className="mb-2 block text-sm font-medium text-slate-700">Nội dung</label>
            <textarea
              value={formData.message}
              onChange={(event) => setFormData({ ...formData, message: event.target.value })}
              rows={5}
              className="w-full rounded-2xl border border-slate-200 px-4 py-3 outline-none focus:border-blue-500"
              required
            />
          </div>
        </div>

        {success && (
          <div className="mt-4 rounded-2xl bg-green-50 p-4 text-sm text-green-700">{success}</div>
        )}
        {error && (
          <div className="mt-4 rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>
        )}

        <Button type="submit" size="lg" className="mt-6">
          Gửi liên hệ
        </Button>
      </form>
    </div>
  )
}
