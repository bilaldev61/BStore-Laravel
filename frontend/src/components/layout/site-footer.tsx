import { ChevronLeft, Headphones, Lock, Package, RotateCcw, ShoppingBag, Truck, UserRound } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useCategories } from '../../features/categories/use-categories'
import { CATEGORIES } from '../../features/home/data'
import { useSiteName } from '../../features/site/use-site-name'
import { cn } from '../../lib/cn'

/** Only routes that actually exist, so every footer link lands somewhere real. */
const CARE_LINKS = [
  { to: '/cart', label: 'Shopping cart' },
  { to: '/login', label: 'Sign in' },
  { to: '/register', label: 'Create an account' },
]

// The storefront is buyer-only; the marketplace is managed from the admin panel.
// These are the signed-in account actions, kept separate from the care links above.
const ACCOUNT_LINKS = [
  { to: '/account', label: 'My account' },
  { to: '/account/orders', label: 'Track your orders' },
  { to: '/account/addresses', label: 'Saved addresses' },
]

const ASSURANCES = [
  { icon: Lock, label: 'Secure checkout' },
  { icon: Truck, label: 'Fast nationwide delivery' },
  { icon: RotateCcw, label: '7-day returns' },
  { icon: Headphones, label: 'Support every day' },
]

export function SiteFooter() {
  const year = new Date().getFullYear()
  const siteName = useSiteName()
  const { categories } = useCategories()
  // Real top-level categories; the static list is a fallback and supplies icon/tint hints.
  const categoryList = categories.length > 0 ? categories : CATEGORIES
  // Cap the footer list so the column can't grow downward forever as categories
  // are added; the remainder is reachable via the "View all categories" link.
  const MAX_FOOTER_CATEGORIES = 8
  const visibleCategories = categoryList.slice(0, MAX_FOOTER_CATEGORIES)
  const hasMoreCategories = categoryList.length > MAX_FOOTER_CATEGORIES

  return (
    <footer className="mt-16 border-t border-line bg-surface">
      <div className="container-page grid gap-x-8 gap-y-10 py-12 sm:grid-cols-2 lg:grid-cols-12 lg:py-14">
        <div className="lg:col-span-4">
          <Link to="/" className="flex items-center gap-2.5 text-lg font-black text-fg">
            <span className="grid size-9 place-items-center rounded-xl bg-brand text-brand-fg shadow-[var(--shadow-md)]">
              <ShoppingBag className="size-5" />
            </span>
            {siteName}
          </Link>
          <p className="mt-4 max-w-sm text-xs leading-7 text-fg-muted">
            {siteName} is your one-stop marketplace — electronics, home goods, fashion and more, with one basket and one checkout.
          </p>
          <div className="mt-5 grid gap-2.5">
            {ASSURANCES.map((item) => (
              <p key={item.label} className="flex items-center gap-2 text-[11px] text-fg-subtle">
                <item.icon className="size-4 shrink-0 text-brand" />
                {item.label}
              </p>
            ))}
          </div>

          <Link to="/products" className="btn btn-primary btn-sm mt-6 inline-flex">
            <ShoppingBag className="size-4" />
            Browse all products
          </Link>
        </div>

        <nav aria-label="Product categories" className="lg:col-span-3">
          <h2 className="mb-4 text-xs font-bold text-fg">Shop by category</h2>
          <ul className="list-none space-y-2.5 p-0 text-xs text-fg-muted">
            <li>
              <Link to="/products" className="inline-flex items-center gap-2 transition hover:text-brand">
                <ShoppingBag className="size-3.5 shrink-0 text-fg-subtle" />
                All products
              </Link>
            </li>
            {visibleCategories.map((category) => {
              const hint = CATEGORIES.find((item) => item.slug === category.slug)
              const Icon = hint?.icon ?? Package
              return (
                <li key={category.slug} className="min-w-0">
                  <Link
                    to={`/products?category=${category.slug}`}
                    className="inline-flex max-w-full items-center gap-2 transition hover:text-brand"
                  >
                    <Icon className={cn('size-3.5 shrink-0', hint?.tint ?? 'text-brand')} />
                    <span className="truncate">{category.name}</span>
                  </Link>
                </li>
              )
            })}
            {hasMoreCategories ? (
              <li>
                <Link to="/products" className="font-semibold text-brand transition hover:underline">
                  View all categories
                </Link>
              </li>
            ) : null}
          </ul>
        </nav>

        <nav aria-label="Customer care" className="lg:col-span-2">
          <h2 className="mb-4 text-xs font-bold text-fg">Customer care</h2>
          <ul className="list-none space-y-2.5 p-0 text-xs text-fg-muted">
            {CARE_LINKS.map((link) => (
              <li key={link.to}>
                <Link to={link.to} className="transition hover:text-brand">{link.label}</Link>
              </li>
            ))}
          </ul>
        </nav>

        <nav aria-label="Your account" className="lg:col-span-3">
          <h2 className="mb-4 flex items-center gap-2 text-xs font-bold text-fg">
            <UserRound className="size-4 text-brand" /> Your account
          </h2>
          <ul className="list-none space-y-2.5 p-0 text-xs text-fg-muted">
            {ACCOUNT_LINKS.map((link) => (
              <li key={link.to}>
                <Link to={link.to} className="inline-flex items-center gap-1.5 transition hover:text-brand">
                  {link.label}
                  <ChevronLeft className="size-3.5 rotate-180 text-fg-subtle" />
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>

      <div className="border-t border-line">
        <div className="container-page flex flex-col items-center justify-between gap-2 py-5 text-[11px] text-fg-subtle sm:flex-row">
          <p>© {year} {siteName}. All rights reserved.</p>
          <p>Everything you need, from one trusted marketplace.</p>
        </div>
      </div>
    </footer>
  )
}
