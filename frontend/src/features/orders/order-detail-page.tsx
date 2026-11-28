import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { useAsync } from '../../hooks/use-async'
import { formatPrice } from '../../lib/format'
import { cancelOrder, fetchOrder } from './api'

export function OrderDetailPage() {
  const { id = '' } = useParams()
  const order = useAsync((signal) => fetchOrder(Number(id), signal), id)
  const detail = order.data?.data ?? null
  const [cancelOpen, setCancelOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const [cancelMsg, setCancelMsg] = useState<string | null>(null)

  const submitCancel = async () => {
    if (!detail) return
    setBusy(true)
    setCancelMsg(null)
    try {
      await cancelOrder(detail.id, reason.trim() || undefined)
      setCancelOpen(false)
      setReason('')
      order.retry()
    } catch (error) {
      setCancelMsg(error instanceof Error ? error.message : 'Could not cancel the order.')
    } finally {
      setBusy(false)
    }
  }

  if (order.loading) {
    return (
      <p className="flex items-center justify-center gap-2 px-4 py-24 text-sm text-fg-muted">
        <Loader2 className="size-4 animate-spin" />
        Loading the order…
      </p>
    )
  }

  if (order.error || !detail) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-24 text-center sm:px-6">
        <p className="text-sm text-fg-muted">{order.error ?? 'Order not found.'}</p>
        <Link to="/orders" className="mt-4 inline-block text-xs font-bold text-brand hover:underline">
          Back to orders
        </Link>
      </div>
    )
  }

  return (
    <section className="container-page max-w-3xl py-6 sm:py-8">
      <Link to="/orders" className="text-xs text-fg-subtle transition hover:text-fg">
        ← My orders
      </Link>

      <h1 className="mt-4 break-all page-title">Order {detail.order_number}</h1>
      <dl className="mt-4 grid grid-cols-2 gap-3 text-xs">
        <div className="card px-4 py-3">
          <dt className="text-fg-subtle">Order status</dt>
          <dd className="mt-1 text-fg">{detail.status}</dd>
        </div>
        <div className="card px-4 py-3">
          <dt className="text-fg-subtle">Payment status</dt>
          <dd className="mt-1 text-fg">{detail.payment_status}</dd>
        </div>
        <div className="card px-4 py-3">
          <dt className="text-fg-subtle">Items total</dt>
          <dd className="mt-1 tabular-nums text-fg">{formatPrice(detail.total_items_price)}</dd>
        </div>
        <div className="card px-4 py-3">
          <dt className="text-fg-subtle">Grand total</dt>
          <dd className="mt-1 tabular-nums text-fg">{formatPrice(detail.grand_total)}</dd>
        </div>
      </dl>

      {detail.sub_orders?.map((subOrder) => (
        <div key={subOrder.id} className="mt-6">
          <h2 className="mb-2 text-xs font-bold text-fg-muted">
            {subOrder.vendor?.store_name ?? `Sub-order ${subOrder.sub_order_number}`}
          </h2>
          <ul className="list-none space-y-2 p-0 text-xs text-fg-muted">
            {subOrder.items?.map((item) => (
              <li
                key={item.id}
                className="flex items-center justify-between gap-3 border-b border-line py-2"
              >
                <span className="min-w-0 break-words">
                  {item.product_name_snapshot} × {item.quantity}
                </span>
                <span className="shrink-0 tabular-nums">{formatPrice(item.total_price)}</span>
              </li>
            ))}
          </ul>
        </div>
      ))}

      <div className="mt-6 break-words rounded-xl border border-line px-4 py-3 text-xs text-fg-muted">
        <p className="text-fg-subtle">Delivery address</p>
        <p className="mt-1">
          {detail.shipping_address_snapshot.recipient_name} —{' '}
          {detail.shipping_address_snapshot.recipient_phone}
        </p>
        <p className="mt-0.5 text-fg-muted">
          {detail.shipping_address_snapshot.province}, {detail.shipping_address_snapshot.city},{' '}
          {detail.shipping_address_snapshot.address_line}
        </p>
      </div>

      {detail.payment_status === 'paid' ? (
        <p className="alert alert-success mt-6">
          This order has already been paid.
        </p>
      ) : detail.status === 'cancelled' || detail.status === 'refunded' ? (
        <p className="mt-6 rounded-xl border border-line px-4 py-3 text-xs text-fg-muted">
          This order cannot be paid.
        </p>
      ) : (
        <Link
          to={`/orders/${detail.id}/pay`}
          className="btn btn-primary mt-6 w-full sm:w-auto"
        >
          Pay for this order
        </Link>
      )}

      {detail.can_cancel ? (
        <div className="mt-6">
          {cancelOpen ? (
            <div className="rounded-xl border border-line px-4 py-3">
              <label className="text-xs text-fg-subtle" htmlFor="cancel-reason">
                Reason (optional)
              </label>
              <textarea
                id="cancel-reason"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                maxLength={1000}
                className="mt-1 w-full rounded-lg border border-line px-3 py-2 text-sm"
                placeholder="Let the store know why you are cancelling"
              />
              {cancelMsg ? <p className="mt-2 text-xs text-fg-muted">{cancelMsg}</p> : null}
              <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" onClick={submitCancel} disabled={busy} className="btn btn-primary btn-sm">
                  {busy ? 'Submitting…' : 'Confirm cancellation'}
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setCancelOpen(false)
                    setCancelMsg(null)
                  }}
                  className="btn btn-secondary btn-sm"
                >
                  Keep order
                </button>
              </div>
            </div>
          ) : (
            <button type="button" onClick={() => setCancelOpen(true)} className="btn btn-secondary btn-sm">
              Cancel order
            </button>
          )}
        </div>
      ) : null}

      {detail.cancellation_requested_at && detail.status !== 'cancelled' ? (
        <p className="mt-6 rounded-xl border border-line bg-surface px-4 py-3 text-xs text-fg-muted">
          Cancellation requested — awaiting store review.
        </p>
      ) : null}
    </section>
  )
}
