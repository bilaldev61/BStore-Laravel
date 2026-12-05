import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { surveyLimit } from './settings'

/**
 * The page list the full-site survey walks, read from the generated sitemap.
 *
 * Why the sitemap instead of a list in code: the catalog is seeded data, so the only honest
 * inventory of pages is the one `npm run sitemap` builds from the running backend. Reading it here
 * means the survey and the search engines see the same set.
 *
 * Why from disk instead of over HTTP: Playwright collects tests synchronously when it loads a
 * spec file, and one test per page is what makes a failure name the page it happened on. A fetch
 * would have to be awaited before `test()` could be called, which Playwright does not allow.
 *
 * Why pathnames and never the host: `<loc>` carries whatever `VITE_SITE_URL` (or `--site=`) said
 * when the file was generated, and `npm run survey:all` measures the origin the config started,
 * which is `:4173`. Keeping only the pathname makes the survey immune to a sitemap generated for
 * the dev server or for a real domain - a mismatch that would otherwise audit a different build
 * than the one the run claims to measure.
 */

export type PageType = 'home' | 'catalog' | 'product' | 'static'

export type SurveyPage = {
  /** Path only, with any query string dropped. This is the join key between the two instruments. */
  pathname: string
  type: PageType
  /** Readable name for a report line, derived from the path rather than from seeded product data. */
  label: string
}

/** frontend/public, resolved from this file so the read does not depend on the working directory. */
const PUBLIC_DIR = path.resolve(import.meta.dirname, '..', '..', '..', 'public')

/**
 * Login-only paths, straight from robots.txt.
 *
 * The generated sitemap already omits them, but the two lists are written by different people, so
 * the survey re-applies the exclusion instead of trusting the file above it: an authenticated page
 * renders a redirect rather than a storefront, and Lighthouse would score the redirect.
 */
function readDisallowed(file = path.join(PUBLIC_DIR, 'robots.txt')): string[] {
  if (!existsSync(file)) return []
  return readFileSync(file, 'utf8')
    .split(/\r?\n/)
    .map((line) => line.replace(/#.*$/, '').trim())
    .filter((line) => /^disallow:/i.test(line))
    .map((line) => line.slice(line.indexOf(':') + 1).trim())
    .filter((value) => value.length > 1)
}

function readLocs(file = path.join(PUBLIC_DIR, 'sitemap.xml')): string[] {
  if (!existsSync(file)) {
    throw new Error(
      `${file} does not exist, so there is no page list to survey.\n` +
        'Generate it from the live catalog first (the backend has to be running):\n\n' +
        '    npm run sitemap\n\n' +
        'The file is deliberately not committed: every <loc> carries the deployment\'s own host.',
    )
  }
  const xml = readFileSync(file, 'utf8')
  const locs: string[] = []
  for (const match of xml.matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/gi)) locs.push(match[1])
  if (locs.length === 0) throw new Error(`${file} contains no <loc> entries - run \`npm run sitemap\` to regenerate it.`)
  return locs
}

/** Trailing slash, except on the root, so `/products/` and `/products` become one page. */
function normalize(value: string): string {
  const clean = value.startsWith('/') ? value : `/${value}`
  return clean.length > 1 ? clean.replace(/\/+$/, '') || '/' : '/'
}

function classify(pathname: string): PageType {
  if (pathname === '/') return 'home'
  if (pathname === '/products') return 'catalog'
  if (/^\/products\/[^/]+$/.test(pathname)) return 'product'
  return 'static'
}

/** `/products/instant-cam` -> `product instant-cam`; `/contacts` -> `static contacts`. */
function labelFor(pathname: string, type: PageType): string {
  const leaf = pathname.split('/').filter(Boolean).at(-1) ?? 'home'
  return type === 'home' ? 'home /' : `${type} ${leaf}`
}

let cached: SurveyPage[] | null = null

/**
 * Every page the survey should visit, in sitemap order, deduplicated and without query variants.
 *
 * Memoised: it is read once at collection time for each spec file and again inside the tests, and
 * a second parse of the same 300-line file would only add a chance to disagree with the first.
 */
export function surveyPages(): SurveyPage[] {
  if (cached) return cached

  const disallowed = readDisallowed()
  const seen = new Set<string>()
  const pages: SurveyPage[] = []
  let droppedQuery = 0
  let droppedAuth = 0
  let droppedHost = 0

  for (const loc of readLocs()) {
    let url: URL
    try {
      url = new URL(loc)
    } catch {
      // A relative <loc> is invalid XML-sitemap and useless to a crawler too; say nothing louder
      // here than the generator does, and skip it.
      continue
    }
    // `?category=action-cameras` is the same document as `/products`, so it is not a page. Counting
    // it as one is how a survey ends up reporting 80 routes for a 49-page storefront.
    if (url.search) {
      droppedQuery += 1
      continue
    }

    const pathname = normalize(url.pathname)
    if (disallowed.some((prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`))) {
      droppedAuth += 1
      continue
    }
    if (seen.has(pathname)) {
      droppedHost += 1
      continue
    }

    seen.add(pathname)
    const type = classify(pathname)
    pages.push({ pathname, type, label: labelFor(pathname, type) })
  }

  const limit = surveyLimit()
  const taken = limit > 0 ? pages.slice(0, limit) : pages

  const notes = [
    `${taken.length} pages from ${path.relative(process.cwd(), path.join(PUBLIC_DIR, 'sitemap.xml'))}`,
    `dropped ${droppedQuery} query-string ${droppedQuery === 1 ? 'variant' : 'variants'}`,
    `dropped ${droppedAuth} login-only ${droppedAuth === 1 ? 'path' : 'paths'} (robots.txt Disallow)`,
    `dropped ${droppedHost} duplicate ${droppedHost === 1 ? 'path' : 'paths'}`,
  ]
  if (limit > 0) notes.push(`limited to --limit=${limit}`)
  console.log(`[survey] ${notes.join(', ')}`)

  cached = taken
  return taken
}
