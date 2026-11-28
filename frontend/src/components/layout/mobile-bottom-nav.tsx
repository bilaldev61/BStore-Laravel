import {
  Heart,
  Home,
  Menu as MenuIcon,
  Search as SearchIcon,
  ShoppingBag,
  Truck,
  UserRound,
  type LucideIcon,
} from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { CategoryDrilldown } from '../../features/categories/category-drilldown'
import { useCategories } from '../../features/categories/use-categories'
import { useAuth } from '../../features/auth/auth-context'
import { useCart } from '../../features/cart/cart-context'
import { useWishlist } from '../../features/wishlist/wishlist-context'
import { cn } from '../../lib/cn'
import { formatNumber } from '../../lib/format'

type NavItem = {
  key: string
  label: string
  icon: LucideIcon
  badge?: number
  to?: string
  onClick?: () => void
}

/**
 * Phone-only navigation: a fixed bottom bar (Menu · Wishlist · Cart · My account)
 * plus a left slide-in drawer with two tabs. The drawer replaces the desktop
 * Tier 1 strip and the Tier 3 category bar, which are hidden on small screens.
 * Only real app routes are listed, so every row lands somewhere valid.
 */
export function MobileBottomNav() {
  const [open, setOpen] = useState(false)
  const [tab, setTab] = useState<'categories' | 'menu'>('categories')
  const [term, setTerm] = useState('')
  const { count } = useCart()
  const { count: wishCount } = useWishlist()
  const { user } = useAuth()
  const location = useLocation()
  const navigate = useNavigate()
  const { categories, loading: categoriesLoading } = useCategories()

  const close = () => setOpen(false)

  const menuItems: { key: string; label: string; to: string; icon: LucideIcon }[] = [
    { key: 'home', label: 'Home', to: '/', icon: Home },
    { key: 'orders', label: 'Track your order', to: '/account/orders', icon: Truck },
    { key: 'wishlist', label: 'Wishlist', to: '/wishlist', icon: Heart },
    { key: 'cart', label: 'Cart', to: '/cart', icon: ShoppingBag },
    user
      ? { key: 'account', label: 'My account', to: '/account', icon: UserRound }
      : { key: 'login', label: 'Login / Register', to: '/login', icon: UserRound },
  ]

  const barItems: NavItem[] = [
    { key: 'menu', label: 'Menu', icon: MenuIcon, onClick: () => setOpen(true) },
    { key: 'wishlist', label: 'Wishlist', icon: Heart, to: '/wishlist', badge: wishCount },
    { key: 'cart', label: 'Cart', icon: ShoppingBag, to: '/cart', badge: count },
    { key: 'account', label: 'My account', icon: UserRound, to: user ? '/account' : '/login' },
  ]

  function runSearch(event: FormEvent) {
    event.preventDefault()
    const value = term.trim()
    close()
    navigate(value ? `/products?search=${encodeURIComponent(value)}` : '/products')
  }

  return (
    <>
      {open && (
        <div className="fixed inset-0 z-50 sm:hidden" role="dialog" aria-modal="true" aria-label="Menu">
          <button type="button" aria-label="Close menu" onClick={close} className="absolute inset-0 bg-black/40" />
          <aside className="absolute inset-y-0 start-0 flex w-[85%] max-w-xs flex-col border-e border-line bg-surface shadow-[var(--shadow-lg)]">
            <form onSubmit={runSearch} className="flex items-center gap-2 border-b border-line px-4 py-3">
              <input
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                placeholder="Search for products"
                aria-label="Search for products"
                className="min-w-0 flex-1 bg-transparent text-sm text-fg outline-none placeholder:text-fg-subtle"
              />
              <button
                type="submit"
                aria-label="Search"
                className="grid size-8 shrink-0 place-items-center rounded-full text-fg-muted transition hover:bg-surface-2"
              >
                <SearchIcon className="size-4" />
              </button>
            </form>

            <div className="grid grid-cols-2 border-b border-line bg-surface-2 text-xs font-bold uppercase">
              <button
                type="button"
                onClick={() => setTab('categories')}
                aria-pressed={tab === 'categories'}
                className={cn('border-b-2 py-3 transition', tab === 'categories' ? 'border-brand text-fg' : 'border-transparent text-fg-subtle')}
              >
                Categories
              </button>
              <button
                type="button"
                onClick={() => setTab('menu')}
                aria-pressed={tab === 'menu'}
                className={cn('border-b-2 py-3 transition', tab === 'menu' ? 'border-brand text-fg' : 'border-transparent text-fg-subtle')}
              >
                Menu
              </button>
            </div>

            <div className="flex-1 overflow-y-auto">
              {tab === 'categories' ? (
                <CategoryDrilldown categories={categories} loading={categoriesLoading} onNavigate={close} />
              ) : (
                <ul className="list-none p-0">
                  {menuItems.map((item) => (
                    <li key={item.key} className="border-b border-line">
                      <Link
                        to={item.to}
                        onClick={close}
                        className="flex items-center gap-2.5 px-4 py-3.5 text-sm font-semibold text-fg transition hover:bg-surface-2"
                      >
                        <item.icon className="size-4 shrink-0 text-fg-subtle" />
                        {item.label}
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </aside>
        </div>
      )}

      <nav aria-label="Primary" className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface sm:hidden">
        <ul className="mx-auto grid max-w-lg list-none grid-cols-4 p-0">
          {barItems.map((item) => {
            const isActive = item.key === 'menu' ? open : item.to ? location.pathname.startsWith(item.to) : false
            const content = (
              <>
                <span className="relative grid size-6 place-items-center">
                  <item.icon className="size-5" />
                  {item.badge ? (
                    <span className="absolute -end-2 -top-2 grid min-w-4 place-items-center rounded-full bg-accent px-1 text-[10px] font-bold text-white tabular-nums">
                      {formatNumber(item.badge)}
                    </span>
                  ) : null}
                </span>
                <span className="text-[10px] font-bold leading-none">{item.label}</span>
              </>
            )
            const stateClass = cn(
              'flex flex-1 flex-col items-center gap-1 py-2.5 transition',
              isActive ? 'text-brand' : 'text-fg-muted',
            )

            return (
              <li key={item.key} className="flex">
                {item.to ? (
                  <Link to={item.to} className={stateClass}>{content}</Link>
                ) : (
                  <button type="button" onClick={item.onClick} className={stateClass}>{content}</button>
                )}
              </li>
            )
          })}
        </ul>
      </nav>
    </>
  )
}
