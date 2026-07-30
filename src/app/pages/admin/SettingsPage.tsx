import { useEffect, useState } from 'react'
import type { SiteSettings } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { ImageUploader } from '../../components/shared/ImageUploader'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'
import { notifyBootstrapUpdated } from '../../utils/events'

export function SettingsPage() {
  const [settings, setSettings] = useState<SiteSettings>({
    site_name: '',
    site_logo: '',
    site_description: '',
    contact_phone: '',
    contact_email: '',
    contact_address: '',
    facebook_url: '',
    instagram_url: '',
    youtube_url: '',
    hero_title: '',
    hero_subtitle: '',
  })
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await adminService.settings()
        setSettings(response.settings)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải cấu hình website.'))
      } finally {
        setLoading(false)
      }
    }
    void load()
  }, [])

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setMessage('')
    setError('')

    try {
      await adminService.updateSettings(settings)
      notifyBootstrapUpdated()
      setMessage('Đã lưu cấu hình website.')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể lưu cấu hình website.'))
    }
  }

  if (loading) return <PageLoader />

  return (
    <form onSubmit={submit} className="rounded-[2rem] bg-white p-8 shadow-sm">
      <div className="grid gap-8 xl:grid-cols-2">
        <div className="space-y-4">
          <h2 className="text-xl font-bold text-slate-900">Thông tin chung</h2>
          <Input
            label="Tên website"
            value={settings.site_name || ''}
            onChange={(event) => setSettings({ ...settings, site_name: event.target.value })}
          />
          <div>
            <label className="mb-2 block text-sm font-medium">Logo</label>
            <ImageUploader
              usage="logo"
              value={settings.site_logo}
              aspect="square"
              onUploaded={(url) => setSettings((current) => ({ ...current, site_logo: url }))}
              onClear={() => setSettings((current) => ({ ...current, site_logo: '' }))}
            />
            <div className="mt-3">
              <Input
                label="Hoặc dán URL ảnh"
                value={settings.site_logo || ''}
                onChange={(event) => setSettings({ ...settings, site_logo: event.target.value })}
                maxLength={255}
              />
            </div>
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">Mô tả website</label>
            <textarea
              value={settings.site_description || ''}
              onChange={(event) =>
                setSettings({ ...settings, site_description: event.target.value })
              }
              rows={4}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>
          <Input
            label="Tiêu đề hero"
            value={settings.hero_title || ''}
            onChange={(event) => setSettings({ ...settings, hero_title: event.target.value })}
          />
          <div>
            <label className="mb-1 block text-sm font-medium">Mô tả hero</label>
            <textarea
              value={settings.hero_subtitle || ''}
              onChange={(event) => setSettings({ ...settings, hero_subtitle: event.target.value })}
              rows={4}
              className="w-full rounded-lg border px-4 py-2"
            />
          </div>
        </div>

        <div className="space-y-4">
          <h2 className="text-xl font-bold text-slate-900">Liên hệ và mạng xã hội</h2>
          <Input
            label="Số điện thoại"
            value={settings.contact_phone || ''}
            onChange={(event) => setSettings({ ...settings, contact_phone: event.target.value })}
          />
          <Input
            label="Email"
            value={settings.contact_email || ''}
            onChange={(event) => setSettings({ ...settings, contact_email: event.target.value })}
          />
          <Input
            label="Địa chỉ"
            value={settings.contact_address || ''}
            onChange={(event) => setSettings({ ...settings, contact_address: event.target.value })}
          />
          <Input
            label="Facebook"
            value={settings.facebook_url || ''}
            onChange={(event) => setSettings({ ...settings, facebook_url: event.target.value })}
          />
          <Input
            label="Instagram"
            value={settings.instagram_url || ''}
            onChange={(event) => setSettings({ ...settings, instagram_url: event.target.value })}
          />
          <Input
            label="Youtube"
            value={settings.youtube_url || ''}
            onChange={(event) => setSettings({ ...settings, youtube_url: event.target.value })}
          />
        </div>
      </div>

      {message && (
        <div className="mt-6 rounded-2xl bg-green-50 p-4 text-sm text-green-700">{message}</div>
      )}
      {error && <div className="mt-6 rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}

      <div className="mt-6">
        <Button type="submit" size="lg">
          Lưu cấu hình
        </Button>
      </div>
    </form>
  )
}
