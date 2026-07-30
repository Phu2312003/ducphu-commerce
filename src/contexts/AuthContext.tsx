import { createContext, ReactNode, useCallback, useContext, useEffect, useState } from 'react'
import type { User } from '../types'
import { authService } from '../app/services/auth'
import { clearUserAuthStorage, USER_AUTH_TOKEN_KEY, USER_AUTH_USER_KEY } from '../app/lib/authKeys'
import { storage } from '../app/lib/storage'

interface AuthContextType {
  user: User | null
  token: string | null
  login: (email: string, password: string) => Promise<boolean>
  register: (email: string, password: string, fullName: string, phone?: string) => Promise<boolean>
  logout: () => void
  refreshProfile: () => Promise<void>
  changePassword: (currentPassword: string, newPassword: string) => Promise<void>
  forgotPassword: (email: string) => Promise<{ reset_token?: string | null; expires_at?: string }>
  resetPassword: (token: string, password: string) => Promise<void>
  loading: boolean
}

const AuthContext = createContext<AuthContextType | undefined>(undefined)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(storage.get<User | null>(USER_AUTH_USER_KEY, null))
  const [token, setToken] = useState<string | null>(
    storage.get<string | null>(USER_AUTH_TOKEN_KEY, null)
  )
  const [loading, setLoading] = useState(true)

  const persistAuth = useCallback((nextToken: string | null, nextUser: User | null) => {
    setToken(nextToken)
    setUser(nextUser)

    if (nextToken) {
      storage.set(USER_AUTH_TOKEN_KEY, nextToken)
    } else {
      storage.remove(USER_AUTH_TOKEN_KEY)
    }

    if (nextUser) {
      storage.set(USER_AUTH_USER_KEY, nextUser)
    } else {
      storage.remove(USER_AUTH_USER_KEY)
    }
  }, [])

  const refreshProfile = useCallback(async () => {
    const storedToken = storage.get<string | null>(USER_AUTH_TOKEN_KEY, null)

    if (!storedToken) {
      persistAuth(null, null)
      setLoading(false)
      return
    }

    try {
      const response = await authService.me()
      if (response.user.role !== 'user') {
        persistAuth(null, null)
        return
      }

      persistAuth(storedToken, response.user)
    } catch {
      persistAuth(null, null)
    } finally {
      setLoading(false)
    }
  }, [persistAuth])

  useEffect(() => {
    void refreshProfile()
  }, [refreshProfile])

  const login = async (email: string, password: string) => {
    const response = await authService.login(email, password)

    if (response.user.role !== 'user') {
      throw new Error('Tài khoản quản trị vui lòng đăng nhập tại trang /admin/login.')
    }

    persistAuth(response.token, response.user)
    return true
  }

  const register = async (email: string, password: string, fullName: string, phone?: string) => {
    const response = await authService.register({
      email,
      password,
      full_name: fullName,
      phone,
    })

    if (response.user.role !== 'user') {
      throw new Error('Tài khoản này không phải tài khoản khách hàng.')
    }

    persistAuth(response.token, response.user)
    return true
  }

  const logout = () => {
    persistAuth(null, null)
    clearUserAuthStorage()
  }

  const changePassword = async (currentPassword: string, newPassword: string) => {
    await authService.changePassword(currentPassword, newPassword)
  }

  const forgotPassword = async (email: string) => {
    const response = await authService.forgotPassword(email)
    return {
      reset_token: response.reset_token,
      expires_at: response.expires_at,
    }
  }

  const resetPassword = async (resetToken: string, password: string) => {
    await authService.resetPassword(resetToken, password)
  }

  return (
    <AuthContext.Provider
      value={{
        user,
        token,
        login,
        register,
        logout,
        refreshProfile,
        changePassword,
        forgotPassword,
        resetPassword,
        loading,
      }}
    >
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider')
  }
  return context
}
