import { Loader2, Trash2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { formatNumber, formatPrice } from '../../lib/format'
import { useCart } from './cart-context'

export function CartPage() {
  const { items, total, loading, error, setQuantity, remove, clear } = useCart()

  return (
    <section className="container-page max-w-3xl py-6 sm:py-8">
      <h1 className="mb-6 page-title">Shopping cart</h1>

      {loading ? (
        <p className="flex items-center gap-2 text-sm text-fg-muted">
          <Loader2 className="size-4 animate-spin" />
          Loading…
        </p>
      ) : items.length === 0 ? (
        <div className="card py-20 text-center">
          <p className="text-sm text-fg-muted">{error ?? 'Your cart is empty.'}</p>
          <Link to="/products" className="mt-4 inline-block text-xs font-bold text-brand hover:underline">
            Go to the product list
          </Link>
        </div>
      ) : (
        <>
          <ul className="list-none space-y-3 p-0">
            {items.map((item) => (
              <li
                key={item.id}
                className="flex flex-col gap-3 rounded-xl border border-line bg-surface px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
              >
                <Link
                  to={`/products/${item.product?.slug ?? ''}`}
                  className="min-w-0 break-words text-sm text-fg hover:text-brand"
                >
                  {item.product?.name ?? 'Product'}
                </Link>
                <div className="flex items-center justify-between gap-3 sm:justify-start sm:gap-4">
                  <input
                    type="number"
                    min={1}
                    value={item.quantity}
                    aria-label={`Quantity for ${item.product?.name ?? ''}`}
                    onChange={(event) => {
                      const value = Number(event.target.value)
                      if (Number.isInteger(value) && value >= 1) void setQuantity(item.id, value).catch(() => undefined)
                    }}
                    className="input !w-20 shrink-0 !py-1.5"
                  />
                  <span className="min-w-0 flex-1 text-end text-xs tabular-nums text-fg-muted sm:min-w-28 sm:flex-none">
                    {formatPrice(item.total_price)}
                  </span>
                  <button
                    type="button"
                    aria-label={`Remove ${item.product?.name ?? ''}`}
                    onClick={() => void remove(item.id).catch(() => undefined)}
                    className="btn btn-danger btn-icon btn-sm shrink-0"
                  >
                    <Trash2 className="size-3.5" />
                  </button>
                </div>
              </li>
            ))}
          </ul>

          {error ? (
            <p className="alert alert-danger mt-4">
              {error}
            </p>
          ) : null}

          <div className="mt-6 flex flex-col gap-4 border-t border-line pt-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-3">
            <span className="text-sm text-fg-muted">
              Total: <span className="font-bold tabular-nums text-fg">{formatPrice(total)}</span>{' '}
              <span className="text-fg-subtle">({formatNumber(items.length)} items)</span>
            </span>
            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
              <button
                type="button"
                onClick={() => void clear().catch(() => undefined)}
                className="btn btn-secondary btn-sm"
              >
                Empty cart
              </button>
              <Link
                to="/checkout"
                className="btn btn-primary w-full sm:w-auto"
              >
                Continue to order
              </Link>
            </div>
          </div>
        </>
      )}
    </section>
  )
}
