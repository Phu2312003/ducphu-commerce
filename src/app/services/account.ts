import type { Cart, Order, Payment, User } from '../../types'
import { api } from '../lib/api'

export type PublicPaymentResultOrder = Pick<
  Order,
  'id' | 'order_number' | 'status' | 'payment_status' | 'total_amount' | 'created_at'
>

export const accountService = {
  profile() {
    return api.get<{ user: User }>('/profile')
  },
  updateProfile(payload: { full_name: string; phone?: string }) {
    return api.put<{ user: User }>('/profile', payload)
  },
  cart() {
    return api.get<{ cart: Cart }>('/cart')
  },
  addCartItem(product_id: string, quantity: number) {
    return api.post<{ cart: Cart }>('/cart/items', { product_id, quantity })
  },
  updateCartItem(productId: string, quantity: number) {
    return api.put<{ cart: Cart }>(`/cart/items/${productId}`, { quantity })
  },
  removeCartItem(productId: string) {
    return api.delete<{ cart: Cart }>(`/cart/items/${productId}`)
  },
  clearCart() {
    return api.delete<{ cart: Cart }>('/cart')
  },
  orders() {
    return api.get<{ items: Order[] }>('/orders')
  },
  order(id: string) {
    return api.get<{ order: Order }>(`/orders/${id}`)
  },
  createOrder(payload: Record<string, unknown>, idempotencyKey?: string) {
    return api.post<{ order: Order; payment: Payment | null }>(
      '/orders',
      payload,
      idempotencyKey ? { headers: { 'Idempotency-Key': idempotencyKey } } : undefined
    )
  },
  payosStatus(orderCode: string, token: string) {
    return api.get<{ order: PublicPaymentResultOrder; payment: Payment | null }>(
      `/payments/payos/status?order_code=${encodeURIComponent(orderCode)}&token=${encodeURIComponent(token)}`
    )
  },
}
