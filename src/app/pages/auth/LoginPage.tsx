import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { useAuth } from '../../../contexts/AuthContext'
import { Input } from '../../components/shared/Input'
import { Button } from '../../components/shared/Button'
import { getErrorMessage } from '../../utils/error'

export function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { login } = useAuth()
  const [formData, setFormData] = useState({ email: '', password: '' })
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')

    try {
      await login(formData.email, formData.password)
      navigate((location.state as { from?: string } | null)?.from || '/')
    } catch (err) {
      setError(getErrorMessage(err, 'Đăng nhập thất bại.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="mx-auto max-w-md rounded-[2rem] bg-white p-8 shadow-sm">
      <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">Xin chào</p>
      <h1 className="mt-3 text-3xl font-bold text-slate-900">Đăng nhập tài khoản</h1>
      <p className="mt-2 text-sm text-slate-500">
        Theo dõi đơn hàng, lưu lịch sử mua sắm và quản lý thông tin cá nhân.
      </p>

      <form onSubmit={submit} className="mt-8 space-y-4">
        {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}
        <Input
          label="Email"
          type="email"
          value={formData.email}
          onChange={(event) => setFormData({ ...formData, email: event.target.value })}
          required
        />
        <Input
          label="Mật khẩu"
          type="password"
          value={formData.password}
          onChange={(event) => setFormData({ ...formData, password: event.target.value })}
          required
        />

        <Button type="submit" size="lg" className="w-full" disabled={loading}>
          {loading ? 'Đang đăng nhập...' : 'Đăng nhập'}
        </Button>
      </form>

      <div className="mt-6 flex items-center justify-between text-sm text-slate-500">
        <Link to="/forgot-password" className="text-blue-600 hover:underline">
          Quên mật khẩu?
        </Link>
        <Link to="/register" className="text-blue-600 hover:underline">
          Tạo tài khoản mới
        </Link>
      </div>
    </div>
  )
}
