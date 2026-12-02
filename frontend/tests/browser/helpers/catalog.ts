import { expect, type Locator, type Page, type Response } from '@playwright/test'
import { PRICE_PATTERN, termFromName } from '../fixtures/test-data'
import { categoryNav, expectGridReady, grid, openPhoneDrawer, productCards } from './nav'
import { RATE_LIMIT_WINDOW_MS, throttle } from './throttle'

/**
 * Catalog (the single /products listing) interactions.
 *
 * The listing keeps its state in the query string, so each filter is verified twice - by
 * the URL and by what the grid shows - which is also what makes a failing journey
 * reproducible from nothing but the address bar.
 */

export const searchBox = (page: Page) => page.getByRole('search').getByLabel('Search products')
export const suggestions = (page: Page) => page.getByRole('listbox')
export const breadcrumb = (page: Page) => page.getByRole('navigation', { name: 'Breadcrumb' })
export const sortButton = (page: Page, label: string) => grid(page).getByRole('button', { name: label, exact: true })

/**
 * Starts watching for the request an interaction is about to trigger.
 *
 * This is the part a naive wait gets wrong. useAsync is stale-while-revalidate: switching
 * category or sort keeps the previous cards on screen while the new query is in flight, so
 * "the grid has cards" says nothing about which query produced them, and a helper that only
 * polls the DOM happily asserts against the old page. Waiting for the request that carries
 * the new parameters is the only signal that cannot lie, and matching the parameters means
 * a stray response (the /products/suggest autocomplete, for one) can never satisfy it.
 *
 * Call it BEFORE the action, then settle() the promise afterwards.
 */
export function expectProductsQuery(page: Page, params: Record<string, string | null> = {}): Promise<Response> {
  return page.waitForResponse(
    (response) => {
      if (!['fetch', 'xhr'].includes(response.request().resourceType())) return false
      // /api/v1/products exactly - not /api/v1/products/suggest, not /api/v1/products/{slug}.
      if (!new URL(response.url()).pathname.endsWith('/products')) return false
      const sent = new URL(response.url()).searchParams
      return Object.entries(params).every(([key, value]) => (value === null ? !sent.has(key) : sent.get(key) === value))
    },
    { timeout: 30_000 },
  )
}

/**
 * Finishes the wait started by expectProductsQuery and turns a refusal into a message that
 * names the endpoint instead of a locator timeout thirty seconds later. The response comes
 * back so a journey can compare what the API counted with what the page prints.
 */
async function settle(page: Page, pending: Promise<Response>, what: string): Promise<Response> {
  const response = await pending.catch(() => null)
  if (!response) {
    throw new Error(`${what} never produced a /products request, so the grid on screen still belongs to the previous query.`)
  }
  expect(
    response.ok(),
    `${what} reached the API, which answered ${response.status()} (${response.url()})` +
      (response.status() === 429 ? ' - that is the 60/minute throttle; see helpers/throttle.ts.' : ''),
  ).toBe(true)
  await expectGridReady(page)
  return response
}

/**
 * The total the API reported for the query the interaction just produced.
 *
 * Comparing this against the summary line is what makes the assertion race-proof: the grid
 * is stale-while-revalidate, so the number on screen is only trustworthy once it agrees
 * with the response that arrived.
 */
export async function reportedTotal(response: Response): Promise<number | null> {
  const body = (await response.json().catch(() => null)) as { meta?: { total?: unknown } } | null
  const total = Number(body?.meta?.total)
  return Number.isFinite(total) ? total : null
}

/** Params of the current URL, minus the ones a filter click is known to drop. */
function currentParams(page: Page, drop: string[] = []): Record<string, string> {
  const url = new URL(page.url())
  const params: Record<string, string> = {}
  for (const [key, value] of url.searchParams) if (!drop.includes(key)) params[key] = value
  return params
}

/** Params a link will put in the address bar, read from its href instead of guessed. */
function linkParams(page: Page, href: string | null): Record<string, string> {
  if (!href) return {}
  const url = new URL(href, page.url())
  return Object.fromEntries(url.searchParams)
}

/**
 * The price line is the only `span.text-base` inside a card; the strikethrough was-price
 * and the rating pill are both text-[11px]. That coupling is noted here because it is the
 * one place this helper would need updating if the card markup is restyled.
 */
const priceOf = (card: Locator) => card.locator('span.text-base')

export async function expectUrlHas(page: Page, params: Record<string, string>): Promise<void> {
  const url = new URL(page.url())
  expect(url.pathname, `unexpected page: ${url.pathname}`).toBe('/products')
  for (const [key, value] of Object.entries(params)) {
    expect(url.searchParams.get(key), `${key} missing from ${url.pathname}${url.search}`).toBe(value)
  }
}

/**
 * Types a term and waits for the debounced (250ms) suggestion list.
 *
 * The autocomplete endpoint shares the backend's request budget with the catalog, and a refused
 * call renders no overlay at all - the header simply keeps an empty list - so the response, not
 * the DOM, is what proves this run was throttled. That case gets the same one-window wait
 * helpers/throttle.ts applies to a grid; anything else is a genuine failure and stays visible.
 */
export async function typeAndAwaitSuggestions(page: Page, term: string): Promise<Locator> {
  const box = searchBox(page)
  const pending = page
    .waitForResponse((response) => new URL(response.url()).pathname.endsWith('/products/suggest'), { timeout: 15_000 })
    .catch(() => null)

  await box.fill(term)
  const response = await pending

  if (response?.status() === 429) {
    throttle.recoveries += 1
    await page.waitForTimeout(RATE_LIMIT_WINDOW_MS)
    await box.fill('')
    await box.fill(term)
  }

  await expect(suggestions(page)).toBeVisible()
  return suggestions(page).getByRole('option')
}

/**
 * Types a term, moves the highlight with the keyboard, then closes the overlay with
 * Escape. Escape only clears `focused`, so the next Enter reaches the form's own submit
 * handler and lands on the full results page instead of a suggestion.
 */
export async function useKeyboardSuggestions(page: Page, term: string): Promise<string> {
  const options = await typeAndAwaitSuggestions(page, term)
  await expect(options.first()).toBeVisible()
  const label = (await options.first().innerText()).replace(/\s+/g, ' ').trim()

  await searchBox(page).press('ArrowDown')
  await expect(options.first()).toHaveAttribute('aria-selected', 'true')

  await searchBox(page).press('Escape')
  await expect(suggestions(page)).toHaveCount(0)
  return label
}

/**
 * Clicking a card's bag button does NOT add to the cart: catalog.tsx sends the shopper to
 * the detail page to pick a variant first, so this click is read-only and needs no gate.
 * The helper that follows the click lives in product.ts (`openFirstCardFromGrid`), next to the
 * other detail-page states, because a page with no h1 is a product concern rather than a
 * catalog one.
 */

/**
 * Presses Enter with the term already typed. The caller must have closed the suggestion
 * overlay first (Escape), because site-header.tsx keeps `active` across Escape and a
 * highlighted suggestion would win the Enter key over the form's submit handler.
 */
export async function submitCurrentTerm(page: Page, term: string): Promise<Response> {
  const pending = expectProductsQuery(page, { search: term })
  await searchBox(page).press('Enter')
  const response = await settle(page, pending, `the search for "${term}"`)
  await expectUrlHas(page, { search: term })
  return response
}

/** The in-field clear button: empties the term and returns to the unfiltered listing. */
export async function clearSearch(page: Page): Promise<void> {
  // site-header.tsx navigates to a bare /products, so the next request must carry no term.
  const pending = expectProductsQuery(page, { search: null })
  await page.getByRole('search').getByLabel('Clear search').click()
  await settle(page, pending, 'the clear button')
  await expectUrlHas(page, {})
  expect(new URL(page.url()).searchParams.get('search'), 'the term survived the clear button').toBeNull()
}

export async function setSort(page: Page, label: string, value: string): Promise<void> {
  const button = sortButton(page, label)
  await expect(button).toHaveAttribute('aria-pressed', 'false')
  // setSort rebuilds the query from the current one and deletes page, so everything else the
  // shopper had filtered has to still be in the request the sort produces.
  const pending = expectProductsQuery(page, { ...currentParams(page, ['sort', 'page']), sort: value })
  await button.click()
  await settle(page, pending, `the "${label}" sort`)
  await expect(button).toHaveAttribute('aria-pressed', 'true')
  await expectUrlHas(page, { sort: value })
}

/** Clicks the first category in the header strip that is not the "All products" link. */
export async function filterFirstCategory(page: Page): Promise<string> {
  const link = categoryNav(page).getByRole('link').filter({ hasNotText: /^All products$/ }).first()
  const name = (await link.innerText()).trim()
  const params = linkParams(page, await link.getAttribute('href'))
  const pending = expectProductsQuery(page, params)
  await link.click()
  await settle(page, pending, `the "${name}" category`)

  const category = new URL(page.url()).searchParams.get('category')
  expect(category, 'the category link did not set ?category=').toBeTruthy()
  // The active crumb is a span (aria-current), a parent crumb is a link - text matches both.
  await expect(breadcrumb(page).getByText(name).first()).toBeVisible()
  return name
}

/**
 * Phone equivalent of filterFirstCategory. The bottom-bar drawer drills into a category
 * before it navigates: the row is a button that pushes onto a local stack, and the
 * "All <name>" link below it is what actually sets ?category=.
 *
 * The category rows are addressed as `ul li button` because the drawer mixes buttons
 * (drill) and links (navigate) in one list, and `list-style: none` makes the implicit
 * list role unreliable to query across engines.
 */
export async function filterCategoryFromDrawer(page: Page): Promise<string> {
  const dialog = await openPhoneDrawer(page)
  const tab = dialog.getByRole('button', { name: 'Categories', exact: true })
  if ((await tab.getAttribute('aria-pressed')) !== 'true') await tab.click()

  const rows = dialog.locator('ul li button')
  await expect(rows.first()).toBeVisible({ timeout: 20_000 })
  const drill = rows.first()
  const name = (await drill.innerText()).trim()
  await drill.click()

  const link = dialog.getByRole('link', { name: `All ${name}` })
  await expect(link).toBeVisible()
  const params = linkParams(page, await link.getAttribute('href'))
  const pending = expectProductsQuery(page, params)
  await link.click()

  await expect(page).toHaveURL(/\/products\?category=/)
  await settle(page, pending, `the "${name}" drawer category`)
  await expect(dialog).toHaveCount(0)
  return name
}

/**
 * Picks a drill-down tile (sub-category, or brand for a leaf) that changes the query.
 * `:has(span.line-clamp-2)` is what separates a tile from the breadcrumb, which also lives
 * inside #products and also links to /products?category=. The tiles render the label in
 * that clamped span; the breadcrumb has no span at all.
 */
export async function drillDownTile(page: Page): Promise<string | null> {
  const before = new URL(page.url()).search
  const tiles = grid(page).locator('a[href^="/products?category="]:has(span.line-clamp-2)')
  const total = await tiles.count()

  for (let index = 0; index < total; index += 1) {
    const tile = tiles.nth(index)
    const href = await tile.getAttribute('href')
    if (!href) continue
    if (new URL(href, page.url()).search === before) continue
    const label = (await tile.innerText()).trim()
    const pending = expectProductsQuery(page, linkParams(page, href))
    await tile.click()
    await settle(page, pending, `the "${label}" tile`)
    return label
  }
  return null
}

/** A card's slug, read from the grid rather than hardcoded: the catalog is seeded data. */
export async function firstProductSlug(page: Page): Promise<{ slug: string; name: string }> {
  const link = productCards(page).first().locator('a[href^="/products/"]').first()
  const href = await link.getAttribute('href')
  expect(href, 'the first card links nowhere - is the catalog seeded?').toBeTruthy()
  const name = (await link.innerText()).trim()
  expect(name.length, 'the first card has no title').toBeGreaterThan(0)
  return { slug: href!.split('/').filter(Boolean).pop() as string, name }
}

export async function visibleCardNames(page: Page): Promise<string[]> {
  return productCards(page)
    .locator('h3 a')
    .allInnerTexts().then((names) => names.map((value) => value.trim()))
}

/** Card prices in listing order; a card without a numeric price is skipped, not guessed. */
export async function visiblePrices(page: Page): Promise<number[]> {
  const cards = productCards(page)
  const total = await cards.count()
  const prices: number[] = []
  for (let index = 0; index < total; index += 1) {
    const match = PRICE_PATTERN.exec((await priceOf(cards.nth(index)).innerText()).trim())
    if (match) prices.push(Number(match[0].replace(/[$\s,]/g, '')))
  }
  return prices
}

/** True when every step is <= the one before it (equal prices are allowed). */
export function isDescending(values: number[]): boolean {
  return values.every((value, index) => index === 0 || values[index - 1] >= value)
}

/** The "All categories • term • 39 products" summary line above the grid. */
export async function filterSummary(page: Page): Promise<string> {
  return (await grid(page).locator('p').filter({ hasText: /products/ }).first().innerText()).replace(/\s+/g, ' ').trim()
}

/**
 * Waits until the summary line agrees with the response that produced it.
 *
 * Reading it straight after a filter change would sometimes catch the previous query's
 * count, because the old cards stay painted while the new ones arrive. A zero-hit query
 * prints no count at all (catalog.tsx renders the span only when total > 0), so this is for
 * result sets that are expected to be non-empty.
 */
export async function expectSummaryTotal(page: Page, total: number): Promise<string> {
  let summary = ''
  await expect
    .poll(async () => {
      summary = await filterSummary(page)
      return Number(/([\d,]+) products/.exec(summary)?.[1]?.replace(/,/g, '') ?? NaN)
    }, { timeout: 15_000, message: `the summary line never came round to ${total} products` })
    .toBe(total)
  return summary
}

/**
 * Builds a search term from a title the grid itself returned. ProductSearchService
 * tokenises search_text and matches a token prefix, so any word of two or more
 * characters is guaranteed to find the product it came from.
 */
export async function discoverSearchTerm(page: Page): Promise<string> {
  const { name } = await firstProductSlug(page)
  return termFromName(name)
}
