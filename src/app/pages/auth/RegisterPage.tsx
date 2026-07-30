import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useAuth } from '../../../contexts/AuthContext'
import { Input } from '../../components/shared/Input'
import { Button } from '../../components/shared/Button'
import { getErrorMessage } from '../../utils/error'

export function RegisterPage() {
  const navigate = useNavigate()
  const { register } = useAuth()
  const [formData, setFormData] = useState({
    full_name: '',
    email: '',
    phone: '',
    password: '',
    confirmPassword: '',
  })
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    setError('')

    if (formData.password !== formData.confirmPassword) {
      setError('Mật khẩu xác nhận không khớp.')
      return
    }

    setLoading(true)
    try {
      await register(formData.email, formData.password, formData.full_name, formData.phone)
      navigate('/')
    } catch (err) {
      setError(getErrorMessage(err, 'Đăng ký thất bại.'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="mx-auto max-w-md rounded-[2rem] bg-white p-8 shadow-sm">
      <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
        Tài khoản mới
      </p>
      <h1 className="mt-3 text-3xl font-bold text-slate-900">Đăng ký thành viên</h1>
      <form onSubmit={submit} className="mt-8 space-y-4">
        {error && <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-600">{error}</div>}
        <Input
          label="Họ và tên"
          value={formData.full_name}
          onChange={(event) => setFormData({ ...formData, full_name: event.target.value })}
          required
        />
        <Input
          label="Email"
          type="email"
          value={formData.email}
          onChange={(event) => setFormData({ ...formData, email: event.target.value })}
          required
        />
        <Input
          label="Số điện thoại"
          value={formData.phone}
          onChange={(event) => setFormData({ ...formData, phone: event.target.value })}
        />
        <Input
          label="Mật khẩu"
          type="password"
          value={formData.password}
          onChange={(event) => setFormData({ ...formData, password: event.target.value })}
          required
        />
        <Input
          label="Xác nhận mật khẩu"
          type="password"
          value={formData.confirmPassword}
          onChange={(event) => setFormData({ ...formData, confirmPassword: event.target.value })}
          required
        />
        <Button type="submit" size="lg" className="w-full" disabled={loading}>
          {loading ? 'Đang tạo tài khoản...' : 'Đăng ký'}
        </Button>
      </form>
      <p className="mt-6 text-sm text-slate-500">
        Đã có tài khoản?{' '}
        <Link to="/login" className="text-blue-600 hover:underline">
          Đăng nhập ngay
        </Link>
      </p>
    </div>
  )
}
