import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { ShieldCheck } from 'lucide-react'
import { useAdminAuth } from '../../../contexts/AdminAuthContext'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { getErrorMessage } from '../../utils/error'

export function AdminLoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { adminUser, loginAdmin } = useAdminAuth()
  const [formData, setFormData] = useState({ email: '', password: '' })
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    if (adminUser) {
      navigate('/admin', { replace: true })
    }
  }, [adminUser, navigate])

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setLoading(true)
    setError('')

    try {
      await loginAdmin(formData.email, formData.password)
      navigate((location.state as { from?: string } | null)?.from || '/admin', { replace: true })
    } catch (err) {
      setError(getErrorMessage(err, 'Đăng nhập quản trị thất bại.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
      <div className="w-full max-w-md rounded-[2rem] bg-white p-8 shadow-sm">
        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-600 text-white">
          <ShieldCheck className="h-7 w-7" />
        </div>
        <p className="mt-6 text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
          Admin Control
        </p>
        <h1 className="mt-3 text-3xl font-bold text-slate-900">Đăng nhập quản trị</h1>
        <p className="mt-2 text-sm text-slate-500">
          Dùng tài khoản admin để quản lý sản phẩm, đơn hàng và nội dung website.
        </p>

        <form onSubmit={submit} className="mt-8 space-y-4">
          {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}
          <Input
            label="Email admin"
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
            {loading ? 'Đang đăng nhập...' : 'Đăng nhập admin'}
          </Button>
        </form>

        <div className="mt-6 flex items-center justify-between text-sm">
          <Link to="/" className="text-slate-500 hover:text-blue-600">
            Về website
          </Link>
          <Link to="/login" className="text-blue-600 hover:underline">
            Đăng nhập khách hàng
          </Link>
        </div>
      </div>
    </div>
  )
}
