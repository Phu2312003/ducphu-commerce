import { Link, useNavigate } from 'react-router'
import {
  Menu,
  Search,
  ShoppingCart,
  User,
  LogOut,
  LayoutDashboard,
  PackageSearch,
} from 'lucide-react'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { useAuth } from '../../../contexts/AuthContext'
import { useCart } from '../../../contexts/CartContext'
import { useSite } from '../../../contexts/SiteContext'

const navItems = [
  { to: '/', label: 'Trang chủ' },
  { to: '/about', label: 'Giới thiệu' },
  { to: '/products', label: 'Sản phẩm' },
  { to: '/news', label: 'Tin tức' },
  { to: '/contact', label: 'Liên hệ' },
]

export function Header() {
  const navigate = useNavigate()
  const { user, logout } = useAuth()
  const { itemCount } = useCart()
  const { bootstrap } = useSite()
  const [searchQuery, setSearchQuery] = useState('')
  const [showMobileNav, setShowMobileNav] = useState(false)
  const [showUserMenu, setShowUserMenu] = useState(false)
  const mobileMenuButtonRef = useRef<HTMLButtonElement>(null)
  const mobileNavRef = useRef<HTMLDivElement>(null)
  const userMenuButtonRef = useRef<HTMLButtonElement>(null)
  const userMenuRef = useRef<HTMLDivElement>(null)
  const mobileNavId = `mobile-navigation-${useId()}`
  const userMenuId = `user-menu-${useId()}`

  const siteName = bootstrap?.settings.site_name || 'DucPhu Commerce'
  const siteLogo = bootstrap?.settings.site_logo
  const categoryLinks = useMemo(
    () => (bootstrap?.categories || []).slice(0, 4),
    [bootstrap?.categories]
  )

  useEffect(() => {
    if (!showMobileNav && !showUserMenu) return

    const handlePointerDown = (event: PointerEvent) => {
      if (!(event.target instanceof Node)) return

      if (
        showMobileNav &&
        !mobileMenuButtonRef.current?.contains(event.target) &&
        !mobileNavRef.current?.contains(event.target)
      ) {
        setShowMobileNav(false)
      }

      if (
        showUserMenu &&
        !userMenuButtonRef.current?.contains(event.target) &&
        !userMenuRef.current?.contains(event.target)
      ) {
        setShowUserMenu(false)
      }
    }

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return

      if (showUserMenu) {
        setShowUserMenu(false)
        userMenuButtonRef.current?.focus()
      }
      if (showMobileNav) {
        setShowMobileNav(false)
        mobileMenuButtonRef.current?.focus()
      }
    }

    document.addEventListener('pointerdown', handlePointerDown)
    document.addEventListener('keydown', handleKeyDown)
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown)
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [showMobileNav, showUserMenu])

  const submitSearch = (event: React.FormEvent) => {
    event.preventDefault()
    const trimmed = searchQuery.trim()
    navigate(trimmed ? `/products?search=${encodeURIComponent(trimmed)}` : '/products')
    setShowMobileNav(false)
  }

  return (
    <header className="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">
      <div className="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-4 md:px-6 lg:px-8">
        <div className="flex items-center justify-between gap-4">
          <Link to="/" aria-label={`Về trang chủ ${siteName}`} className="flex items-center gap-3">
            {siteLogo ? (
              <img
                src={siteLogo}
                alt={siteName}
                className="h-11 w-11 rounded-2xl object-cover shadow-sm"
              />
            ) : (
              <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-600 text-lg font-bold text-white">
                D
              </div>
            )}
            <div>
              <p className="text-lg font-bold text-blue-600">{siteName}</p>
              <p className="text-xs text-slate-500">Nền tảng bán hàng công nghệ</p>
            </div>
          </Link>

          <form onSubmit={submitSearch} className="hidden flex-1 md:block">
            <div className="relative mx-auto max-w-xl">
              <input
                type="text"
                aria-label="Tìm kiếm sản phẩm"
                value={searchQuery}
                onChange={(event) => setSearchQuery(event.target.value)}
                placeholder="Tìm kiếm sản phẩm, thương hiệu, phụ kiện..."
                className="w-full rounded-2xl border border-slate-200 bg-slate-50 px-5 py-3 pr-12 outline-none transition focus:border-blue-500 focus:bg-white"
              />
              <button
                type="submit"
                aria-label="Thực hiện tìm kiếm"
                className="absolute right-4 top-3 text-slate-400"
              >
                <Search aria-hidden="true" className="h-5 w-5" />
              </button>
            </div>
          </form>

          <div className="flex items-center gap-3">
            <button
              ref={mobileMenuButtonRef}
              type="button"
              onClick={() => {
                setShowMobileNav((current) => !current)
                setShowUserMenu(false)
              }}
              aria-label={showMobileNav ? 'Đóng menu điều hướng' : 'Mở menu điều hướng'}
              aria-expanded={showMobileNav}
              aria-controls={mobileNavId}
              className="rounded-xl border border-slate-200 p-2 text-slate-600 md:hidden"
            >
              <Menu aria-hidden="true" className="h-5 w-5" />
            </button>

            <Link
              to="/cart"
              aria-label={`Giỏ hàng${itemCount > 0 ? `, ${itemCount} sản phẩm` : ''}`}
              className="relative rounded-xl p-2 text-slate-700 transition hover:bg-slate-100"
            >
              <ShoppingCart aria-hidden="true" className="h-6 w-6" />
              {itemCount > 0 && (
                <span
                  aria-hidden="true"
                  className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-xs font-semibold text-white"
                >
                  {itemCount}
                </span>
              )}
            </Link>

            {user ? (
              <div className="relative">
                <button
                  ref={userMenuButtonRef}
                  type="button"
                  onClick={() => {
                    setShowUserMenu((current) => !current)
                    setShowMobileNav(false)
                  }}
                  aria-label={`Menu tài khoản của ${user.full_name}`}
                  aria-haspopup="menu"
                  aria-expanded={showUserMenu}
                  aria-controls={userMenuId}
                  className="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                  <User aria-hidden="true" className="h-5 w-5" />
                  <span className="hidden md:inline">{user.full_name}</span>
                </button>

                {showUserMenu && (
                  <div
                    ref={userMenuRef}
                    id={userMenuId}
                    role="menu"
                    className="absolute right-0 mt-2 w-56 rounded-2xl border border-slate-200 bg-white p-2 shadow-lg"
                  >
                    <Link
                      to="/profile"
                      role="menuitem"
                      className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
                      onClick={() => setShowUserMenu(false)}
                    >
                      <User className="h-4 w-4" />
                      Tài khoản của tôi
                    </Link>
                    <Link
                      to="/orders"
                      role="menuitem"
                      className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
                      onClick={() => setShowUserMenu(false)}
                    >
                      <PackageSearch className="h-4 w-4" />
                      Lịch sử đơn hàng
                    </Link>
                    {user.role === 'admin' && (
                      <Link
                        to="/admin"
                        role="menuitem"
                        className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-blue-600 hover:bg-blue-50"
                        onClick={() => setShowUserMenu(false)}
                      >
                        <LayoutDashboard className="h-4 w-4" />
                        Trang quản trị
                      </Link>
                    )}
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => {
                        logout()
                        setShowUserMenu(false)
                        navigate('/')
                      }}
                      className="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50"
                    >
                      <LogOut className="h-4 w-4" />
                      Đăng xuất
                    </button>
                  </div>
                )}
              </div>
            ) : (
              <Link
                to="/login"
                className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Đăng nhập
              </Link>
            )}
          </div>
        </div>

        <nav
          aria-label="Điều hướng chính"
          className="hidden items-center justify-between gap-6 border-t border-slate-100 pt-3 md:flex"
        >
          <div className="flex flex-wrap items-center gap-5 text-sm font-medium text-slate-600">
            {navItems.map((item) => (
              <Link key={item.to} to={item.to} className="transition hover:text-blue-600">
                {item.label}
              </Link>
            ))}
          </div>

          <div className="hidden items-center gap-3 lg:flex">
            {categoryLinks.map((category) => (
              <Link
                key={category.id}
                to={`/products?category=${category.slug}`}
                className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 transition hover:bg-blue-50 hover:text-blue-600"
              >
                {category.name}
              </Link>
            ))}
          </div>
        </nav>

        {showMobileNav && (
          <div
            ref={mobileNavRef}
            id={mobileNavId}
            role="navigation"
            aria-label="Điều hướng trên thiết bị di động"
            className="rounded-2xl border border-slate-200 bg-slate-50 p-4 md:hidden"
          >
            <form onSubmit={submitSearch} className="mb-4">
              <div className="relative">
                <input
                  type="text"
                  aria-label="Tìm kiếm sản phẩm"
                  value={searchQuery}
                  onChange={(event) => setSearchQuery(event.target.value)}
                  placeholder="Tìm kiếm sản phẩm..."
                  className="w-full rounded-xl border border-slate-200 px-4 py-3 pr-10 outline-none focus:border-blue-500"
                />
                <button
                  type="submit"
                  aria-label="Thực hiện tìm kiếm"
                  className="absolute right-3 top-3 text-slate-400"
                >
                  <Search aria-hidden="true" className="h-5 w-5" />
                </button>
              </div>
            </form>
            <div className="grid gap-2">
              {navItems.map((item) => (
                <Link
                  key={item.to}
                  to={item.to}
                  onClick={() => setShowMobileNav(false)}
                  className="rounded-xl bg-white px-4 py-3 text-sm font-medium text-slate-700"
                >
                  {item.label}
                </Link>
              ))}
            </div>
          </div>
        )}
      </div>
    </header>
  )
}
