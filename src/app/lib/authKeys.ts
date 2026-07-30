import { storage } from './storage'

export const USER_AUTH_TOKEN_KEY = 'auth_token'
export const USER_AUTH_USER_KEY = 'auth_user'
export const USER_CART_SYNC_KEY = 'server_cart_synced'

export const ADMIN_AUTH_TOKEN_KEY = 'admin_auth_token'
export const ADMIN_AUTH_USER_KEY = 'admin_auth_user'

export function clearUserAuthStorage() {
  storage.remove(USER_AUTH_TOKEN_KEY)
  storage.remove(USER_AUTH_USER_KEY)
  storage.remove(USER_CART_SYNC_KEY)
}
