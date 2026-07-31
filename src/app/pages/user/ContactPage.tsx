import { ExternalLink, Github, Mail, MapPin, Phone } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSite } from '../../../contexts/SiteContext'
import type { PageContent } from '../../../types'
import { developerProfile, resolveDeveloperContact } from '../../data/developerProfile'
import { storefrontService } from '../../services/storefront'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'

export function ContactPage() {
  const { bootstrap } = useSite()
  const contact = resolveDeveloperContact(bootstrap?.settings)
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
            {page?.title || `Liên hệ với ${developerProfile.name}`}
          </h1>
          <p className="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600">
            {page?.summary ||
              'Trao đổi về cơ hội Full-stack, dự án DucPhu Commerce hoặc các nội dung kỹ thuật liên quan.'}
          </p>
          {page?.content && (
            <p className="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600">
              {page.content}
            </p>
          )}

          <div className="mt-7 grid gap-4 border-t border-slate-200 pt-6 text-sm text-slate-700">
            <a
              href={contact.phone.href}
              className="flex items-center gap-3 transition hover:text-blue-600"
            >
              <Phone className="h-4 w-4 text-blue-600" /> {contact.phone.display}
            </a>
            <a
              href={`mailto:${contact.email}`}
              className="flex items-center gap-3 transition hover:text-blue-600"
            >
              <Mail className="h-4 w-4 text-blue-600" /> {contact.email}
            </a>
            <p className="flex items-center gap-3">
              <MapPin className="h-4 w-4 text-blue-600" /> {contact.location}
            </p>
            <a
              href={developerProfile.githubUrl}
              target="_blank"
              rel="noreferrer"
              className="flex items-center gap-3 transition hover:text-blue-600"
            >
              <Github className="h-4 w-4 text-blue-600" /> GitHub
              <ExternalLink className="h-3.5 w-3.5" />
            </a>
            <a
              href={developerProfile.portfolioUrl}
              target="_blank"
              rel="noreferrer"
              className="flex items-center gap-3 transition hover:text-blue-600"
            >
              <ExternalLink className="h-4 w-4 text-blue-600" /> Portfolio cá nhân
            </a>
          </div>
        </div>
      </div>

      <form onSubmit={submit} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h2 className="text-2xl font-bold text-slate-900">Gửi tin nhắn</h2>
        <p className="mt-2 text-sm leading-6 text-slate-500">
          Nội dung được lưu trong Admin CMS để theo dõi và phản hồi.
        </p>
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
