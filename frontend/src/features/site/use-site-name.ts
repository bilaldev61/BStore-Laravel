import { useEffect, useState } from 'react'
import { api } from '../../lib/api/client'

const FALLBACK = 'Marketplace'
const STORAGE_KEY = 'sm_site_name'

// One in-flight request shared by every caller (header, footer) per page load.
let pending: Promise<string> | null = null

/** Last name we managed to load, so a reload paints the brand without a flash. */
function initialName(): string {
  if (typeof window === 'undefined') return FALLBACK
  return window.localStorage.getItem(STORAGE_KEY) ?? FALLBACK
}

function loadSiteName(): Promise<string> {
  if (!pending) {
    pending = api<{ data: { name: string } }>('/site')
      .then((response) => {
        const name = response.data.name || FALLBACK
        if (typeof window !== 'undefined') window.localStorage.setItem(STORAGE_KEY, name)
        return name
      })
      .catch(() => {
        // Allow a later render to retry once the server is reachable again.
        pending = null
        return initialName()
      })
  }

  return pending
}

/**
 * The marketplace brand name, served by the API.
 * Falls back to the cached value while loading and if the request fails.
 */
export function useSiteName(): string {
  const [name, setName] = useState(initialName)

  useEffect(() => {
    let active = true
    void loadSiteName().then((value) => {
      if (active) setName(value)
    })
    return () => {
      active = false
    }
  }, [])

  return name
}
