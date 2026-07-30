import { Suspense } from 'react'
import { RouterProvider } from 'react-router'
import { Toaster } from 'sonner'
import { AdminAuthProvider } from '../contexts/AdminAuthContext'
import { AuthProvider } from '../contexts/AuthContext'
import { CartProvider } from '../contexts/CartContext'
import { SiteProvider } from '../contexts/SiteContext'
import { PageLoader } from './components/shared/PageLoader'
import { router } from './routes'

export default function App() {
  return (
    <SiteProvider>
      <AuthProvider>
        <AdminAuthProvider>
          <CartProvider>
            <Suspense fallback={<PageLoader message="Đang tải trang..." />}>
              <RouterProvider router={router} />
            </Suspense>
            <Toaster position="top-right" richColors />
          </CartProvider>
        </AdminAuthProvider>
      </AuthProvider>
    </SiteProvider>
  )
}
