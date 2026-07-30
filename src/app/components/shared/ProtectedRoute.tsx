import { Navigate, useLocation } from 'react-router'
import { useAuth } from '../../../contexts/AuthContext'
import { PageLoader } from './PageLoader'
import type { ReactNode } from 'react'

interface ProtectedRouteProps {
  children: ReactNode
}

export function ProtectedRoute({ children }: ProtectedRouteProps) {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) {
    return <PageLoader message="Đang xác thực phiên đăng nhập..." />
  }

  if (!user) {
    return (
      <Navigate to="/login" replace state={{ from: `${location.pathname}${location.search}` }} />
    )
  }

  return <>{children}</>
}
