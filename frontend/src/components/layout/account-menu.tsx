import { ChevronDown, LayoutDashboard, LogOut, ShoppingBag, UserRound } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useState } from 'react'
import { useAuth } from '../../features/auth/auth-context'
import { useDismiss } from '../../hooks/use-dismiss'
import { ADMIN_PANEL_URL } from '../../lib/admin-panel'
import { cn } from '../../lib/cn'

/**
 * Everything a signed-in account can reach, behind one control at the end of the bar.
 *
 * The account name, the sign-out button, the vendor panel and the admin panel
 * used to sit side by side as separate controls, which stretched the search
 * field and pushed the bar apart on every screen size. They belong to the
 * person, not to the shop, so they now open from one place.
 */
export function AccountMenu() {
  const { user, logout } = useAuth()
  const [open, setOpen] = useState(false)
  const ref = useDismiss<HTMLDivElement>(open, () => setOpen(false))

  if (!user) {
    return (
      <Link to="/login" className="btn btn-primary btn-sm shrink-0">
        <UserRound className="size-4" />
        Sign in
      </Link>
    )
  }

  const items = [
    { key: 'account', to: '/account', label: 'My account', icon: UserRound },
    { key: 'orders', to: '/account/orders', label: 'My orders', icon: ShoppingBag },
    // The storefront is buyer-only; stores are run from the admin panel, so the
    // only platform control here is the admin panel link for administrators.
    ...(user.role === 'admin'
      ? [{ key: 'admin', href: ADMIN_PANEL_URL, label: 'Admin panel', icon: LayoutDashboard }]
      : []),
  ]

  return (
    <div ref={ref} className="relative shrink-0">
      <button
        type="button"
        aria-label={open ? 'Close account menu' : 'Account menu'}
        aria-expanded={open}
        aria-haspopup="menu"
        onClick={() => setOpen((value) => !value)}
        className={cn(
          'flex items-center gap-2 rounded-xl border py-1.5 ps-1.5 pe-2 text-xs font-bold transition',
          open ? 'border-line-strong bg-surface-3 text-fg' : 'border-line bg-surface text-fg-muted hover:border-line-strong hover:text-fg',
        )}
      >
        <span className="grid size-7 shrink-0 place-items-center rounded-lg bg-brand text-[11px] font-black text-brand-fg uppercase">
          {user.name.trim().charAt(0)}
        </span>
        <span className="hidden max-w-32 truncate lg:inline">{user.name}</span>
        <ChevronDown className={cn('size-3.5 shrink-0 transition', open && 'rotate-180')} />
      </button>

      {open && (
        <div
          role="menu"
          aria-label="Account"
          className="absolute end-0 top-full z-50 mt-2 w-64 rounded-xl border border-line bg-surface p-1 shadow-[var(--shadow-md)]"
        >
          <div className="border-b border-line px-3 py-2.5">
            <p className="truncate text-xs font-bold text-fg">{user.name}</p>
            <p className="mt-0.5 truncate text-[11px] text-fg-subtle">{user.email}</p>
          </div>
          {items.map((item) => ('href' in item
            ? <a key={item.key} href={item.href} target="_blank" rel="noreferrer" role="menuitem" onClick={() => setOpen(false)} className="menu-row">
                <item.icon className="size-4 shrink-0 text-fg-subtle" />
                <span className="truncate">{item.label}</span>
              </a>
            : <Link key={item.key} to={item.to} role="menuitem" onClick={() => setOpen(false)} className="menu-row">
                <item.icon className="size-4 shrink-0 text-fg-subtle" />
                <span className="truncate">{item.label}</span>
              </Link>))}
          <button
            type="button"
            role="menuitem"
            onClick={() => {
              setOpen(false)
              void logout()
            }}
            className="menu-row mt-1 w-full border-t border-line text-danger"
          >
            <LogOut className="size-4 shrink-0" />
            Sign out
          </button>
        </div>
      )}
    </div>
  )
}
