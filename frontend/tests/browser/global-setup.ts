import process from 'node:process'
import { checkSafetyGuards, readTarget, resolveApiBaseUrl, resolveBaseUrl, workerCount } from './helpers/settings'
import { apiBudget } from './helpers/throttle'

/**
 * Runs once per suite, before any browser starts, and aborts the whole run if this
 * machine is not in the state the journeys assume.
 *
 * Note the order Playwright uses: globalSetup runs BEFORE the webServer block starts the
 * frontend. So only the backend - which this suite never launches, because serve.ps1
 * deliberately refuses to join an already-bound port - is probed here. The storefront is
 * verified inside the journeys, where a failure names the page it could not load.
 */

type ApiListMeta = { meta?: { total?: number } }

async function probe(url: string): Promise<{ ok: boolean; status: number; json: (ApiListMeta & { data?: unknown[] }) | null }> {
  try {
    const response = await fetch(url, { headers: { Accept: 'application/json' } })
    const json = response.ok ? ((await response.json().catch(() => null)) as (ApiListMeta & { data?: unknown[] }) | null) : null
    return { ok: response.ok, status: response.status, json }
  } catch {
    return { ok: false, status: 0, json: null }
  }
}

async function globalSetup(): Promise<void> {
  const warnings = checkSafetyGuards()
  const base = resolveBaseUrl()
  const target = readTarget()
  const api = resolveApiBaseUrl()

  // The backend has to already be running: cd backend; .\serve.ps1
  const products = await probe(`${api.replace(/\/$/, '')}/products?per_page=1`)
  if (!products.ok) {
    throw new Error(
      `The storefront API at ${api} is not answering (status ${products.status || 'unreachable'}).\n` +
        'Start the Laravel backend first - this suite never launches it, because two servers\n' +
        'on one port silently disagree about the configuration they started with:\n\n' +
        '    cd backend\n    .\\serve.ps1\n',
    )
  }

  const total = products.json?.meta?.total ?? 0
  if (total < 1) {
    throw new Error(`The backend answers but the catalog is empty (${total} published products). Seed it: cd backend; php artisan migrate --seed`)
  }

  process.env.BSTORE_PRODUCT_TOTAL = String(total)

  // Labelled as the configured value, because a --workers flag on the command line wins.
  console.log(`[browser] target=${target} base=${base} api=${api} products=${total} BSTORE_WORKERS=${workerCount()}`)
  // The backend throttles /api/v1 at 60 requests/minute per IP, and every context in the run
  // shares one IP, so the suite paces itself against this number instead of earning 429s.
  console.log(`[browser] api budget: ${apiBudget(workerCount())} requests/minute per worker (BSTORE_API_BUDGET overrides the shipped 60)`)
  if (target !== 'custom') {
    console.log(`[browser] ${target === 'preview' ? 'building and serving vite preview' : 'using the vite dev server'} at ${base}`)
  }
  for (const warning of warnings) console.warn(`[browser] WARNING ${warning}`)
}

export default globalSetup
