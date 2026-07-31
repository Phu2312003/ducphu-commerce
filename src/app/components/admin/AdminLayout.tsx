import type { ReactNode } from 'react'
import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import {
  Activity,
  Bell,
  FileText,
  FolderOpen,
  Image,
  LayoutDashboard,
  LogOut,
  Menu,
  MessageSquare,
  Package,
  Settings,
  ShoppingBag,
  Users,
  X,
} from 'lucide-react'
import { useAdminAuth } from '../../../contexts/AdminAuthContext'
import { useAuth } from '../../../contexts/AuthContext'
import { useSite } from '../../../contexts/SiteContext'
import { adminService } from '../../services/admin'

const menuItems = [
  { path: '/admin', label: 'Dashboard', icon: LayoutDashboard, exact: true },
  { path: '/admin/activity', label: 'Hoạt động', icon: Activity },
  { path: '/admin/products', label: 'Sản phẩm', icon: Package },
  { path: '/admin/categories', label: 'Danh mục', icon: FolderOpen },
  { path: '/admin/orders', label: 'Đơn hàng', icon: ShoppingBag },
  { path: '/admin/users', label: 'Tài khoản', icon: Users },
  { path: '/admin/news', label: 'Tin tức', icon: FileText },
  { path: '/admin/pages', label: 'Nội dung trang', icon: Bell },
  { path: '/admin/contacts', label: 'Liên hệ', icon: MessageSquare },
  { path: '/admin/banners', label: 'Banner', icon: Image },
  { path: '/admin/settings', label: 'Cấu hình', icon: Settings },
]

export function AdminLayout({ children }: { children: ReactNode }) {
  const location = useLocation()
  const navigate = useNavigate()
  const { logoutAdmin, adminUser } = useAdminAuth()
  const { logout } = useAuth()
  const { bootstrap } = useSite()
  const [mobileOpen, setMobileOpen] = useState(false)

  const activeTitle =
    menuItems.find((item) => item.path === location.pathname)?.label || 'Trang quản trị'

  const handleLogout = async () => {
    try {
      await adminService.logoutActivity()
    } catch {
      // Logout should still clear local admin session when audit fails.
    }

    logoutAdmin()
    navigate('/admin/login')
  }

  const handleViewWebsite = (onNavigate?: () => void) => {
    logout()
    onNavigate?.()
    window.location.assign('/')
  }

  const SidebarContent = ({ onNavigate }: { onNavigate?: () => void }) => (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="border-b border-slate-200 p-6">
        <button
          type="button"
          onClick={() => handleViewWebsite(onNavigate)}
          className="flex min-w-0 items-center gap-3 text-left"
        >
          {bootstrap?.settings.site_logo ? (
            <img
              src={bootstrap.settings.site_logo}
              alt={bootstrap.settings.site_name}
              className="h-12 w-12 shrink-0 rounded-2xl object-cover"
            />
          ) : (
            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-600 font-bold text-white">
              S
            </div>
          )}
          <div className="min-w-0">
            <p className="truncate font-bold text-blue-600">
              {bootstrap?.settings.site_name || 'DucPhu Commerce'}
            </p>
            <p className="truncate text-sm text-slate-500">Admin Control Center</p>
          </div>
        </button>
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto p-4">
        <div className="mb-4 rounded-2xl bg-slate-50 p-4">
          <p className="text-xs uppercase tracking-[0.2em] text-slate-500">Đăng nhập</p>
          <p className="mt-2 truncate font-semibold text-slate-900">{adminUser?.full_name}</p>
          <p className="truncate text-sm text-slate-500">{adminUser?.email}</p>
        </div>

        <nav className="grid gap-2">
          {menuItems.map((item) => {
            const Icon = item.icon
            const active = item.exact
              ? location.pathname === item.path
              : location.pathname.startsWith(item.path)

            return (
              <Link
                key={item.path}
                to={item.path}
                onClick={onNavigate}
                className={`flex items-center gap-3 rounded-2xl px-4 py-3 text-sm font-medium transition ${
                  active
                    ? 'bg-blue-600 text-white shadow-lg shadow-blue-100'
                    : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                <Icon className="h-5 w-5 shrink-0" />
                <span className="truncate">{item.label}</span>
              </Link>
            )
          })}
        </nav>
      </div>

      <div className="border-t border-slate-100 p-4">
        <button
          type="button"
          onClick={() => void handleLogout()}
          className="flex w-full items-center gap-3 rounded-2xl border border-red-200 px-4 py-3 text-sm font-semibold text-red-600 hover:bg-red-50"
        >
          <LogOut className="h-5 w-5 shrink-0" />
          <span className="truncate">Đăng xuất</span>
        </button>
      </div>
    </div>
  )

  return (
    <div className="flex min-h-screen bg-slate-100">
      {mobileOpen && (
        <button
          type="button"
          aria-label="Đóng menu quản trị"
          onClick={() => setMobileOpen(false)}
          className="fixed inset-0 z-40 bg-slate-950/40 lg:hidden"
        />
      )}

      <aside
        className={`fixed inset-y-0 left-0 z-50 flex w-[min(20rem,calc(100vw-2rem))] flex-col border-r border-slate-200 bg-white shadow-2xl transition-transform duration-200 lg:hidden ${
          mobileOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3">
          <span className="text-sm font-semibold text-slate-600">Menu quản trị</span>
          <button
            type="button"
            aria-label="Đóng menu quản trị"
            onClick={() => setMobileOpen(false)}
            className="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600"
          >
            <X className="h-5 w-5" />
          </button>
        </div>
        <SidebarContent onNavigate={() => setMobileOpen(false)} />
      </aside>

      <aside className="hidden w-72 flex-shrink-0 flex-col border-r border-slate-200 bg-white lg:flex">
        <SidebarContent />
      </aside>

      <main className="min-w-0 flex-1">
        <div className="border-b border-slate-200 bg-white px-4 py-4 md:px-8">
          <div className="flex items-center justify-between gap-4">
            <div className="flex min-w-0 items-center gap-3">
              <button
                type="button"
                aria-label="Mở menu quản trị"
                onClick={() => setMobileOpen(true)}
                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 text-slate-700 lg:hidden"
              >
                <Menu className="h-5 w-5" />
              </button>
              <div className="min-w-0">
                <p className="text-sm text-slate-500">Quản trị hệ thống</p>
                <h1 className="truncate text-xl font-bold text-slate-900 md:text-2xl">
                  {activeTitle}
                </h1>
              </div>
            </div>
            <button
              type="button"
              onClick={() => handleViewWebsite()}
              className="shrink-0 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              Xem website
            </button>
          </div>
        </div>
        <div className="p-4 md:p-8">{children}</div>
      </main>
    </div>
  )
}
