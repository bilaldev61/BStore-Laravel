import { useEffect, useState } from 'react'
import { api } from '../../lib/api/client'
import type { ApiList, Category } from '../../types/api'

/**
 * The category tree is shared by the header, footer and mobile drawer, so it is
 * fetched once and cached at module level (like the store name). Empty array is
 * a valid fallback while the request is in flight or if the backend is down.
 */
let cache: Promise<Category[]> | null = null

function load(): Promise<Category[]> {
  if (!cache) {
    cache = api<ApiList<Category>>('/categories')
      .then((response) => response.data)
      .catch(() => {
        cache = null
        return [] as Category[]
      })
  }
  return cache
}

export function useCategories(): { categories: Category[]; loading: boolean } {
  const [categories, setCategories] = useState<Category[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let active = true
    void load().then((value) => {
      if (!active) return
      setCategories(value)
      setLoading(false)
    })
    return () => {
      active = false
    }
  }, [])

  return { categories, loading }
}
