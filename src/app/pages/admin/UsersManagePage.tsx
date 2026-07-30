import { useEffect, useState } from 'react'
import { Edit, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import type { User } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { Modal } from '../../components/shared/Modal'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'

const emptyForm = {
  full_name: '',
  email: '',
  phone: '',
  password: '',
  role: 'user',
  is_active: true,
}

export function UsersManagePage() {
  const [users, setUsers] = useState<User[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [editingUser, setEditingUser] = useState<User | null>(null)
  const [isModalOpen, setIsModalOpen] = useState(false)
  const [formData, setFormData] = useState(emptyForm)

  const loadData = async () => {
    setLoading(true)
    try {
      const response = await adminService.users()
      setUsers(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải danh sách tài khoản.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const openModal = (user?: User) => {
    if (user) {
      setEditingUser(user)
      setFormData({
        full_name: user.full_name,
        email: user.email,
        phone: user.phone || '',
        password: '',
        role: user.role,
        is_active: user.is_active ?? true,
      })
    } else {
      setEditingUser(null)
      setFormData(emptyForm)
    }
    setIsModalOpen(true)
  }

  const closeModal = () => {
    setEditingUser(null)
    setIsModalOpen(false)
    setFormData(emptyForm)
  }

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()

    try {
      if (editingUser) {
        await adminService.updateUser(editingUser.id, formData)
      } else {
        await adminService.createUser(formData)
      }
      closeModal()
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể lưu tài khoản.'))
    }
  }

  const deleteUser = async (user: User) => {
    if (
      !window.confirm(
        `Xóa tài khoản ${user.email}? Chỉ tài khoản chưa có dữ liệu liên quan mới được xóa thật.`
      )
    ) {
      return
    }

    try {
      await adminService.deleteUser(user.id)
      toast.success('Đã xóa tài khoản.')
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể xóa tài khoản.'))
    }
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-bold text-slate-900">Quản lý tài khoản</h2>
        <Button onClick={() => openModal()} className="shrink-0">
          <Plus className="h-4 w-4" />
          <span>Thêm tài khoản</span>
        </Button>
      </div>

      <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-500">
              <tr>
                <th className="px-6 py-4">Họ tên</th>
                <th className="px-6 py-4">Email</th>
                <th className="px-6 py-4">SĐT</th>
                <th className="px-6 py-4">Role</th>
                <th className="px-6 py-4">Trạng thái</th>
                <th className="px-6 py-4 text-right">Thao tác</th>
              </tr>
            </thead>
            <tbody>
              {users.map((user) => (
                <tr key={user.id} className="border-t border-slate-100">
                  <td className="px-6 py-4 font-semibold text-slate-900">{user.full_name}</td>
                  <td className="px-6 py-4">{user.email}</td>
                  <td className="px-6 py-4">{user.phone}</td>
                  <td className="px-6 py-4">{user.role_label || user.role}</td>
                  <td className="px-6 py-4">
                    <span
                      className={`rounded-full px-3 py-1 text-xs font-semibold ${user.is_active ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600'}`}
                    >
                      {user.is_active ? 'Hoạt động' : 'Khóa'}
                    </span>
                  </td>
                  <td className="px-6 py-4">
                    <div className="flex justify-end gap-2">
                      <button
                        type="button"
                        onClick={() => openModal(user)}
                        className="rounded-xl p-2 text-blue-600 hover:bg-blue-50"
                      >
                        <Edit className="h-4 w-4" />
                      </button>
                      <button
                        type="button"
                        onClick={() => void deleteUser(user)}
                        className="rounded-xl p-2 text-red-600 hover:bg-red-50"
                        aria-label="Xóa tài khoản"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <Modal
        isOpen={isModalOpen}
        onClose={closeModal}
        title={editingUser ? 'Cập nhật tài khoản' : 'Thêm tài khoản'}
      >
        <form onSubmit={submit} className="space-y-4">
          <Input
            label="Họ tên"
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
            disabled={!!editingUser}
          />
          <Input
            label="Số điện thoại"
            value={formData.phone}
            onChange={(event) => setFormData({ ...formData, phone: event.target.value })}
          />
          <Input
            label={editingUser ? 'Mật khẩu mới (nếu đổi)' : 'Mật khẩu'}
            type="password"
            value={formData.password}
            onChange={(event) => setFormData({ ...formData, password: event.target.value })}
            required={!editingUser}
          />
          <div className="grid gap-4 md:grid-cols-2">
            <div>
              <label className="mb-1 block text-sm font-medium">Role</label>
              <select
                value={formData.role}
                onChange={(event) =>
                  setFormData({ ...formData, role: event.target.value as 'user' | 'admin' })
                }
                className="w-full rounded-lg border px-4 py-2"
              >
                <option value="user">User</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <label className="flex items-center gap-2 text-sm font-medium">
              <input
                type="checkbox"
                checked={formData.is_active}
                onChange={(event) => setFormData({ ...formData, is_active: event.target.checked })}
              />
              Tài khoản hoạt động
            </label>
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
