import type { CartItem } from '../../types'

type AddCartItem = (item: CartItem) => Promise<unknown>
type SavePendingItems = (items: CartItem[]) => void

/**
 * Syncs guest items one at a time and checkpoints after every successful item.
 * If a later request fails, the next attempt resumes from the first pending item
 * instead of adding all previously synced quantities again.
 */
export async function syncGuestCartItems(
  items: readonly CartItem[],
  addCartItem: AddCartItem,
  savePendingItems: SavePendingItems
) {
  for (let index = 0; index < items.length; index += 1) {
    await addCartItem(items[index])
    savePendingItems(items.slice(index + 1))
  }
}
