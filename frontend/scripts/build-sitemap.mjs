/**
 * Generates public/sitemap.xml from the live catalog.
 *
 * Why generated instead of written by hand: every product URL depends on a slug that lives in
 * the database, so a hand-written file is wrong the moment the catalog changes - the same reason
 * the Playwright suite reads the first product card instead of hardcoding `/products/instant-cam`.
 *
 * Why NOT committed to git: the `<loc>` entries have to carry the domain the site is actually
 * served from. A committed file would either say `localhost` (useless to a crawler) or a fake
 * domain (worse). So the file is produced at deploy time with `npm run sitemap` and the host comes
 * from VITE_SITE_URL.
 *
 * Only pages a stranger can reach without signing in are listed. `/cart`, `/wishlist`, `/login`,
 * `/register`, `/checkout`, `/orders` and `/account` are deliberately absent: an indexable URL for
 * an empty cart or a login form is a page that competes with the real ones for nothing.
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'

const FRONTEND = path.resolve(import.meta.dirname, '..')

/** Vite only exposes VITE_* to the client bundle; this reads the same .env for the node side. */
function readEnvFile(name) {
  const file = path.join(FRONTEND, name)
  if (!existsSync(file)) return {}
  const out = {}
  for (const line of readFileSync(file, 'utf8').split(/\r?\n/)) {
    const match = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/)
    if (match) out[match[1]] = match[2].trim().replace(/^["']|["']$/g, '')
  }
  return out
}

const envFile = readEnvFile('.env')

// Precedence: --site= / --api= flag, then the real environment, then frontend/.env, then a local
// default. The flags exist because a deploy step should not have to edit .env to change a host.
// `+ 3` is the two leading dashes and the `=`: `--site=x` starts the value at index name + 3.
const flag = (name) => process.argv.find((arg) => arg.startsWith(`--${name}=`))?.slice(name.length + 3)
const value = (key, fallback, flagName = key.replace(/^VITE_/, '').toLowerCase()) =>
  flag(flagName) ?? process.env[key] ?? envFile[key] ?? fallback

const apiBase = value('VITE_API_BASE_URL', 'http://localhost:8000/api/v1', 'api').replace(/\/$/, '')
const siteBase = value('VITE_SITE_URL', 'http://localhost:5173', 'site').replace(/\/$/, '')

/** Catalog pages are content; the rest of the storefront is a session with a title. */
const staticPages = [
  { path: '/', priority: '1.0', changefreq: 'weekly' },
  { path: '/products', priority: '0.9', changefreq: 'daily' },
  { path: '/about-us', priority: '0.5', changefreq: 'monthly' },
  { path: '/contacts', priority: '0.6', changefreq: 'yearly' },
]

const escape = (text) => String(text).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[char])

/**
 * Laravel's paginator: `meta.last_page` is the stop condition, and `per_page` is capped at 100 by
 * the API itself (docs/api.md), so a large catalog costs one request per 100 products.
 */
async function fetchSlugs() {
  const products = []
  let page = 1
  let lastPage = 1

  while (page <= lastPage) {
    const url = `${apiBase}/products?per_page=100&page=${page}`
    let response
    try {
      response = await fetch(url, { headers: { Accept: 'application/json' } })
    } catch (error) {
      throw new Error(`Could not reach the catalog at ${url} (${error.message}).\nStart the backend first: cd backend; .\\serve.ps1`)
    }
    if (!response.ok) throw new Error(`The catalog request failed: ${response.status} ${response.statusText} for ${url}`)

    const body = await response.json()
    lastPage = body.meta?.last_page ?? 1
    for (const product of body.data ?? []) {
      if (product.slug && product.is_active !== false) products.push({ slug: product.slug, updatedAt: product.updated_at })
    }
    page += 1
  }

  return products
}

const products = await fetchSlugs()

if (products.length === 0) {
  // An empty sitemap is worse than no sitemap: it tells a crawler the site has no content.
  throw new Error(`The API answered but returned no active products. Nothing written - seed the catalog (cd backend; php artisan migrate --seed) and re-run.`)
}

if (products.length + staticPages.length > 45_000) {
  throw new Error(`${products.length} products: over the 50,000-URL limit of a single sitemap file. This script needs a sitemap index - see sitemaps.org.`)
}

const entries = [
  ...staticPages.map((page) => `  <url>\n    <loc>${escape(siteBase + page.path)}</loc>\n    <changefreq>${page.changefreq}</changefreq>\n    <priority>${page.priority}</priority>\n  </url>`),
  ...products.map((product) => {
    const lastmod = product.updatedAt ? `\n    <lastmod>${escape(product.updatedAt)}</lastmod>` : ''
    return `  <url>\n    <loc>${escape(`${siteBase}/products/${product.slug}`)}</loc>${lastmod}\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>`
  }),
]

const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<!-- Generated by scripts/build-sitemap.mjs - do not edit, run \`npm run sitemap\` -->\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${entries.join('\n')}\n</urlset>\n`

const target = path.join(FRONTEND, 'public', 'sitemap.xml')
writeFileSync(target, xml, 'utf8')

console.log(`sitemap: ${products.length} products + ${staticPages.length} pages -> ${target}`)
console.log(`  host: ${siteBase}`)
if (/localhost|127\.0\.0\.1/.test(siteBase)) {
  console.warn('  WARNING the host is a local address. Set VITE_SITE_URL to the public domain before deploying,')
  console.warn('          otherwise every <loc> points at this machine and crawlers will ignore the file.')
}
