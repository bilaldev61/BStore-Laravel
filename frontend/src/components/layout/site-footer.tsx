import { ArrowUp, ChevronRight, Headphones, Lock, Mail, Package, RotateCcw, ShoppingBag, Truck, UserRound } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useCategories } from '../../features/categories/use-categories'
import { CATEGORIES } from '../../features/home/data'
import { useSiteName } from '../../features/site/use-site-name'

/** Only routes that actually exist, so every footer link lands somewhere real. */
const HELP_LINKS = [
  { to: '/about-us', label: 'About us' },
  { to: '/contacts', label: 'Contact us' },
  { to: '/cart', label: 'Shopping cart' },
  { to: '/wishlist', label: 'Wishlist' },
]

// The storefront is buyer-only; the marketplace is managed from the admin panel.
// These are the signed-in account actions, kept separate from the help links above.
const ACCOUNT_LINKS = [
  { to: '/account', label: 'My account' },
  { to: '/account/orders', label: 'Track your orders' },
  { to: '/account/addresses', label: 'Saved addresses' },
  { to: '/login', label: 'Sign in' },
  { to: '/register', label: 'Create an account' },
]

/**
 * The band keeps a fixed ink palette in both themes, so its tints are literal
 * rgb triplets: the semantic tokens flip to their light-mode values in the dark
 * theme, which would read as muddy against a always-dark footer.
 */
const ASSURANCES = [
  { icon: Lock, label: 'Secure checkout', note: 'Encrypted payment hand-off', tint: '129, 140, 248' },
  { icon: Truck, label: 'Fast nationwide delivery', note: 'Tracked from dispatch', tint: '103, 200, 240' },
  { icon: RotateCcw, label: '7-day returns', note: 'No-restocking on defects', tint: '79, 211, 154' },
  { icon: Headphones, label: 'Support every day', note: 'Answers within a day', tint: '255, 138, 107' },
]

const HEAD = 'mb-4 text-[11px] font-bold uppercase tracking-[0.16em] text-white/40'
const ROW =
  'group -mx-2 inline-flex w-fit max-w-full items-center gap-1.5 rounded-lg px-2 py-1 text-sm text-white/60 transition hover:bg-white/10 hover:text-white'

export function SiteFooter() {
  const year = new Date().getFullYear()
  const siteName = useSiteName()
  const { categories } = useCategories()
  // Real top-level categories; the static list is a fallback and supplies icon hints.
  const categoryList = categories.length > 0 ? categories : CATEGORIES
  // Cap the footer list so the column can't grow downward forever as categories
  // are added; the remainder is reachable via the "View all categories" link.
  const MAX_FOOTER_CATEGORIES = 8
  const visibleCategories = categoryList.slice(0, MAX_FOOTER_CATEGORIES)
  const hasMoreCategories = categoryList.length > MAX_FOOTER_CATEGORIES

  function backToTop() {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' })
  }

  return (
    <footer
      className="relative mt-16 overflow-hidden text-white"
      style={{ background: 'linear-gradient(165deg, #101017 0%, #171722 52%, #1e1830 100%)' }}
    >
      {/* Accent hairline and a soft brand glow: the two things that stop an ink
          block from reading as a plain dark rectangle. */}
      <span
        aria-hidden
        className="absolute inset-x-0 top-0 h-px"
        style={{ background: 'linear-gradient(90deg, transparent, var(--brand) 25%, var(--accent) 70%, transparent)' }}
      />
      <span
        aria-hidden
        className="pointer-events-none absolute -top-32 start-1/2 size-[34rem] -translate-x-1/2 rounded-full bg-brand/20 blur-[110px]"
      />

      {/* Trust bar: the assurances were three lines of quiet body copy, which is
          why the footer felt unfinished. They now lead the block. */}
      <div className="relative border-b border-white/10">
        <div className="container-page grid grid-cols-1 gap-x-6 gap-y-6 py-9 min-[400px]:grid-cols-2 lg:grid-cols-4">
          {ASSURANCES.map((item) => (
            <div key={item.label} className="flex items-center gap-3">
              <span
                aria-hidden
                className="grid size-10 shrink-0 place-items-center rounded-xl border border-white/10"
                style={{ background: `rgb(${item.tint} / 0.14)`, color: `rgb(${item.tint})` }}
              >
                <item.icon className="size-5" />
              </span>
              <span className="min-w-0">
                <span className="block text-sm font-bold leading-5">{item.label}</span>
                <span className="block text-[11px] leading-4 text-white/45">{item.note}</span>
              </span>
            </div>
          ))}
        </div>
      </div>

      <div className="container-page relative grid gap-x-8 gap-y-10 py-12 sm:grid-cols-2 lg:grid-cols-12 lg:py-14">
        <div className="sm:col-span-2 lg:col-span-3">
          <Link to="/" className="flex items-center gap-2.5 text-lg font-black text-white">
            <span className="grid size-10 place-items-center rounded-xl bg-white/10 ring-1 ring-white/15">
              <ShoppingBag className="size-5 text-[#a5a9ff]" />
            </span>
            {siteName}
          </Link>
          <p className="mt-4 max-w-sm text-sm leading-6 text-white/55">
            {siteName} is your one-stop marketplace — electronics, home goods, fashion and more,
            with one basket and one checkout.
          </p>
          <div className="mt-5 flex flex-wrap items-center gap-2.5">
            <Link to="/products" className="btn btn-primary btn-sm inline-flex">
              <ShoppingBag className="size-4" />
              Browse all products
            </Link>
            <Link
              to="/contacts"
              className="btn btn-sm inline-flex border border-white/20 text-white hover:bg-white/10"
            >
              <Mail className="size-4" />
              Talk to us
            </Link>
          </div>
        </div>

        <nav aria-label="Product categories" className="lg:col-span-4">
          <h2 className={HEAD}>Shop by category</h2>
          {/* Two sub-columns keep the list short; a single tall column is what
              made the old footer look lopsided next to the brand block. */}
          <ul className="grid list-none gap-x-6 gap-y-1 p-0 sm:grid-cols-2">
            <li>
              <Link to="/products" className={ROW}>
                <ShoppingBag className="size-4 shrink-0 text-white/35 transition group-hover:text-[#a5a9ff]" />
                All products
              </Link>
            </li>
            {visibleCategories.map((category) => {
              const Icon = CATEGORIES.find((item) => item.slug === category.slug)?.icon ?? Package
              return (
                <li key={category.slug} className="min-w-0">
                  <Link to={`/products?category=${category.slug}`} className={ROW}>
                    <Icon className="size-4 shrink-0 text-white/35 transition group-hover:text-[#a5a9ff]" />
                    <span className="truncate">{category.name}</span>
                  </Link>
                </li>
              )
            })}
            {hasMoreCategories ? (
              <li>
                <Link to="/products" className="inline-flex items-center gap-1 text-sm font-bold text-[#a5a9ff] hover:underline">
                  View all categories
                  <ChevronRight className="size-3.5" />
                </Link>
              </li>
            ) : null}
          </ul>
        </nav>

        <nav aria-label="Help and company" className="lg:col-span-3">
          <h2 className={HEAD}>Get help</h2>
          <ul className="list-none space-y-1 p-0">
            {HELP_LINKS.map((link) => (
              <li key={link.label}>
                <Link to={link.to} className={ROW}>
                  {link.label}
                  <ChevronRight className="size-3.5 text-white/25 transition group-hover:translate-x-0.5 group-hover:text-white/60" />
                </Link>
              </li>
            ))}
          </ul>
        </nav>

        <nav aria-label="Your account" className="lg:col-span-2">
          <h2 className={HEAD}>
            <span className="inline-flex items-center gap-1.5">
              <UserRound className="size-3.5 text-[#a5a9ff]" />
              Your account
            </span>
          </h2>
          <ul className="list-none space-y-1 p-0">
            {ACCOUNT_LINKS.map((link) => (
              <li key={link.label}>
                <Link to={link.to} className={ROW}>
                  {link.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>

      <div className="relative border-t border-white/10">
        <div className="container-page flex flex-col items-start gap-4 py-6 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-xs leading-6 text-white/45">
            © {year} {siteName}. All rights reserved.
            <span aria-hidden className="mx-1.5 text-white/20">·</span>
            Everything you need, from one trusted marketplace.
          </p>
          <button
            type="button"
            onClick={backToTop}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-3.5 text-xs font-bold text-white/70 transition hover:bg-white/15 hover:text-white"
          >
            Back to top
            <ArrowUp className="size-3.5" />
          </button>
        </div>
      </div>
    </footer>
  )
}
