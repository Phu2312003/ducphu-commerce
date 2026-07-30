import { createContext, ReactNode, useCallback, useContext, useEffect, useState } from 'react'
import type { User } from '../types'
import {
  ADMIN_AUTH_TOKEN_KEY,
  ADMIN_AUTH_USER_KEY,
  clearUserAuthStorage,
} from '../app/lib/authKeys'
import { storage } from '../app/lib/storage'
import { authService } from '../app/services/auth'

interface AdminAuthContextType {
  adminUser: User | null
  adminToken: string | null
  loginAdmin: (email: string, password: string) => Promise<boolean>
  logoutAdmin: () => void
  refreshAdminProfile: () => Promise<void>
  loading: boolean
}

const AdminAuthContext = createContext<AdminAuthContextType | undefined>(undefined)

export function AdminAuthProvider({ children }: { children: ReactNode }) {
  const [adminUser, setAdminUser] = useState<User | null>(
    storage.get<User | null>(ADMIN_AUTH_USER_KEY, null)
  )
  const [adminToken, setAdminToken] = useState<string | null>(
    storage.get<string | null>(ADMIN_AUTH_TOKEN_KEY, null)
  )
  const [loading, setLoading] = useState(true)

  const persistAdminAuth = useCallback((nextToken: string | null, nextUser: User | null) => {
    setAdminToken(nextToken)
    setAdminUser(nextUser)

    if (nextToken) {
      storage.set(ADMIN_AUTH_TOKEN_KEY, nextToken)
    } else {
      storage.remove(ADMIN_AUTH_TOKEN_KEY)
    }

    if (nextUser) {
      storage.set(ADMIN_AUTH_USER_KEY, nextUser)
    } else {
      storage.remove(ADMIN_AUTH_USER_KEY)
    }
  }, [])

  const refreshAdminProfile = useCallback(async () => {
    const storedToken = storage.get<string | null>(ADMIN_AUTH_TOKEN_KEY, null)

    if (!storedToken) {
      persistAdminAuth(null, null)
      setLoading(false)
      return
    }

    try {
      const response = await authService.me({ tokenStorageKey: ADMIN_AUTH_TOKEN_KEY })

      if (response.user.role !== 'admin') {
        persistAdminAuth(null, null)
        return
      }

      persistAdminAuth(storedToken, response.user)
    } catch {
      persistAdminAuth(null, null)
    } finally {
      setLoading(false)
    }
  }, [persistAdminAuth])

  useEffect(() => {
    void refreshAdminProfile()
  }, [refreshAdminProfile])

  const loginAdmin = async (email: string, password: string) => {
    const response = await authService.login(email, password)

    if (response.user.role !== 'admin') {
      throw new Error('Tài khoản này không có quyền quản trị.')
    }

    clearUserAuthStorage()
    persistAdminAuth(response.token, response.user)
    return true
  }

  const logoutAdmin = () => {
    persistAdminAuth(null, null)
  }

  return (
    <AdminAuthContext.Provider
      value={{ adminUser, adminToken, loginAdmin, logoutAdmin, refreshAdminProfile, loading }}
    >
      {children}
    </AdminAuthContext.Provider>
  )
}

export function useAdminAuth() {
  const context = useContext(AdminAuthContext)
  if (!context) {
    throw new Error('useAdminAuth must be used within an AdminAuthProvider')
  }
  return context
}
