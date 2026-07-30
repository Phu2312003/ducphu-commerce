import { describe, expect, it, vi } from 'vitest'
import type { CartItem, Product } from '../../types'
import { syncGuestCartItems } from './cartSync'

function product(id: string): Product {
  return {
    id,
    name: `Product ${id}`,
    slug: `product-${id}`,
    price: 100_000,
    stock: 10,
    images: [],
    is_featured: false,
    is_active: true,
    created_at: '2026-07-30T00:00:00Z',
  }
}

function cartItem(id: string): CartItem {
  return { product: product(id), quantity: 1 }
}

describe('syncGuestCartItems', () => {
  it('checkpoints the remaining items after every successful request', async () => {
    const items = [cartItem('1'), cartItem('2'), cartItem('3')]
    const addCartItem = vi.fn().mockResolvedValue(undefined)
    const savePendingItems = vi.fn()

    await syncGuestCartItems(items, addCartItem, savePendingItems)

    expect(addCartItem).toHaveBeenCalledTimes(3)
    expect(savePendingItems.mock.calls).toEqual([[[items[1], items[2]]], [[items[2]]], [[]]])
  })

  it('leaves only unsynced items after a partial failure', async () => {
    const items = [cartItem('1'), cartItem('2'), cartItem('3')]
    const failure = new Error('Network unavailable')
    const addCartItem = vi.fn().mockResolvedValueOnce(undefined).mockRejectedValueOnce(failure)
    const savePendingItems = vi.fn()

    await expect(syncGuestCartItems(items, addCartItem, savePendingItems)).rejects.toBe(failure)

    expect(addCartItem).toHaveBeenCalledTimes(2)
    expect(savePendingItems).toHaveBeenCalledOnce()
    expect(savePendingItems).toHaveBeenCalledWith([items[1], items[2]])
  })
})
