import { describe, expect, it } from 'vitest'
import {
  clearUserAuthStorage,
  USER_AUTH_TOKEN_KEY,
  USER_AUTH_USER_KEY,
  USER_CART_SYNC_KEY,
} from './authKeys'

describe('clearUserAuthStorage', () => {
  it('clears user credentials and cart sync state without touching unrelated data', () => {
    window.localStorage.setItem(USER_AUTH_TOKEN_KEY, '"token"')
    window.localStorage.setItem(USER_AUTH_USER_KEY, '{"id":"1"}')
    window.localStorage.setItem(USER_CART_SYNC_KEY, '"1"')
    window.localStorage.setItem('guest_cart', '[]')

    clearUserAuthStorage()

    expect(window.localStorage.getItem(USER_AUTH_TOKEN_KEY)).toBeNull()
    expect(window.localStorage.getItem(USER_AUTH_USER_KEY)).toBeNull()
    expect(window.localStorage.getItem(USER_CART_SYNC_KEY)).toBeNull()
    expect(window.localStorage.getItem('guest_cart')).toBe('[]')
  })
})
