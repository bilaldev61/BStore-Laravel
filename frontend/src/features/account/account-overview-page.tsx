import { ArrowRight, Mail, MapPin, ShieldCheck, ShoppingBag, Sparkles } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useAsync } from '../../hooks/use-async'
import { ApiError } from '../../lib/api/client'
import { formatNumber } from '../../lib/format'
import { ADMIN_PANEL_URL } from '../../lib/admin-panel'
import { updateProfile } from '../auth/api'
import { useAuth } from '../auth/auth-context'
import { fetchOrders } from '../orders/api'
import { Field, FormError, FormNotice, SubmitButton, inputClass } from './form-controls'

export function AccountOverviewPage() {
  const { user, setUser } = useAuth()
  const orders = useAsync((signal) => fetchOrders(signal), 'account-overview-orders')

  const [name, setName] = useState(user?.name ?? '')
  const [phone, setPhone] = useState(user?.phone ?? '')
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState(false)

  if (!user) return null

  const orderCount = orders.data?.meta?.total ?? orders.data?.data.length ?? 0

  async function submit() {
    setSaving(true)
    setError(null)
    setSaved(false)
    try {
      const response = await updateProfile({ name: name.trim(), phone: phone.trim() || null })
      setUser(response.data)
      setSaved(true)
    } catch (cause) {
      setError(
        cause instanceof ApiError
          ? (Object.values(cause.errors ?? {})[0]?.[0] ?? cause.message)
          : 'The profile could not be saved.',
      )
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-6">
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="card p-4">
          <p className="flex items-center gap-1.5 text-xs text-fg-subtle">
            <ShoppingBag className="size-3.5" /> My orders
          </p>
          <p className="mt-2 text-lg font-extrabold tabular-nums text-fg">
            {orders.loading ? '…' : formatNumber(orderCount)}
          </p>
          <Link
            to="/account/orders"
            className="mt-1 inline-flex items-center gap-1 text-[11px] text-brand hover:text-brand"
          >
            View orders <ArrowRight className="size-3" />
          </Link>
        </div>

        <div className="card p-4">
          <p className="flex items-center gap-1.5 text-xs text-fg-subtle">
            <MapPin className="size-3.5" /> Addresses &amp; security
          </p>
          <p className="mt-2 text-sm font-bold text-fg">Manage where you get deliveries</p>
          <Link
            to="/account/addresses"
            className="mt-1 inline-flex items-center gap-1 text-[11px] text-brand hover:text-brand"
          >
            Saved addresses <ArrowRight className="size-3" />
          </Link>
        </div>
      </div>

      {user.role === 'admin' ? (
        <div className="alert alert-info">
          <p className="flex items-center gap-1.5 font-bold">
            <ShieldCheck className="size-4" /> This account is an administrator
          </p>
          <p className="mt-1 text-brand-ink">
            The storefront is for shopping; stores are set up and run from the admin panel.
          </p>
          <a
            href={ADMIN_PANEL_URL}
            target="_blank"
            rel="noreferrer"
            className="mt-2 inline-flex items-center gap-1 text-brand-ink hover:text-fg"
          >
            Open the admin panel <ArrowRight className="size-3" />
          </a>
        </div>
      ) : null}

      <section className="card p-4">
        <h2 className="mb-3 flex items-center gap-1.5 text-sm font-bold text-fg">
          <Sparkles className="size-4 text-brand" /> My details
        </h2>

        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Full name" required>
            <input value={name} onChange={(event) => setName(event.target.value)} className={inputClass} />
          </Field>
          <Field label="Phone number" hint="Optional; used to coordinate deliveries">
            <input
              value={phone ?? ''}
              onChange={(event) => setPhone(event.target.value)}
              dir="ltr"
              className={inputClass}
            />
          </Field>
          <div className="text-xs text-fg-muted">
            Email
            <p className="mt-1 flex items-center gap-1.5 rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm text-fg-muted">
              <Mail className="size-3.5" />
              <span dir="ltr">{user.email}</span>
            </p>
            <span className="mt-1 block text-[11px] text-fg-subtle">The account email cannot be changed.</span>
          </div>
        </div>

        <div className="mt-4 space-y-3">
          {saved ? <FormNotice message="Your details were saved." /> : null}
          <FormError message={error} />
        </div>

        <div className="mt-4">
          <SubmitButton label="Save details" busy={saving} onClick={() => void submit()} />
        </div>
      </section>
    </div>
  )
}
