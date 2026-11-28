import { useState } from 'react'
import { Pager } from '../../components/ui/pager'
import { subOrderStatusBadge, subOrderStatusLabel } from '../../lib/labels'
import { cn } from '../../lib/cn'
import { Loader2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useAsync } from '../../hooks/use-async'
import { formatNumber, formatPrice } from '../../lib/format'
import { fetchOrders } from './api'

/**
 * The `embedded` mode renders inside the account panel; the panel provides the page
 * heading and margins and only the order list is rendered here.
 */
export function OrdersPage({ embedded = false }: { embedded?: boolean } = {}) {
  const [page, setPage] = useState(1)
  const orders = useAsync((signal) => fetchOrders(signal, page), `orders-${page}`)
  const items = orders.data?.data ?? []

  const body = (
    <>
      {orders.loading ? (
        <p className="flex items-center gap-2 text-sm text-fg-muted">
          <Loader2 className="size-4 animate-spin" />
          Loading…
        </p>
      ) : orders.error ? (
        <div className="card py-16 text-center">
          <p className="text-sm text-fg-muted">{orders.error}</p>
          <button
            type="button"
            onClick={orders.retry}
            className="btn btn-secondary btn-sm mt-4"
          >
            Try again
          </button>
        </div>
      ) : items.length === 0 ? (
        <div className="card py-20 text-center">
          <p className="text-sm text-fg-muted">No orders have been placed yet.</p>
          <Link to="/products" className="mt-4 inline-block text-xs font-bold text-brand hover:underline">
            Go to the product list
          </Link>
        </div>
      ) : (
        <ul className="list-none space-y-3 p-0">
          {items.map((order) => (
            <li key={order.id}>
              <Link
                to={`/orders/${order.id}`}
                className="grid grid-cols-[1fr_auto_1fr] items-center gap-3 rounded-xl border border-line bg-surface px-4 py-3 transition hover:border-line-strong"
              >
                <span className="min-w-0 truncate text-sm text-fg justify-self-start">Order {order.order_number}</span>
                <span className={cn('badge justify-self-center', subOrderStatusBadge(order.status))}>
                  {subOrderStatusLabel(order.status)}
                </span>
                <span className="text-xs tabular-nums whitespace-nowrap text-fg-muted justify-self-end">
                  {formatPrice(order.grand_total)}
                  {order.items_count ? (
                    <span className="text-fg-subtle"> • {formatNumber(order.items_count)} items</span>
                  ) : null}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
      {orders.data?.meta ? <Pager page={page} lastPage={orders.data.meta.last_page} total={orders.data.meta.total} onChange={setPage} /> : null}
    </>
  )

  if (embedded) return body

  return (
    <section className="container-page max-w-3xl py-6 sm:py-8">
      <h1 className="mb-5 page-title sm:mb-6">My orders</h1>
      {body}
    </section>
  )
}
