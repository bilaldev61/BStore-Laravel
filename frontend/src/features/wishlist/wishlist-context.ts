import { createContext, useContext } from 'react'
import type { ProductCardData } from '../products/product-card'

export type WishlistState = {
  items: ProductCardData[]
  count: number
  has: (id: number) => boolean
  toggle: (product: ProductCardData) => void
  remove: (id: number) => void
  clear: () => void
}

export const WishlistContext = createContext<WishlistState | null>(null)

export function useWishlist() {
  const context = useContext(WishlistContext)
  if (context === null) throw new Error('useWishlist must be used inside a WishlistProvider.')
  return context
}
