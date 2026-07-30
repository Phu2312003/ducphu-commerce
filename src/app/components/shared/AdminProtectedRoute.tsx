import { Navigate, useLocation } from 'react-router'
import type { ReactNode } from 'react'
import { useAdminAuth } from '../../../contexts/AdminAuthContext'
import { PageLoader } from './PageLoader'

interface AdminProtectedRouteProps {
  children: ReactNode
}

export function AdminProtectedRoute({ children }: AdminProtectedRouteProps) {
  const { adminUser, loading } = useAdminAuth()
  const location = useLocation()

  if (loading) {
    return <PageLoader message="Đang xác thực phiên quản trị..." />
  }

  if (!adminUser) {
    return (
      <Navigate
        to="/admin/login"
        replace
        state={{ from: `${location.pathname}${location.search}` }}
      />
    )
  }

  return <>{children}</>
}
