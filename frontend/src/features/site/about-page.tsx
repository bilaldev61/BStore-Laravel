import { Link } from 'react-router-dom'
import { ShoppingBag, Truck, RotateCcw, Headphones } from 'lucide-react'
import { useSiteName } from './use-site-name'

const VALUES = [
  { icon: ShoppingBag, title: 'One trusted marketplace', body: 'Electronics, home goods, fashion and more — a single basket and a single checkout.' },
  { icon: Truck, title: 'Fast nationwide delivery', body: 'Every order is prepared and shipped quickly, with tracking from checkout to your door.' },
  { icon: RotateCcw, title: '7-day returns', body: 'Changed your mind? Eligible items can be returned within seven days of delivery.' },
  { icon: Headphones, title: 'Support every day', body: 'Our buyer support team is available every day of the week to help with orders.' },
]

/**
 * Public "About Us" page. Reached from the header utility strip and the footer.
 */
export function AboutPage() {
  const siteName = useSiteName()

  return (
    <section className="container-page max-w-4xl py-8 sm:py-12">
      <h1 className="page-title sm:mb-6">About {siteName}</h1>

      <p className="mt-4 max-w-2xl text-sm leading-7 text-fg-muted">
        {siteName} is your one-stop marketplace. We bring everyday electronics, home goods,
        fashion and more together in one place, so you can browse, compare and check out in a
        single basket — no jumping between sites, no separate logins.
      </p>
      <p className="mt-3 max-w-2xl text-sm leading-7 text-fg-muted">
        Everything is curated, stocked and shipped by our own team. That means consistent pricing,
        reliable delivery and one point of contact whenever you need help with an order.
      </p>

      <div className="mt-8 grid gap-4 sm:grid-cols-2">
        {VALUES.map((item) => (
          <div key={item.title} className="card flex gap-4 px-5 py-5">
            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">
              <item.icon className="size-5" />
            </span>
            <div>
              <h2 className="text-sm font-bold text-fg">{item.title}</h2>
              <p className="mt-1 text-xs leading-6 text-fg-muted">{item.body}</p>
            </div>
          </div>
        ))}
      </div>

      <div className="mt-8 flex flex-wrap items-center gap-3">
        <Link to="/products" className="btn btn-primary btn-sm inline-flex">
          <ShoppingBag className="size-4" />
          Browse all products
        </Link>
        <Link to="/contacts" className="btn btn-secondary btn-sm inline-flex">
          Contact us
        </Link>
      </div>
    </section>
  )
}
