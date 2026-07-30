import { useEffect, useState } from 'react'
import { useAuth } from '../../../contexts/AuthContext'
import { accountService } from '../../services/account'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { getErrorMessage } from '../../utils/error'
import { PageLoader } from '../../components/shared/PageLoader'

export function ProfilePage() {
  const { user, refreshProfile, changePassword } = useAuth()
  const [profile, setProfile] = useState({
    full_name: user?.full_name || '',
    phone: user?.phone || '',
  })
  const [passwordForm, setPasswordForm] = useState({ current: '', next: '' })
  const [loading, setLoading] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    if (user) {
      setProfile({ full_name: user.full_name, phone: user.phone || '' })
    }
  }, [user])

  if (!user) {
    return <PageLoader message="Đang tải hồ sơ..." />
  }

  const saveProfile = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setMessage('')

    try {
      await accountService.updateProfile(profile)
      await refreshProfile()
      setMessage('Đã cập nhật thông tin cá nhân.')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể cập nhật hồ sơ.'))
    } finally {
      setLoading(false)
    }
  }

  const savePassword = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setMessage('')

    try {
      await changePassword(passwordForm.current, passwordForm.next)
      setPasswordForm({ current: '', next: '' })
      setMessage('Đổi mật khẩu thành công.')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể đổi mật khẩu.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <form onSubmit={saveProfile} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h1 className="text-3xl font-bold text-slate-900">Thông tin cá nhân</h1>
        <div className="mt-6 space-y-4">
          <Input
            label="Họ và tên"
            value={profile.full_name}
            onChange={(event) => setProfile({ ...profile, full_name: event.target.value })}
            required
          />
          <Input label="Email" value={user.email} disabled />
          <Input
            label="Số điện thoại"
            value={profile.phone}
            onChange={(event) => setProfile({ ...profile, phone: event.target.value })}
          />
          <Button type="submit" size="lg" disabled={loading}>
            Lưu thay đổi
          </Button>
        </div>
      </form>

      <form onSubmit={savePassword} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h2 className="text-3xl font-bold text-slate-900">Đổi mật khẩu</h2>
        <div className="mt-6 space-y-4">
          <Input
            label="Mật khẩu hiện tại"
            type="password"
            value={passwordForm.current}
            onChange={(event) => setPasswordForm({ ...passwordForm, current: event.target.value })}
            required
          />
          <Input
            label="Mật khẩu mới"
            type="password"
            value={passwordForm.next}
            onChange={(event) => setPasswordForm({ ...passwordForm, next: event.target.value })}
            required
          />
          <Button type="submit" size="lg" disabled={loading}>
            Cập nhật mật khẩu
          </Button>
        </div>
      </form>

      {message && (
        <div className="rounded-2xl bg-green-50 p-4 text-sm text-green-700">{message}</div>
      )}
      {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}
    </div>
  )
}
