import { expect, type Locator, type Page } from '@playwright/test'
import survey from '../../../survey.config.mjs'
import { envKey, resolveApiBaseUrl } from './settings'
import { limitPerMinute, recoverFromThrottle } from './throttle'

/**
 * Navigation helpers.
 *
 * Every locator here is derived from a role, a label or an aria attribute that already
 * exists in the shipped markup (there are no data-testid hooks in this app, and adding
 * them for tests alone was judged not worth the surface area). The one place a CSS
 * selector is used is a `header`/`footer` scoping tag, because the storefront renders
 * `nav[aria-label="Product categories"]` in both.
 *
 * Two of these are the site's shape rather than the tool's, so they are read from
 * `journey.ready` in survey.config.mjs: which element proves the catalog grid exists, and which
 * one proves the chrome is painted. Everything else below is a journey's own business.
 */

export const header = (page: Page) => page.locator('header')
export const footer = (page: Page) => page.locator('footer')
export const categoryNav = (page: Page) => header(page).locator('nav[aria-label="Product categories"]')
export const phoneBar = (page: Page) => page.getByRole('navigation', { name: 'Primary' })

/** The catalog grid section, named by the config. Resolved lazily so a site without one can load. */
export const grid = (page: Page): Locator => {
  const selector = survey.journey.ready.gridSelector as string | null
  if (!selector) {
    throw new Error(
      'A grid helper ran with journey.ready.gridSelector = null in survey.config.mjs.\n' +
        'Set the selector for the site\'s catalog section, or do not call a grid helper on it.',
    )
  }
  return page.locator(selector)
}

/**
 * Areas no storefront journey may enter. /admin/* is a route in App.tsx that hands the
 * browser off to the Blade panel, and /account is behind RequireAuth - both would make
 * a later assertion fail for a reason that has nothing to do with the journey.
 */
const OFF_LIMITS = ['/admin', '/account', '/checkout', '/orders']

/**
 * "The page is usable" for this SPA means three things: the shell is painted, the
 * catalog section has left its skeleton, and the grid did not fall back to the
 * retry card - which is what the storefront shows when the API origin is unreachable.
 *
 * Only pages whose type is listed in `journey.ready.gridTypes` can be waited on this way.
 */
export async function gotoReady(page: Page, path = '/'): Promise<void> {
  await gotoShell(page, path)
  await expectGridReady(page)
}

/**
 * Waits for the app shell only. Pages without the catalog grid (such as /contacts)
 * must use this, because gotoReady would poll forever for cards that never exist.
 *
 * A site whose shell has no stable landmark sets `journey.ready.shellSelector` to null and gets a
 * network-idle wait instead: still a real signal that something painted, just a weaker one, and the
 * survey notes it on the row.
 */
export async function gotoShell(page: Page, path = '/'): Promise<void> {
  await page.goto(path, { waitUntil: 'domcontentloaded' })
  const shell = survey.journey.ready.shellSelector as string | null
  if (shell) {
    await expect(page.locator(shell).first()).toBeVisible()
    return
  }
  await page.waitForLoadState('networkidle', { timeout: Number(survey.journey.ready.idleTimeoutMs) }).catch(() => {})
}

/** What the catalog area is doing right now, with the page's own words when it failed. */
async function gridState(page: Page): Promise<{ state: 'ready' | 'error' | 'pending'; detail: string }> {
  const cards = grid(page).locator('article')
  const retry = grid(page).getByRole('button', { name: 'Try again' })

  if (await retry.isVisible()) {
    // The message sits next to the button inside the same card. Reading it is what separates
    // "the backend is down", "the limiter said no" and "this port is not in config/cors.php".
    const detail = await retry
      .locator('xpath=preceding-sibling::p')
      .first()
      .innerText()
      .then((text) => text.replace(/\s+/g, ' ').trim())
      .catch(() => '')
    return { state: 'error', detail }
  }
  return { state: (await cards.count()) > 0 ? 'ready' : 'pending', detail: '' }
}

/** Polls until the grid resolves, so an error answer comes back in seconds, not in 30. */
async function awaitGrid(page: Page, timeout: number): Promise<{ state: string; detail: string }> {
  const deadline = Date.now() + timeout
  let state = await gridState(page)
  while (state.state === 'pending' && Date.now() < deadline) {
    await page.waitForTimeout(250)
    state = await gridState(page)
  }
  return state
}

export async function expectGridReady(page: Page): Promise<void> {
  let state = await awaitGrid(page, 30_000)

  if (state.state === 'error' && (await recoverFromThrottle(page))) {
    // One 60-second window, then look again: helpers/throttle.ts explains why waiting is
    // honest here and hammering the endpoint in a retry loop would not be.
    state = await awaitGrid(page, 30_000)
  }

  if (state.state === 'ready') return

  throw new Error(
    `The catalog never rendered on ${page.url()}` +
      `${state.state === 'error' && state.detail ? ` - the page says: "${state.detail}"` : ' - no cards and no error card appeared before the timeout'}.\n` +
      `Check the API origin the browser was given: ${resolveApiBaseUrl()}.\n` +
      'Two known reasons this appears: the dev server may handle one request at a time, so\n' +
      `more than one worker (${envKey('WORKERS')}) can queue a fetch until the browser gives up on\n` +
      `it; and the API is throttled at ${limitPerMinute()} requests/minute per IP, which a whole suite shares.`,
  )
}

/**
 * The grid only: how many cards are on screen right now.
 *
 * "Cards exist" does NOT mean "these cards match the URL" - use-async.ts keeps the previous
 * response visible while the next one is in flight. Helpers that change the query therefore
 * wait for the request itself (see expectProductsQuery in catalog.ts).
 */
export function productCards(page: Page): Locator {
  return grid(page).locator('article')
}

/**
 * Scrolls with real wheel input rather than window.scrollTo, because an interaction is
 * what INP samples. The short settle wait lets smooth scrolling finish before the next
 * event, which is the only fixed delay in the suite.
 */
export async function scrollThrough(page: Page, steps = 5): Promise<number> {
  const bottom = await page.evaluate(() => document.body.scrollHeight - window.innerHeight)
  for (let step = 1; step <= steps; step += 1) {
    await page.mouse.wheel(0, Math.max(240, Math.round(bottom / steps)))
    await page.waitForTimeout(120)
  }
  return page.evaluate(() => window.scrollY)
}

export async function expectScrolled(page: Page): Promise<void> {
  await expect
    .poll(() => page.evaluate(() => window.scrollY), { message: 'the page did not scroll' })
    .toBeGreaterThan(0)
}

/** Desktop and tablet only: the category bar is `hidden sm:block`. */
export async function openCategoryPanel(page: Page): Promise<{ toggle: Locator; links: Locator }> {
  const nav = categoryNav(page)
  const toggle = nav.getByRole('button', { name: 'All categories' })
  const links = nav.getByRole('link')

  await expect(toggle).toHaveAttribute('aria-expanded', 'false')
  const stripCount = await links.count()
  await toggle.click()
  await expect(toggle).toHaveAttribute('aria-expanded', 'true')

  // The panel renders after the strip in the DOM, so link number `stripCount` is the
  // first one that only exists while the panel is open.
  await expect(links.nth(stripCount)).toBeVisible()
  return { toggle, links }
}

export async function closeCategoryPanel(page: Page): Promise<void> {
  const toggle = categoryNav(page).getByRole('button', { name: 'All categories' })
  if ((await toggle.getAttribute('aria-expanded')) === 'true') await toggle.click()
  await expect(toggle).toHaveAttribute('aria-expanded', 'false')
}

/** Phone chrome only: the bottom bar and the slide-in drawer are `sm:hidden`. */
export async function openPhoneDrawer(page: Page): Promise<Locator> {
  // `exact` because the drawer this click opens carries a backdrop button labelled
  // "Close menu": a substring match would find it as soon as the drawer is in the DOM.
  await phoneBar(page).getByRole('button', { name: 'Menu', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Menu' })
  await expect(dialog).toBeVisible()
  return dialog
}

export async function closePhoneDrawer(page: Page): Promise<void> {
  const backdrop = page.getByRole('button', { name: 'Close menu' })
  // The backdrop is `absolute inset-0` and the panel is `w-[85%] max-w-xs` on the start edge
  // (mobile-bottom-nav.tsx:77-78), so the geometric centre of the button lies under the panel.
  // A plain click() aims at that centre, gets intercepted forever and times out; tapping the
  // strip of backdrop beside the drawer is what a person does instead.
  const box = await backdrop.boundingBox()
  expect(box, 'the drawer backdrop has no box - is the drawer open?').not.toBeNull()
  await backdrop.click({ position: { x: Math.round(box!.width - 12), y: Math.round(box!.height / 2) } })
  await expect(page.getByRole('dialog', { name: 'Menu' })).toHaveCount(0)
}

/** Footer → Back to top, asserted by scroll position rather than by animation end. */
export async function backToTop(page: Page): Promise<void> {
  await footer(page).getByRole('button', { name: 'Back to top' }).click()
  await expect
    .poll(() => page.evaluate(() => window.scrollY), { message: 'Back to top did not return to the top' })
    .toBeLessThanOrEqual(4)
}

/** Guards against a journey wandering off the public storefront. */
export async function assertStayedOnStorefront(page: Page): Promise<void> {
  const path = new URL(page.url()).pathname
  const offender = OFF_LIMITS.find((prefix) => path === prefix || path.startsWith(`${prefix}/`))
  expect(offender, `journey left the public storefront into ${path}`).toBeUndefined()
}
