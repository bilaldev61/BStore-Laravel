import { useEffect } from 'react'
import { ADMIN_PANEL_URL } from '../lib/admin-panel'

/**
 * Hand-off for old `/admin` bookmarks.
 *
 * The panel is no longer a React area: it is rendered by the Laravel backend and
 * signs people in through its own session guard, so this only redirects the
 * browser and never calls the token-based API.
 */
export function AdminRedirectPage() {
  useEffect(() => {
    window.location.replace(ADMIN_PANEL_URL)
  }, [])

  return <p className="px-4 py-16 text-center text-sm text-fg-muted">Opening the admin panel…</p>
}
