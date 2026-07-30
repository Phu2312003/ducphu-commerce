import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../lib/api'
import { accountService } from './account'

vi.mock('../lib/api', () => ({
  api: {
    delete: vi.fn(),
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
  },
}))

describe('accountService payment requests', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('encodes the public PayOS status token and order code', () => {
    accountService.payosStatus('order /?', 'token+&')

    expect(api.get).toHaveBeenCalledWith(
      '/payments/payos/status?order_code=order%20%2F%3F&token=token%2B%26'
    )
  })

  it('sends the checkout idempotency key as a request header', () => {
    const payload = { items: [{ product_id: '1', quantity: 2 }] }

    accountService.createOrder(payload, 'checkout-123')

    expect(api.post).toHaveBeenCalledWith('/orders', payload, {
      headers: { 'Idempotency-Key': 'checkout-123' },
    })
  })
})
