import { BASE_URL } from './api/client'

/**
 * The admin panel is server-rendered by the Laravel backend, not by this app.
 *
 * It authenticates through its own session guard, so it opens as a plain browser
 * page on the API origin instead of a React route. Set VITE_ADMIN_PANEL_URL when
 * the panel is served from a different host or behind an extra path prefix.
 */
export const ADMIN_PANEL_URL =
  import.meta.env.VITE_ADMIN_PANEL_URL ?? `${new URL(BASE_URL, window.location.origin).origin}/admin`
