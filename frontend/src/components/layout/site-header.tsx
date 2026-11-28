import { ChevronDown, Heart, Info, LayoutGrid, Phone, Search, ShoppingBag, Truck, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useCart } from '../../features/cart/cart-context'
import { useCategories } from '../../features/categories/use-categories'
import { CATEGORIES } from '../../features/home/data'
import { fetchSuggestions } from '../../features/products/api'
import { useSiteName } from '../../features/site/use-site-name'
import { useWishlist } from '../../features/wishlist/wishlist-context'
import type { SearchSuggestions } from '../../types/api'
import { cn } from '../../lib/cn'
import { formatNumber } from '../../lib/format'
import { AccountMenu } from './account-menu'
import { ThemeToggle } from './theme-toggle'

const ALL_ITEMS_LABEL = 'All products'

export function SiteHeader() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const { count } = useCart()
  const { count: wishCount } = useWishlist()
  const siteName = useSiteName()
  const { categories } = useCategories()

  const category = params.get('category') ?? ''
  const search = params.get('search') ?? ''
  const [input, setInput] = useState(search)
  const [suggestionResult, setSuggestions] = useState<{ term: string; data: SearchSuggestions } | null>(null)
  const suggestions = suggestionResult?.term === input.trim() ? suggestionResult.data : null
  const [focused, setFocused] = useState(false)
  const [active, setActive] = useState(-1)

  useEffect(() => {
    const term = input.trim()
    if (term.length < 2) return
    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      fetchSuggestions(term, controller.signal)
        .then((response) => {
          if (controller.signal.aborted) return
          setSuggestions({ term, data: response.data })
          setActive(-1)
        })
        .catch(() => undefined)
    }, 250)
    return () => {
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [input])

  const suggestionLinks = suggestions && input.trim().length >= 2
    ? [
        ...suggestions.products.map((item) => ({
          key: `p${item.id}`,
          label: item.name,
          hint: item.category ?? 'Product',
          to: `/products/${item.slug}`,
        })),
        ...suggestions.categories.map((item) => ({
          key: `c${item.id}`,
          label: item.name,
          hint: 'Category',
          to: `/products?category=${item.slug}`,
        })),
        ...suggestions.brands.map((item) => ({
          key: `b${item.id}`,
          label: item.name,
          hint: 'Brand',
          to: `/products?brand=${item.slug}`,
        })),
      ]
    : []
  const showSuggestions = focused && suggestionLinks.length > 0

  function goTo(target: string) {
    setFocused(false)
    navigate(target)
  }

  function onInputKeyDown(event: React.KeyboardEvent) {
    if (!showSuggestions) return
    if (event.key === 'ArrowDown') {
      event.preventDefault()
      setActive((value) => (value + 1) % suggestionLinks.length)
    } else if (event.key === 'ArrowUp') {
      event.preventDefault()
      setActive((value) => (value <= 0 ? suggestionLinks.length - 1 : value - 1))
    } else if (event.key === 'Enter' && active >= 0 && suggestionLinks[active]) {
      event.preventDefault()
      goTo(suggestionLinks[active].to)
    } else if (event.key === 'Escape') {
      setFocused(false)
    }
  }

  // Keep the field in sync when the term is changed from outside (e.g. cleared elsewhere).
  const [seenSearch, setSeenSearch] = useState(search)
  if (seenSearch !== search) {
    setSeenSearch(search)
    setInput(search)
  }

  function submit(event: React.FormEvent) {
    event.preventDefault()
    setFocused(false)
    const term = input.trim()
    navigate(term ? `/products?search=${encodeURIComponent(term)}` : '/products')
  }

  // Top-level categories come from the API; the static list is only a fallback
  // while the tree is loading or if the backend is unreachable. Sub-categories
  // (children) and their own children (grandchildren) feed the nested hover
  // dropdown; the fallback has none.
  type NavLeaf = { slug: string; name: string }
  type NavChild = NavLeaf & { children: NavLeaf[] }
  type NavEntry = { slug: string; name: string; children: NavChild[] }
  const navLinks: NavEntry[] = [
    { slug: '', name: ALL_ITEMS_LABEL, children: [] },
    ...(categories.length > 0
      ? categories.map((item) => ({
          slug: item.slug,
          name: item.name,
          children: (item.children ?? []).map((child) => ({
            slug: child.slug,
            name: child.name,
            children: (child.children ?? []).map((grand) => ({ slug: grand.slug, name: grand.name })),
          })),
        }))
      : CATEGORIES.map((item) => ({ slug: item.slug, name: item.name, children: [] }))),
  ]

  const [megaOpen, setMegaOpen] = useState(false)
  const navRef = useRef<HTMLDivElement>(null)

  // Close the "All categories" panel when clicking anywhere outside the bar.
  useEffect(() => {
    if (!megaOpen) return
    function onDocMouseDown(event: MouseEvent) {
      if (navRef.current && !navRef.current.contains(event.target as Node)) setMegaOpen(false)
    }
    document.addEventListener('mousedown', onDocMouseDown)
    return () => document.removeEventListener('mousedown', onDocMouseDown)
  }, [megaOpen])

  return (
    <header>
      {/* Tier 1: utility strip. Desktop only — phones get these links in the bottom "Menu" drawer. */}
      <div className="hidden bg-fg text-bg sm:block">
        <div className="container-page flex items-center justify-between gap-4 py-1.5 text-[11px] font-semibold">
          <nav className="flex min-w-0 items-center gap-3">
            <Link to="/about-us" className="inline-flex items-center gap-1.5 text-bg/80 transition hover:text-bg">
              <Info className="size-3.5 shrink-0" />
              About Us
            </Link>
            <span aria-hidden className="text-bg/30">|</span>
            <Link to="/contacts" className="inline-flex items-center gap-1.5 text-bg/80 transition hover:text-bg">
              <Phone className="size-3.5 shrink-0" />
              Contact
            </Link>
          </nav>
          <nav className="flex shrink-0 items-center gap-3">
            <Link to="/account/orders" className="inline-flex items-center gap-1.5 text-bg/80 transition hover:text-bg">
              <Truck className="size-3.5" />
              Track your order
            </Link>
            <span aria-hidden className="text-bg/30">|</span>
            <Link to="/wishlist" className="inline-flex items-center gap-1.5 text-bg/80 transition hover:text-bg">
              <Heart className="size-3.5" />
              Wishlist
              {wishCount > 0 ? (
                <span className="grid min-w-4 place-items-center rounded-full bg-bg px-1 text-[10px] font-bold text-fg tabular-nums">
                  {formatNumber(wishCount)}
                </span>
              ) : null}
            </Link>
          </nav>
        </div>
      </div>

      {/* Tier 2 + Tier 3 stick together once the utility strip has scrolled off. */}
      <div className="sticky top-0 z-50">
        {/* Tier 2: logo, search, account */}
        <div className="border-b border-line bg-surface/80 backdrop-blur-xl">
          <div className="container-page flex flex-wrap items-center gap-x-3 gap-y-2.5 py-2.5 sm:flex-nowrap sm:py-3">
            <Link to="/" className="flex shrink-0 items-center gap-2 text-sm font-extrabold text-fg">
              <span className="grid size-9 place-items-center rounded-xl bg-brand text-brand-fg shadow-[var(--shadow-md)]">
                <ShoppingBag className="size-5" />
              </span>
              <span className="max-w-[8rem] truncate sm:max-w-none">{siteName}</span>
            </Link>

            <form
              onSubmit={submit}
              role="search"
              onFocus={() => setFocused(true)}
              onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setFocused(false)
              }}
              className="relative order-last flex w-full min-w-0 items-center gap-2 rounded-xl border border-line bg-surface-2 px-3 py-2 transition focus-within:border-brand focus-within:bg-surface focus-within:shadow-[0_0_0_4px_var(--ring)] sm:order-none sm:w-auto sm:max-w-2xl sm:flex-1"
            >
              <Search className="size-4 shrink-0 text-fg-subtle" />
              <input
                value={input}
                onChange={(event) => setInput(event.target.value)}
                onKeyDown={onInputKeyDown}
                autoComplete="off"
                placeholder="Search products or brands…"
                aria-label="Search products"
                className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle sm:text-sm"
              />
              {input && (
                <button
                  type="button"
                  aria-label="Clear search"
                  onClick={() => {
                    setInput('')
                    navigate('/products')
                  }}
                  className="grid size-8 shrink-0 place-items-center rounded-full text-fg-subtle transition hover:bg-surface-3 hover:text-fg sm:size-6"
                >
                  <X className="size-3.5" />
                </button>
              )}
              {showSuggestions && (
                <ul
                  role="listbox"
                  className="absolute inset-x-0 top-full z-50 mt-2 max-h-[60vh] list-none overflow-y-auto rounded-xl border border-line bg-surface p-1 shadow-[var(--shadow-md)]"
                >
                  {suggestionLinks.map((item, index) => (
                    <li key={item.key} role="option" aria-selected={index === active}>
                      <button
                        type="button"
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={() => goTo(item.to)}
                        className={cn(
                          'flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-start text-xs transition sm:py-2',
                          index === active ? 'bg-surface-3 text-fg' : 'text-fg-muted hover:bg-surface-2',
                        )}
                      >
                        <span className="truncate">{item.label}</span>
                        <span className="shrink-0 text-[10px] text-fg-subtle">{item.hint}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </form>

            {/* One group at the end of the bar: the basket, the theme and whatever the account can reach. */}
            <div className="ms-auto flex shrink-0 items-center gap-2">
              <Link
                to="/cart"
                aria-label="Cart"
                className="btn btn-secondary btn-icon relative hidden shrink-0 sm:inline-flex"
              >
                <ShoppingBag className="size-4" />
                {count > 0 ? (
                  <span className="absolute -end-1.5 -top-1.5 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[10px] font-bold text-white tabular-nums">
                    {formatNumber(count)}
                  </span>
                ) : null}
              </Link>

              <ThemeToggle />
              <AccountMenu />
            </div>
          </div>
        </div>

        {/* Tier 3: category navigation on the brand bar. A single row that scrolls
            sideways (never wraps into new rows), led by an "All categories" button
            that opens a full-width panel of the whole tree. Phones use the bottom
            "Menu" drawer instead, so this bar is desktop-only. */}
        <nav aria-label="Product categories" className="hidden border-b border-line bg-brand text-brand-fg sm:block">
          <div ref={navRef} className="container-page relative flex items-center gap-2 py-1">
            <button
              type="button"
              onClick={() => setMegaOpen((value) => !value)}
              aria-expanded={megaOpen}
              className={cn(
                'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-bold transition',
                megaOpen ? 'bg-brand-fg/15 text-brand-fg' : 'text-brand-fg hover:bg-brand-fg/10',
              )}
            >
              <LayoutGrid className="size-4" />
              All categories
              <ChevronDown className={cn('size-3.5 transition', megaOpen && 'rotate-180')} />
            </button>

            <div className="scrollbar-none flex min-w-0 flex-1 items-center gap-1 overflow-x-auto">
              {navLinks.map((item) => {
                const isActive = category === item.slug
                return (
                  <Link
                    key={item.slug || 'all'}
                    to={item.slug ? `/products?category=${item.slug}` : '/products'}
                    aria-current={isActive ? 'page' : undefined}
                    onClick={() => setMegaOpen(false)}
                    className={cn(
                      'inline-flex shrink-0 items-center px-3 py-2 text-sm font-bold transition whitespace-nowrap',
                      isActive
                        ? 'text-brand-fg underline decoration-2 underline-offset-[6px]'
                        : 'text-brand-fg/80 hover:text-brand-fg',
                    )}
                  >
                    {item.name}
                  </Link>
                )
              })}
            </div>

            {megaOpen ? (
              <div className="absolute inset-x-0 top-full z-50 rounded-b-xl border border-line bg-surface p-5 shadow-[var(--shadow-lg)]">
                <ul className="grid list-none grid-cols-2 gap-x-6 gap-y-6 sm:grid-cols-3 lg:grid-cols-4">
                  {navLinks
                    .filter((item) => item.slug)
                    .map((item) => (
                      <li key={item.slug}>
                        <Link
                          to={`/products?category=${item.slug}`}
                          onClick={() => setMegaOpen(false)}
                          className="block text-sm font-extrabold text-fg transition hover:text-brand"
                        >
                          {item.name}
                        </Link>
                        {item.children.length > 0 ? (
                          <ul className="mt-2 list-none space-y-1">
                            {item.children.map((child) => (
                              <li key={child.slug}>
                                <Link
                                  to={`/products?category=${child.slug}`}
                                  onClick={() => setMegaOpen(false)}
                                  className="block text-xs font-semibold text-fg-muted transition hover:text-fg"
                                >
                                  {child.name}
                                </Link>
                              </li>
                            ))}
                          </ul>
                        ) : null}
                      </li>
                    ))}
                </ul>
              </div>
            ) : null}
          </div>
        </nav>
      </div>
    </header>
  )
}
