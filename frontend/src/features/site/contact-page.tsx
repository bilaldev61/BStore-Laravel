import { Link } from 'react-router-dom'
import { Mail, MessageSquare, Clock } from 'lucide-react'
import { useSiteName } from './use-site-name'
import { ContactForm } from './contact-form'

/**
 * Support mailbox derived from the deployed hostname, so it stays correct in
 * every environment instead of pointing at a hardcoded domain. Local hosts
 * have no real mail domain, so the card is hidden and the form is the channel.
 */
function supportEmail(): string | null {
  if (typeof window === 'undefined') return null
  const host = window.location.hostname
  return /^[^.]+\.[^.]+$/.test(host) ? `support@${host}` : null
}

type Channel = {
  icon: typeof Mail
  title: string
  value: string
  href: string | null
  note: string
}

/**
 * Public "Contact" page. Reached from the header utility strip and the footer.
 */
export function ContactPage() {
  const siteName = useSiteName()
  const email = supportEmail()

  const channels: Channel[] = [
    ...(email
      ? [{
          icon: Mail,
          title: 'Email',
          value: email,
          href: `mailto:${email}`,
          note: 'For order issues, refunds and general questions.',
        }]
      : []),
    { icon: MessageSquare, title: 'Contact form', value: 'Write to us below', href: null, note: 'Every message lands in the support queue and gets answered by the team.' },
    { icon: Clock, title: 'Opening hours', value: 'Every day, 9:00 – 21:00', href: null, note: 'Support and order handling seven days a week.' },
  ]

  return (
    <section className="container-page max-w-4xl py-8 sm:py-12">
      <h1 className="page-title sm:mb-6">Contact {siteName}</h1>

      <p className="mt-4 max-w-2xl text-sm leading-7 text-fg-muted">
        Questions about an order, a return or a product? Reach us through any of the channels
        below — a member of our buyer support team will get back to you as soon as possible.
      </p>

      <div className="mt-8 grid gap-4 sm:grid-cols-2">
        {channels.map((item) => {
          const card = (
            <div className="card flex h-full gap-4 px-5 py-5">
              <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">
                <item.icon className="size-5" />
              </span>
              <div className="min-w-0">
                <h2 className="text-sm font-bold text-fg">{item.title}</h2>
                <p className="mt-1 truncate text-sm font-semibold text-brand">{item.value}</p>
                <p className="mt-1 text-xs leading-6 text-fg-muted">{item.note}</p>
              </div>
            </div>
          )
          return item.href ? (
            <a key={item.title} href={item.href} className="block transition hover:opacity-90">
              {card}
            </a>
          ) : (
            <div key={item.title}>{card}</div>
          )
        })}
      </div>

      <div className="mt-8">
        <ContactForm />
      </div>

      <div className="mt-8 flex flex-wrap items-center gap-3">
        <Link to="/account/orders" className="btn btn-primary btn-sm inline-flex">
          <MessageSquare className="size-4" />
          Track your order
        </Link>
        <Link to="/about-us" className="btn btn-secondary btn-sm inline-flex">
          About us
        </Link>
      </div>
    </section>
  )
}
