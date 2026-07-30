import type { User } from '../../types'
import { api, type RequestOptions } from '../lib/api'

type AuthRequestOptions = Pick<RequestOptions, 'token' | 'tokenStorageKey'>

export interface AuthPayload {
  token: string
  user: User
  expires_in: number
}

export const authService = {
  login(email: string, password: string) {
    return api.post<AuthPayload>('/auth/login', { email, password })
  },
  register(payload: { full_name: string; email: string; password: string; phone?: string }) {
    return api.post<AuthPayload>('/auth/register', payload)
  },
  me(options?: AuthRequestOptions) {
    return api.get<{ user: User }>('/auth/me', options)
  },
  forgotPassword(email: string) {
    return api.post<{ message: string; reset_token?: string | null; expires_at?: string }>(
      '/auth/forgot-password',
      { email }
    )
  },
  resetPassword(token: string, password: string) {
    return api.post<Record<string, never>>('/auth/reset-password', { token, password })
  },
  changePassword(current_password: string, password: string) {
    return api.post<Record<string, never>>('/auth/change-password', { current_password, password })
  },
}
