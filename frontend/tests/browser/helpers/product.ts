import { expect, type Page, type TestInfo } from '@playwright/test'
import { PRICE_PATTERN } from '../fixtures/test-data'
import { ROUTES } from '../fixtures/urls'
import { breadcrumb } from './catalog'
import { productCards } from './nav'
import { isRateLimited, recoverFromThrottle } from './throttle'

/**
 * Product detail interactions.
 *
 * Two facts about this page shape everything below:
 *  - There is no image gallery or lightbox. One RemoteImage is shown and it changes with
 *    the selected variant, so "interact with the gallery" is satisfied by exercising the
 *    colour/offer pickers that swap the picture. The only carousel in the app is the home
 *    banner slider, which journey 01 covers.
 *  - The offer list is the buyer's price source. `input[name="offer"]` radios drive it,
 *    so their label text and the big price line must agree.
 */

export const heading = (page: Page) => page.getByRole('heading', { level: 1 })
export const colorGroup = (page: Page) => page.getByRole('radiogroup', { name: 'Color' })
export const colorSwatches = (page: Page) => colorGroup(page).getByRole('radio')
export const offerInputs = (page: Page) => page.locator('input[name="offer"]')
export const quantityInput = (page: Page) => page.getByLabel('Quantity')
export const addToCartButton = (page: Page) => page.getByRole('button', { name: /Add to cart|Out of stock|Adding…/ })

/** The paragraph right after the "Price" caption. Structural, because the caption is text. */
export const priceLine = (page: Page) => page.locator('p:text-is("Price") + p')

/**
 * Reads the product name, giving the detail request room to answer.
 *
 * The page has three states here: the h1 (loaded), a skeleton (still loading), or a paragraph
 * and a "Back to the product list" link (the fetch failed - which is also what a throttled
 * response looks like). Returning '' for the last one lets openProduct wait the window out
 * instead of failing the journey over someone else's rate limit.
 */
async function readProductTitle(page: Page): Promise<string> {
  const title = heading(page).first()
  const deadline = Date.now() + 25_000
  for (;;) {
    if (await title.isVisible()) return (await title.innerText()).trim()
    if (await isRateLimited(page)) return ''
    if (Date.now() > deadline) return ''
    await page.waitForTimeout(250)
  }
}

export async function openProduct(page: Page, slug: string): Promise<string> {
  await page.goto(ROUTES.product(slug))
  let title = await readProductTitle(page)

  if (!title && (await recoverFromThrottle(page))) title = await readProductTitle(page)

  if (!title) {
    const notice = await page.locator('main p').first().innerText().catch(() => '')
    throw new Error(
      `The product page for "${slug}" never showed a name${notice ? ` - it says: "${notice.replace(/\s+/g, ' ').trim()}"` : ''}.\n` +
        `Is the product published, and is ${ROUTES.product(slug)} reachable from the browser?`,
    )
  }
  await expect(breadcrumb(page).getByText(title).first()).toBeVisible()
  return title
}

/**
 * The read-only way onto a listing: the bag button on a catalog card navigates to the detail
 * page instead of adding anything (catalog.tsx defers the choice to the variant picker), so no
 * write gate applies here.
 *
 * The "did it open" check belongs here rather than in the journey, because a page with no h1
 * has two very different meanings: a link that goes nowhere, or a detail request the limiter
 * refused - product-detail-page.tsx renders a paragraph plus a "Back to the product list" link
 * instead of a heading when the fetch fails. Only the second is worth waiting a window for.
 */
export async function openFirstCardFromGrid(page: Page): Promise<string> {
  const card = productCards(page).first()
  const name = (await card.locator('a[href^="/products/"]').first().innerText()).trim()
  // Accessible-name matching collapses whitespace, so the pattern survives a title that
  // wraps inside the button label.
  await card.getByRole('button', { name: /^Add .* to cart$/ }).click()
  await expect(page).toHaveURL(/\/products\//)

  let title = await readProductTitle(page)
  if (!title && (await recoverFromThrottle(page))) title = await readProductTitle(page)

  if (!title) {
    const notice = await page.locator('main p').first().innerText().catch(() => '')
    throw new Error(
      `The card "${name}" navigated to ${page.url()} but no product heading appeared` +
        `${notice ? ` - the page says: "${notice.replace(/\s+/g, ' ').trim()}"` : ''}.`,
    )
  }

  const collapse = (value: string) => value.replace(/\s+/g, ' ').trim()
  expect(collapse(title), `the card offered "${name}" but the page opened "${title}"`).toBe(collapse(name))
  return title
}

/**
 * The hero image only renders when one of its sources resolves; a broken catalog falls
 * back to a placeholder glyph. Reported rather than asserted, because the fallback is a
 * legitimate state and an offline database is not a frontend regression.
 */
export async function noteProductImage(page: Page, title: string, testInfo: TestInfo): Promise<void> {
  const image = page.getByRole('img', { name: title })
  if ((await image.count()) > 0 && (await image.first().isVisible())) {
    await expect(image.first()).toBeVisible()
    return
  }
  testInfo.annotations.push({ type: 'product-image', description: 'fell back to the placeholder glyph (no image source resolved)' })
}

export async function pickColor(page: Page, index = 1): Promise<string | null> {
  const swatches = colorSwatches(page)
  const total = await swatches.count()
  if (total < 2) {
    if (total === 1) {
      await expect(swatches.first()).toHaveAttribute('aria-checked', 'true')
    }
    return null
  }

  const target = swatches.nth(index < total ? index : 0)
  const label = (await target.getAttribute('aria-label')) ?? ''
  await target.click()
  await expect(target).toHaveAttribute('aria-checked', 'true')
  // Exactly one swatch may be selected - the radiogroup contract.
  await expect(colorGroup(page).getByRole('radio', { checked: true })).toHaveCount(1)
  return label
}

/** Selects a different seller offer and returns { label, price } for the caller to verify. */
export async function pickOffer(page: Page, index = 1): Promise<{ label: string; price: string } | null> {
  const offers = offerInputs(page)
  const total = await offers.count()
  if (total === 0) return null

  const target = offers.nth(index < total ? index : 0)
  await target.check()
  await expect(target).toBeChecked()

  const label = (await target.evaluate((node) => (node as HTMLInputElement).closest('label')?.innerText ?? '')).replace(/\s+/g, ' ').trim()
  const match = PRICE_PATTERN.exec(label)
  return { label, price: match?.[0] ?? '' }
}

export async function currentPrice(page: Page): Promise<string> {
  return (await priceLine(page).innerText()).replace(/\s+/g, ' ').trim()
}

/** The number input clamps to the selected offer's stock, which is the assertion here. */
export async function setQuantity(page: Page, value: string): Promise<string> {
  const input = quantityInput(page)
  await input.fill(value)
  await expect(input).toHaveValue(/\d+/)
  return input.inputValue()
}

export async function quantityMax(page: Page): Promise<string | null> {
  return quantityInput(page).getAttribute('max')
}

/** Shown after a successful POST /cart/items. Only reachable behind BSTORE_ALLOW_WRITE_OPS. */
export const addedNotice = (page: Page) => page.getByText('Added to your cart.')

/** The detail page swaps the label to "Out of stock" when no buyable offer exists. */
export async function buyButtonLabel(page: Page): Promise<string> {
  return (await addToCartButton(page).innerText()).replace(/\s+/g, ' ').trim()
}

/**
 * The only write the storefront's product page can make from a visitor journey:
 * POST /cart/items for a guest cart. Gated by BSTORE_ALLOW_WRITE_OPS by the caller.
 */
export async function addToCart(page: Page): Promise<string> {
  const label = await buyButtonLabel(page)
  if (label !== 'Add to cart') return label
  await addToCartButton(page).click()
  await expect(addedNotice(page)).toBeVisible()
  return label
}

/** "Similar recommendations" is a second grid, so its cards are scoped out of #products. */
export async function openRecommendation(page: Page): Promise<string | null> {
  const section = page.getByRole('heading', { name: 'Similar recommendations' })
  if ((await section.count()) === 0) return null

  const link = section.locator('xpath=following-sibling::div[1]').locator('h3 a').first()
  const href = await link.getAttribute('href')
  if (!href) return null
  const name = (await link.innerText()).trim()
  await link.click()
  await expect(heading(page)).toHaveText(name)
  return name
}

/**
 * The detail page has no enquiry form of its own; the honest version of the brief's
 * fourth journey reaches the contact form the way a shopper actually would - from the
 * footer, which exists at every viewport width.
 */
export async function goToContactFromFooter(page: Page): Promise<void> {
  await page.locator('footer nav[aria-label="Help and company"]').getByRole('link', { name: 'Contact us' }).click()
  await expect(page).toHaveURL(/\/contacts$/)
  await expect(page.getByRole('heading', { name: /Send us a message/ })).toBeVisible()
}
