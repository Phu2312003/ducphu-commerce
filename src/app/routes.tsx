import { lazy } from 'react'
import type { ReactNode } from 'react'
import { createBrowserRouter } from 'react-router'
import { UserLayout } from './components/user/UserLayout'
import { AdminLayout } from './components/admin/AdminLayout'
import { AdminProtectedRoute } from './components/shared/AdminProtectedRoute'
import { ProtectedRoute } from './components/shared/ProtectedRoute'

const HomePage = lazy(() =>
  import('./pages/user/HomePage').then(({ HomePage }) => ({ default: HomePage }))
)
const ProductsPage = lazy(() =>
  import('./pages/user/ProductsPage').then(({ ProductsPage }) => ({ default: ProductsPage }))
)
const ProductDetailPage = lazy(() =>
  import('./pages/user/ProductDetailPage').then(({ ProductDetailPage }) => ({
    default: ProductDetailPage,
  }))
)
const CartPage = lazy(() =>
  import('./pages/user/CartPage').then(({ CartPage }) => ({ default: CartPage }))
)
const CheckoutPage = lazy(() =>
  import('./pages/user/CheckoutPage').then(({ CheckoutPage }) => ({ default: CheckoutPage }))
)
const PaymentResultPage = lazy(() =>
  import('./pages/user/PaymentResultPage').then(({ PaymentResultPage }) => ({
    default: PaymentResultPage,
  }))
)
const OrdersPage = lazy(() =>
  import('./pages/user/OrdersPage').then(({ OrdersPage }) => ({ default: OrdersPage }))
)
const AboutPage = lazy(() =>
  import('./pages/user/AboutPage').then(({ AboutPage }) => ({ default: AboutPage }))
)
const NewsPage = lazy(() =>
  import('./pages/user/NewsPage').then(({ NewsPage }) => ({ default: NewsPage }))
)
const NewsDetailPage = lazy(() =>
  import('./pages/user/NewsDetailPage').then(({ NewsDetailPage }) => ({ default: NewsDetailPage }))
)
const ContactPage = lazy(() =>
  import('./pages/user/ContactPage').then(({ ContactPage }) => ({ default: ContactPage }))
)
const ProfilePage = lazy(() =>
  import('./pages/user/ProfilePage').then(({ ProfilePage }) => ({ default: ProfilePage }))
)
const LoginPage = lazy(() =>
  import('./pages/auth/LoginPage').then(({ LoginPage }) => ({ default: LoginPage }))
)
const AdminLoginPage = lazy(() =>
  import('./pages/auth/AdminLoginPage').then(({ AdminLoginPage }) => ({ default: AdminLoginPage }))
)
const RegisterPage = lazy(() =>
  import('./pages/auth/RegisterPage').then(({ RegisterPage }) => ({ default: RegisterPage }))
)
const ForgotPasswordPage = lazy(() =>
  import('./pages/auth/ForgotPasswordPage').then(({ ForgotPasswordPage }) => ({
    default: ForgotPasswordPage,
  }))
)

const DashboardPage = lazy(() =>
  import('./pages/admin/DashboardPage').then(({ DashboardPage }) => ({ default: DashboardPage }))
)
const ProductsManagePage = lazy(() =>
  import('./pages/admin/ProductsManagePage').then(({ ProductsManagePage }) => ({
    default: ProductsManagePage,
  }))
)
const CategoriesManagePage = lazy(() =>
  import('./pages/admin/CategoriesManagePage').then(({ CategoriesManagePage }) => ({
    default: CategoriesManagePage,
  }))
)
const OrdersManagePage = lazy(() =>
  import('./pages/admin/OrdersManagePage').then(({ OrdersManagePage }) => ({
    default: OrdersManagePage,
  }))
)
const BannersManagePage = lazy(() =>
  import('./pages/admin/BannersManagePage').then(({ BannersManagePage }) => ({
    default: BannersManagePage,
  }))
)
const SettingsPage = lazy(() =>
  import('./pages/admin/SettingsPage').then(({ SettingsPage }) => ({ default: SettingsPage }))
)
const UsersManagePage = lazy(() =>
  import('./pages/admin/UsersManagePage').then(({ UsersManagePage }) => ({
    default: UsersManagePage,
  }))
)
const NewsManagePage = lazy(() =>
  import('./pages/admin/NewsManagePage').then(({ NewsManagePage }) => ({ default: NewsManagePage }))
)
const PagesManagePage = lazy(() =>
  import('./pages/admin/PagesManagePage').then(({ PagesManagePage }) => ({
    default: PagesManagePage,
  }))
)
const ContactsManagePage = lazy(() =>
  import('./pages/admin/ContactsManagePage').then(({ ContactsManagePage }) => ({
    default: ContactsManagePage,
  }))
)
const ActivityPage = lazy(() =>
  import('./pages/admin/ActivityPage').then(({ ActivityPage }) => ({ default: ActivityPage }))
)

const renderAdminPage = (children: ReactNode) => (
  <AdminProtectedRoute>
    <AdminLayout>{children}</AdminLayout>
  </AdminProtectedRoute>
)

export const router = createBrowserRouter([
  {
    path: '/',
    element: (
      <UserLayout>
        <HomePage />
      </UserLayout>
    ),
  },
  {
    path: '/about',
    element: (
      <UserLayout>
        <AboutPage />
      </UserLayout>
    ),
  },
  {
    path: '/products',
    element: (
      <UserLayout>
        <ProductsPage />
      </UserLayout>
    ),
  },
  {
    path: '/products/:slug',
    element: (
      <UserLayout>
        <ProductDetailPage />
      </UserLayout>
    ),
  },
  {
    path: '/news',
    element: (
      <UserLayout>
        <NewsPage />
      </UserLayout>
    ),
  },
  {
    path: '/news/:slug',
    element: (
      <UserLayout>
        <NewsDetailPage />
      </UserLayout>
    ),
  },
  {
    path: '/contact',
    element: (
      <UserLayout>
        <ContactPage />
      </UserLayout>
    ),
  },
  {
    path: '/cart',
    element: (
      <UserLayout>
        <CartPage />
      </UserLayout>
    ),
  },
  {
    path: '/checkout',
    element: (
      <UserLayout>
        <CheckoutPage />
      </UserLayout>
    ),
  },
  {
    path: '/payment-result',
    element: (
      <UserLayout>
        <PaymentResultPage />
      </UserLayout>
    ),
  },
  {
    path: '/orders',
    element: (
      <UserLayout>
        <ProtectedRoute>
          <OrdersPage />
        </ProtectedRoute>
      </UserLayout>
    ),
  },
  {
    path: '/profile',
    element: (
      <UserLayout>
        <ProtectedRoute>
          <ProfilePage />
        </ProtectedRoute>
      </UserLayout>
    ),
  },
  {
    path: '/login',
    element: (
      <UserLayout>
        <LoginPage />
      </UserLayout>
    ),
  },
  {
    path: '/register',
    element: (
      <UserLayout>
        <RegisterPage />
      </UserLayout>
    ),
  },
  {
    path: '/forgot-password',
    element: (
      <UserLayout>
        <ForgotPasswordPage />
      </UserLayout>
    ),
  },
  {
    path: '/admin/login',
    element: <AdminLoginPage />,
  },
  {
    path: '/admin',
    element: renderAdminPage(<DashboardPage />),
  },
  {
    path: '/admin/activity',
    element: renderAdminPage(<ActivityPage />),
  },
  {
    path: '/admin/products',
    element: renderAdminPage(<ProductsManagePage />),
  },
  {
    path: '/admin/categories',
    element: renderAdminPage(<CategoriesManagePage />),
  },
  {
    path: '/admin/orders',
    element: renderAdminPage(<OrdersManagePage />),
  },
  {
    path: '/admin/users',
    element: renderAdminPage(<UsersManagePage />),
  },
  {
    path: '/admin/news',
    element: renderAdminPage(<NewsManagePage />),
  },
  {
    path: '/admin/pages',
    element: renderAdminPage(<PagesManagePage />),
  },
  {
    path: '/admin/contacts',
    element: renderAdminPage(<ContactsManagePage />),
  },
  {
    path: '/admin/banners',
    element: renderAdminPage(<BannersManagePage />),
  },
  {
    path: '/admin/settings',
    element: renderAdminPage(<SettingsPage />),
  },
  {
    path: '*',
    element: (
      <UserLayout>
        <div className="rounded-[2rem] bg-white p-16 text-center shadow-sm">
          <h1 className="text-5xl font-black text-slate-900">404</h1>
          <p className="mt-4 text-slate-500">
            Trang bạn đang tìm kiếm không tồn tại hoặc đã được di chuyển.
          </p>
        </div>
      </UserLayout>
    ),
  },
])
