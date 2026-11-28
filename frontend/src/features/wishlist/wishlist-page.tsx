import { Heart } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { ProductCard, type ProductCardData } from '../products/product-card'
import { useWishlist } from './wishlist-context'

export function WishlistPage() {
  const navigate = useNavigate()
  const { items, count, clear } = useWishlist()

  // The saved list has no inventory, so "add" opens the product page to pick a variant.
  const onAdd = (product: ProductCardData) => {
    if (product.slug) navigate(`/products/${product.slug}`)
  }

  return (
    <section className="container-page py-6 sm:py-8">
      <header className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="page-title flex items-center gap-2">
            <Heart className="size-5 text-danger" />
            My wishlist
          </h1>
          <p className="mt-1 text-xs text-fg-muted">
            {count > 0
              ? `${count} saved ${count === 1 ? 'item' : 'items'} on this device.`
              : 'Saved items stay here on this device.'}
          </p>
        </div>
        {count > 0 && (
          <button type="button" onClick={clear} className="btn btn-ghost btn-sm">
            Clear all
          </button>
        )}
      </header>

      {count === 0 ? (
        <div className="card flex flex-col items-center gap-4 py-20 text-center">
          <span className="grid size-14 place-items-center rounded-2xl bg-surface-2 text-fg-subtle">
            <Heart className="size-7" />
          </span>
          <p className="max-w-sm text-sm text-fg-muted">
            Your wishlist is empty. Tap the heart on any product to save it here.
          </p>
          <button type="button" onClick={() => navigate('/products')} className="btn btn-primary btn-sm">
            Browse products
          </button>
        </div>
      ) : (
        <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
          {items.map((product, index) => (
            <ProductCard key={product.id} product={product} index={index} onAdd={onAdd} />
          ))}
        </div>
      )}
    </section>
  )
}
