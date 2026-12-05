/**
 * Every switch the browser suite reads, in one place.
 *
 * The suite refuses to run rather than guessing: an automation that points at the
 * wrong host is how a "test" ends up writing to production data, so the origin check
 * lives here and is called from both the config factory and the global setup.
 */

export type Target = 'dev' | 'preview' | 'custom'

/** Ports Vite owns. `strictPort` in vite.config.ts is what makes these trustworthy. */
const DEV_ORIGIN = 'http://localhost:5173'
const PREVIEW_ORIGIN = 'http://localhost:4173'
const DEFAULT_API_ORIGIN = 'http://localhost:8000/api/v1'

/** Hosts a browser test may treat as "not the public internet". */
const LOCAL_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]', '::1'])

function env(name: string): string {
  return (process.env[name] ?? '').trim()
}

function flag(name: string): boolean {
  const value = env(name).toLowerCase()
  return value === '1' || value === 'true' || value === 'yes'
}

export function readTarget(): Target {
  const raw = env('BSTORE_TARGET').toLowerCase() || 'dev'
  if (raw !== 'dev' && raw !== 'preview' && raw !== 'custom') {
    throw new Error(
      `BSTORE_TARGET must be "dev", "preview" or "custom" (got "${raw}").\n` +
        '  dev     -> the Vite dev server on :5173 (functional journeys)\n' +
        '  preview -> a production build served by vite preview on :4173 (Core Web Vitals)\n' +
        '  custom  -> the URL in BSTORE_BASE_URL, for a staging deployment',
    )
  }
  return raw as Target
}

/**
 * Resolves the origin under test.
 *
 * BSTORE_BASE_URL is only honoured for target=custom. Silently letting it win would
 * decouple the visited origin from the one the webServer block starts, and a run that
 * measures a port nobody built is worse than a run that fails.
 */
export function resolveBaseUrl(): string {
  const target = readTarget()
  const override = env('BSTORE_BASE_URL')

  if (target === 'custom') {
    if (!override) {
      throw new Error('BSTORE_TARGET=custom requires BSTORE_BASE_URL (for example https://staging.example.com).')
    }
    return override
  }

  if (override && override !== (target === 'preview' ? PREVIEW_ORIGIN : DEV_ORIGIN)) {
    throw new Error(
      `BSTORE_BASE_URL="${override}" conflicts with BSTORE_TARGET="${target}".\n` +
        'Either drop BSTORE_BASE_URL, or use BSTORE_TARGET=custom to visit an arbitrary origin.',
    )
  }

  return target === 'preview' ? PREVIEW_ORIGIN : DEV_ORIGIN
}

export function resolveApiBaseUrl(): string {
  return env('BSTORE_API_URL') || DEFAULT_API_ORIGIN
}

export function originOf(url: string): URL {
  try {
    return new URL(url)
  } catch {
    throw new Error(`"${url}" is not an absolute URL (it needs a scheme, e.g. http://localhost:5173).`)
  }
}

export function isLocalOrigin(url: string): boolean {
  return LOCAL_HOSTS.has(originOf(url).hostname.toLowerCase())
}

/**
 * The safety gate. Returns human-readable warnings, throws to abort the whole run.
 *
 * Two separate opt-ins exist because the two risks are different: `allowWriteOps`
 * lets a journey create a cart row, `allowEnquirySubmit` lets a journey POST to
 * /contact. Both are meaningless against a host you do not control, so they are
 * refused there even when explicitly requested.
 */
export function checkSafetyGuards(): string[] {
  const base = resolveBaseUrl()
  const local = isLocalOrigin(base)
  const warnings: string[] = []

  if (!local) {
    if (!flag('BSTORE_ALLOW_REMOTE')) {
      throw new Error(
        `Refusing to drive ${base}: the host is not local.\n` +
          'Automated journeys must not run against production. Start the local stack, or\n' +
          'point at a staging deployment with BSTORE_TARGET=custom + BSTORE_ALLOW_REMOTE=1.',
      )
    }
    if (env('BSTORE_CONFIRM_NOT_PRODUCTION') !== 'staging') {
      throw new Error(
        `Refusing to drive ${base}: a remote host needs a second confirmation.\n` +
          'Set BSTORE_CONFIRM_NOT_PRODUCTION=staging once you have checked that this origin\n' +
          'is a staging deployment with disposable data.',
      )
    }
    warnings.push(`Remote origin ${base} accepted because BSTORE_ALLOW_REMOTE=1 and BSTORE_CONFIRM_NOT_PRODUCTION=staging.`)

    // These two would create rows on a host someone else may be measuring, so a
    // flag alone is not enough to unlock them.
    if (flag('BSTORE_ALLOW_WRITE_OPS')) {
      throw new Error('BSTORE_ALLOW_WRITE_OPS is only honoured on a local origin, so a run cannot add rows to a shared database.')
    }
    if (flag('BSTORE_ALLOW_ENQUIRY_SUBMIT')) {
      throw new Error('BSTORE_ALLOW_ENQUIRY_SUBMIT is only honoured on a local origin, so a test run can never queue a real enquiry.')
    }
  }

  if (flag('BSTORE_ALLOW_WRITE_OPS')) {
    warnings.push('BSTORE_ALLOW_WRITE_OPS is on: the cart button is clicked and rows are created in the local database.')
  }
  if (flag('BSTORE_ALLOW_ENQUIRY_SUBMIT')) {
    warnings.push('BSTORE_ALLOW_ENQUIRY_SUBMIT is on: the contact form is really POSTed (to the local mail log).')
  }
  if (process.env.CI) {
    warnings.push('CI is set; the suite still refuses production origins and still skips writes by default.')
  }

  return warnings
}

export function allowsWriteOps(): boolean {
  return flag('BSTORE_ALLOW_WRITE_OPS') && isLocalOrigin(resolveBaseUrl())
}

export function allowsEnquirySubmit(): boolean {
  return flag('BSTORE_ALLOW_ENQUIRY_SUBMIT') && isLocalOrigin(resolveBaseUrl())
}

/**
 * How many browsers run at once.
 *
 * One by default, and the reason is the backend rather than Playwright: `php artisan serve`
 * is the single-threaded built-in web server, so two contexts each asking for categories,
 * banners and products on first paint queue behind one another until a fetch is abandoned
 * and the storefront shows its "Could not reach the server" card. The journeys are meant to
 * be journeys, not traffic, so parallelism stays an explicit opt-in:
 *
 *     $env:BSTORE_WORKERS = '2'; npm run test:browser:desktop
 */
export function workerCount(): number {
  const raw = env('BSTORE_WORKERS')
  if (!raw) return 1
  const parsed = Number(raw)
  if (!Number.isInteger(parsed) || parsed < 1) {
    throw new Error(`BSTORE_WORKERS must be a positive integer (got "${raw}").`)
  }
  return parsed
}

/**
 * Whether this run should also audit the key routes with Lighthouse.
 *
 * Set by playwright.audit.config.ts through the config factory rather than by the shell, so
 * `npm run test:browser:audit` behaves identically in PowerShell, bash and CI. Off by default
 * on purpose: a Lighthouse pass measures about fifteen seconds per route once Chrome is up,
 * which belongs in an audit run rather than in every functional journey.
 */
export function lighthouseAudits(): boolean {
  return flag('BSTORE_LIGHTHOUSE')
}

/**
 * How many pages the full-site survey should visit, set by `npm run survey:all -- --limit=3`.
 *
 * It exists so the plumbing can be checked on three pages in a minute instead of on forty-nine
 * in twenty minutes. Unset, the survey takes the whole sitemap, which is the point of the command.
 */
export function surveyLimit(): number {
  const raw = env('BSTORE_SURVEY_LIMIT')
  if (!raw) return 0
  const parsed = Number(raw)
  if (!Number.isInteger(parsed) || parsed < 1) {
    throw new Error(`BSTORE_SURVEY_LIMIT must be a positive integer (got "${raw}").`)
  }
  return parsed
}

/**
 * How the survey should handle the Chrome performance trace of each journey.
 *
 * `breach` is the default: record every journey, keep the file only where it was bad (INP over 200ms or
 * CLS over 0.1), because a trace is several megabytes. `BSTORE_SURVEY_TRACE=0` switches recording off,
 * which is how its cost gets measured rather than argued about. `BSTORE_SURVEY_TRACE=all` keeps every
 * file: it exists to check the save path and what a clean page's trace costs before a census has to
 * breach anything to find out.
 */
export function surveyTraces(): 'off' | 'breach' | 'all' {
  const raw = env('BSTORE_SURVEY_TRACE').toLowerCase()
  if (raw === '0' || raw === 'false' || raw === 'no') return 'off'
  return raw === 'all' ? 'all' : 'breach'
}

/** Published product count, probed once by global-setup. */
export function productTotal(): number {
  return Number(env('BSTORE_PRODUCT_TOTAL') || '0')
}
