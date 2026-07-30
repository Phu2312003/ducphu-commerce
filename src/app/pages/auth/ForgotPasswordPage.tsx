import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { useAuth } from '../../../contexts/AuthContext'
import { Input } from '../../components/shared/Input'
import { Button } from '../../components/shared/Button'
import { getErrorMessage } from '../../utils/error'

export function ForgotPasswordPage() {
  const { forgotPassword, resetPassword } = useAuth()
  const [searchParams] = useSearchParams()
  const [email, setEmail] = useState('')
  const [token, setToken] = useState(searchParams.get('token') || '')
  const [password, setPassword] = useState('')
  const [loading, setLoading] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const requestReset = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setMessage('')

    try {
      const response = await forgotPassword(email)
      if (response.reset_token) {
        setToken(response.reset_token)
      }
      setMessage(
        response.reset_token
          ? 'Yêu cầu đặt lại mật khẩu đã được tạo. Trong môi trường local, token được hiển thị ngay bên dưới.'
          : 'Nếu email tồn tại trong hệ thống, hướng dẫn đặt lại mật khẩu đã được gửi.'
      )
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tạo yêu cầu đặt lại mật khẩu.'))
    } finally {
      setLoading(false)
    }
  }

  const submitReset = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setMessage('')

    try {
      await resetPassword(token, password)
      setMessage('Đặt lại mật khẩu thành công. Bạn có thể đăng nhập với mật khẩu mới.')
      setPassword('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể đặt lại mật khẩu.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <form onSubmit={requestReset} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h1 className="text-3xl font-bold text-slate-900">Quên mật khẩu</h1>
        <p className="mt-2 text-sm text-slate-500">Nhập email để tạo yêu cầu đặt lại mật khẩu.</p>
        <div className="mt-6 space-y-4">
          <Input
            label="Email"
            type="email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            required
          />
          <Button type="submit" size="lg" className="w-full" disabled={loading}>
            {loading ? 'Đang xử lý...' : 'Gửi yêu cầu'}
          </Button>
        </div>
      </form>

      <form onSubmit={submitReset} className="rounded-[2rem] bg-white p-8 shadow-sm">
        <h2 className="text-3xl font-bold text-slate-900">Đặt lại mật khẩu</h2>
        <p className="mt-2 text-sm text-slate-500">Dùng token nhận được để đặt mật khẩu mới.</p>
        <div className="mt-6 space-y-4">
          <Input
            label="Reset token"
            value={token}
            onChange={(event) => setToken(event.target.value)}
            required
          />
          <Input
            label="Mật khẩu mới"
            type="password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            required
          />
          <Button type="submit" size="lg" className="w-full" disabled={loading}>
            {loading ? 'Đang cập nhật...' : 'Đặt lại mật khẩu'}
          </Button>
          {message && (
            <div className="rounded-2xl bg-green-50 p-4 text-sm text-green-700">{message}</div>
          )}
          {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}
        </div>
      </form>
    </div>
  )
}
