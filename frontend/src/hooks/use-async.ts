import { useEffect, useState } from 'react'
import { ApiError } from '../lib/api/client'

type Result<T> = { key: string; data: T | null; error: string | null }

export function useAsync<T>(load: (signal: AbortSignal) => Promise<T>, key = '') {
  const [attempt, setAttempt] = useState(0)
  const requestKey = `${key}#${attempt}`
  const [result, setResult] = useState<Result<T> | null>(null)

  useEffect(() => {
    const controller = new AbortController()
    load(controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setResult({ key: requestKey, data, error: null })
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        const message = error instanceof ApiError ? error.message : 'Unexpected error.'
        setResult({ key: requestKey, data: null, error: message })
      })
    return () => controller.abort()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [requestKey])

  const current = result?.key === requestKey ? result : null
  return {
    // Stale-while-revalidate: keep the last successful payload visible while a new
    // key (e.g. switching category) is in flight, so lists don't blank to a skeleton
    // on every change. `loading` still signals a refresh, and errors are only surfaced
    // for the current key so a stale view isn't replaced by a flash of the error card.
    data: result?.data ?? null,
    error: current?.error ?? null,
    loading: current === null,
    retry: () => setAttempt((value) => value + 1),
  }
}
