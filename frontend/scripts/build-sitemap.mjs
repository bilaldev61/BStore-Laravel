/**
 * Generates the sitemap the census reads, from the live catalog.
 *
 * Why generated instead of written by hand: every product URL depends on a slug that lives in
 * the database, so a hand-written file is wrong the moment the catalog changes - the same reason
 * the Playwright suite reads the first product card instead of hardcoding a product's URL.
 *
 * Why NOT committed to git: the `<loc>` entries have to carry the domain the site is actually
 * served from. A committed file would either say `localhost` (useless to a crawler) or a fake
 * domain (worse). So the file is produced at deploy time with `npm run sitemap` and the host comes
 * from the env var named in `catalog.env.site`.
 *
 * Every fact about the API's shape - endpoint, page size, which field holds the slug, which one
 * says a row is public, where the page count lives, and where the file is written - is read from
 * `catalog` in survey.config.mjs. A site that already publishes a sitemap of its own sets
 * `pages.source` to something else and never runs this script; a site with no JSON catalog cannot.
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import survey from '../survey.config.mjs'

const FRONTEND = path.resolve(import.meta.dirname, '..')
const catalog = survey.catalog

if (!catalog || !catalog.endpoint) {
  console.error(
    '\nbuild-sitemap: survey.config.mjs has no `catalog.endpoint`, so there is no API to inventory.\n' +
      'Either name one, or set pages.source to \'urls\' (or to a sitemap the site already publishes)\n' +
      'and point pages.sitemap at that file instead.\n',
  )
  process.exit(1)
}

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

// Precedence: --site= / --api= flag, then the real environment, then frontend/.env, then the origin
// named in the config. The flags exist because a deploy step should not have to edit .env to change
// a host. `+ 3` is the two leading dashes and the `=`: `--site=x` starts the value at index n + 3.
const API_KEY = String(catalog.env.api)
const SITE_KEY = String(catalog.env.site)
const flag = (name) => process.argv.find((arg) => arg.startsWith(`--${name}=`))?.slice(name.length + 3)
const value = (key, fallback, flagName) =>
  flag(flagName) ?? process.env[key] ?? envFile[key] ?? fallback

const apiBase = value(API_KEY, survey.site.apiOrigin, 'api').replace(/\/$/, '')
const siteBase = value(SITE_KEY, survey.site.devOrigin, 'site').replace(/\/$/, '')

/** Catalog pages are content; the rest of the site is a page with a title. */
const staticPages = catalog.staticPages

const escape = (text) => String(text).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[char])

/** Follow a dotted path (`meta.last_page`) so the paginator's field names stay config data. */
const dig = (source, dotted) =>
  String(dotted)
    .split('.')
    .reduce((node, key) => (node && typeof node === 'object' ? node[key] : undefined), source)

/**
 * One request per `catalog.perPage` rows, stopping at the page count the API reports. The field
 * names come from the config, so a REST API that paginates differently is a config edit rather than
 * a rewrite of this loop.
 */
async function fetchSlugs() {
  const perPage = Number(catalog.perPage)
  const products = []
  let page = 1
  let lastPage = 1

  while (page <= lastPage) {
    const url = `${apiBase}${catalog.endpoint}?per_page=${perPage}&page=${page}`
    let response
    try {
      response = await fetch(url, { headers: { Accept: 'application/json' } })
    } catch (error) {
      throw new Error(
        `Could not reach the catalog at ${url} (${error.message}).\nStart the backend first: ${survey.site.startHint}`,
      )
    }
    if (!response.ok) throw new Error(`The catalog request failed: ${response.status} ${response.statusText} for ${url}`)

    const body = await response.json()
    lastPage = dig(body, catalog.lastPageField) ?? 1
    for (const row of dig(body, catalog.rowsField) ?? []) {
      const slug = row[catalog.slugField]
      // A falsy value in the active field excludes the row; the field name is the API's.
      if (slug && row[catalog.activeField] !== false) products.push({ slug, updatedAt: row[catalog.updatedField] })
    }
    page += 1
  }

  return products
}

const products = await fetchSlugs()

if (products.length === 0) {
  // An empty sitemap is worse than no sitemap: it tells a crawler the site has no content.
  throw new Error(`The API answered but returned no published rows. Nothing written - seed the catalog (${survey.site.startHint}) and re-run.`)
}

if (products.length + staticPages.length > Number(catalog.urlLimit)) {
  throw new Error(
    `${products.length} rows: over the ${Number(catalog.urlLimit).toLocaleString('en-US')}-URL limit of a single sitemap file. ` +
      'This script needs a sitemap index - see sitemaps.org.',
  )
}

const entries = [
  ...staticPages.map((page) => `  <url>\n    <loc>${escape(siteBase + page.path)}</loc>\n    <changefreq>${page.changefreq}</changefreq>\n    <priority>${page.priority}</priority>\n  </url>`),
  ...products.map((product) => {
    const lastmod = product.updatedAt ? `\n    <lastmod>${escape(product.updatedAt)}</lastmod>` : ''
    return `  <url>\n    <loc>${escape(`${siteBase}${catalog.pathPrefix}${product.slug}`)}</loc>${lastmod}\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>`
  }),
]

const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<!-- Generated by scripts/build-sitemap.mjs - do not edit, run \`npm run sitemap\` -->\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${entries.join('\n')}\n</urlset>\n`

// The same path helpers/sitemap.ts reads, so the generator and the census cannot drift apart.
const target = path.join(FRONTEND, String(survey.pages.sitemap))
writeFileSync(target, xml, 'utf8')

console.log(`sitemap: ${products.length} rows + ${staticPages.length} pages -> ${target}`)
console.log(`  host: ${siteBase}`)
if (/localhost|127\.0\.0\.1/.test(siteBase)) {
  console.warn(`  WARNING the host is a local address. Set ${SITE_KEY} to the public domain before deploying,`)
  console.warn('          otherwise every <loc> points at this machine and crawlers will ignore the file.')
}
