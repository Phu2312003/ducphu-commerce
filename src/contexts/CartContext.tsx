import { createContext, ReactNode, useCallback, useContext, useEffect, useState } from 'react'
import type { CartItem, Product } from '../types'
import { accountService } from '../app/services/account'
import { USER_CART_SYNC_KEY } from '../app/lib/authKeys'
import { syncGuestCartItems } from '../app/lib/cartSync'
import { storage } from '../app/lib/storage'
import { useAuth } from './AuthContext'

const GUEST_CART_STORAGE_KEY = 'guest_cart'

interface CartContextType {
  items: CartItem[]
  addItem: (product: Product, quantity?: number) => Promise<void>
  updateQuantity: (productId: string, quantity: number) => Promise<void>
  removeItem: (productId: string) => Promise<void>
  clearCart: () => Promise<void>
  refreshCart: () => Promise<void>
  total: number
  itemCount: number
  loading: boolean
}

const CartContext = createContext<CartContextType | undefined>(undefined)

function computeSummary(items: CartItem[]) {
  const total = items.reduce(
    (sum, item) => sum + (item.subtotal ?? item.product.price * item.quantity),
    0
  )
  const itemCount = items.reduce((sum, item) => sum + item.quantity, 0)
  return { total, itemCount }
}

export function CartProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  const userId = user?.id
  const [items, setItems] = useState<CartItem[]>(
    storage.get<CartItem[]>(GUEST_CART_STORAGE_KEY, [])
  )
  const [loading, setLoading] = useState(false)

  const persistGuestCart = (nextItems: CartItem[]) => {
    setItems(nextItems)
    storage.set(GUEST_CART_STORAGE_KEY, nextItems)
  }

  const refreshCart = useCallback(async () => {
    if (!userId) {
      setItems(storage.get<CartItem[]>(GUEST_CART_STORAGE_KEY, []))
      return
    }

    setLoading(true)
    try {
      const response = await accountService.cart()
      setItems(response.cart.items)
    } finally {
      setLoading(false)
    }
  }, [userId])

  useEffect(() => {
    void refreshCart()
  }, [refreshCart])

  useEffect(() => {
    const syncGuestCartToServer = async () => {
      if (!userId) return
      const guestItems = storage.get<CartItem[]>(GUEST_CART_STORAGE_KEY, [])
      const alreadySynced = storage.get<string | null>(USER_CART_SYNC_KEY, null)

      if (guestItems.length === 0 || alreadySynced === userId) {
        return
      }

      try {
        await syncGuestCartItems(
          guestItems,
          (item) => accountService.addCartItem(item.product.id, item.quantity),
          (pendingItems) => {
            if (pendingItems.length > 0) {
              storage.set(GUEST_CART_STORAGE_KEY, pendingItems)
            } else {
              storage.remove(GUEST_CART_STORAGE_KEY)
            }
          }
        )

        storage.set(USER_CART_SYNC_KEY, userId)
        await refreshCart()
      } catch {
        // Successful items were already checkpointed. Keep only the remaining
        // guest items and show the latest server cart until the next retry.
        try {
          await refreshCart()
        } catch {
          // The original pending items remain in storage for a later retry.
        }
      }
    }

    void syncGuestCartToServer()
  }, [refreshCart, userId])

  const addItem = async (product: Product, quantity = 1) => {
    if (!user) {
      const existing = items.find((item) => item.product.id === product.id)
      const nextItems = existing
        ? items.map((item) =>
            item.product.id === product.id
              ? { ...item, quantity: Math.min(item.quantity + quantity, product.stock) }
              : item
          )
        : [...items, { product, quantity }]
      persistGuestCartToServerless(nextItems)
      return
    }

    setLoading(true)
    try {
      const response = await accountService.addCartItem(product.id, quantity)
      setItems(response.cart.items)
    } finally {
      setLoading(false)
    }
  }

  const persistGuestCartToServerless = (nextItems: CartItem[]) => {
    persistGuestCart(nextItems)
  }

  const updateQuantity = async (productId: string, quantity: number) => {
    if (!user) {
      if (quantity <= 0) {
        persistGuestCart(items.filter((item) => item.product.id !== productId))
        return
      }

      persistGuestCart(
        items.map((item) => (item.product.id === productId ? { ...item, quantity } : item))
      )
      return
    }

    setLoading(true)
    try {
      const response = await accountService.updateCartItem(productId, quantity)
      setItems(response.cart.items)
    } finally {
      setLoading(false)
    }
  }

  const removeItem = async (productId: string) => {
    if (!user) {
      persistGuestCart(items.filter((item) => item.product.id !== productId))
      return
    }

    setLoading(true)
    try {
      const response = await accountService.removeCartItem(productId)
      setItems(response.cart.items)
    } finally {
      setLoading(false)
    }
  }

  const clearCart = async () => {
    if (!user) {
      persistGuestCart([])
      return
    }

    setLoading(true)
    try {
      await accountService.clearCart()
      setItems([])
    } finally {
      setLoading(false)
    }
  }

  const { total, itemCount } = computeSummary(items)

  return (
    <CartContext.Provider
      value={{
        items,
        addItem,
        updateQuantity,
        removeItem,
        clearCart,
        refreshCart,
        total,
        itemCount,
        loading,
      }}
    >
      {children}
    </CartContext.Provider>
  )
}

export function useCart() {
  const context = useContext(CartContext)
  if (!context) {
    throw new Error('useCart must be used within a CartProvider')
  }
  return context
}
