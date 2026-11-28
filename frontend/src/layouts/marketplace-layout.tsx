import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { MobileBottomNav } from '../components/layout/mobile-bottom-nav'
import { SiteFooter } from '../components/layout/site-footer'
import { SiteHeader } from '../components/layout/site-header'

export function MarketplaceLayout() {
  // React Router keeps the previous scroll offset on navigation, so a freshly loaded
  // page can appear scrolled into the middle. Jump to the top when the PATH changes.
  // We deliberately ignore the query string: filtering by category/search/sort happens
  // on the same /products page, and resetting scroll there while the grid reloads is
  // what caused the flicker. Same-page filters should leave the reader where they are.
  const { pathname } = useLocation()
  useEffect(() => {
    window.scrollTo(0, 0)
  }, [pathname])

  return (
    <div className="flex min-h-screen flex-col bg-bg pb-14 font-sans text-fg sm:pb-0">
      <SiteHeader />
      <main className="flex-1">
        <Outlet />
      </main>
      <SiteFooter />
      <MobileBottomNav />
    </div>
  )
}
