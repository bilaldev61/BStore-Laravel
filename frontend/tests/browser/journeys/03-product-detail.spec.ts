import { test, expect } from '../fixture'
import { PRICE_PATTERN } from '../fixtures/test-data'
import { ROUTES } from '../fixtures/urls'
import { firstProductSlug } from '../helpers/catalog'
import { allowsWriteOps } from '../helpers/settings'
import { assertStayedOnStorefront, expectScrolled, gotoReady, scrollThrough } from '../helpers/nav'
import {
  addToCart,
  buyButtonLabel,
  currentPrice,
  noteProductImage,
  openProduct,
  openRecommendation,
  pickColor,
  pickOffer,
  quantityInput,
  quantityMax,
  setQuantity,
} from '../helpers/product'

/**
 * Visitor 3 - the shopper reading one listing.
 *
 * What the brief calls "the image gallery" does not exist in this storefront: the detail
 * page shows a single RemoteImage and swaps it when the selected variant changes, so the
 * gallery interaction is exercised through the colour and seller pickers that drive that
 * swap. The only real carousel is the home banner slider, covered by journey 01.
 *
 * The page is entirely read-only unless BSTORE_ALLOW_WRITE_OPS=1, in which case one guest
 * cart row is created in the local database and reported.
 */

test.describe('Visitor 3 · product detail', () => {
  test('reads a listing, switches variant choices and follows a recommendation', async ({ page, journey }, testInfo) => {
    let title = ''

    await test.step('open the first listing the grid returned', async () => {
      await gotoReady(page, ROUTES.home)
      const { slug, name } = await firstProductSlug(page)
      title = await openProduct(page, slug)
      expect(title).toBe(name)
      testInfo.annotations.push({ type: 'product', description: `${name} · ${new URL(page.url()).pathname}` })
    })

    await test.step('scroll the whole listing', async () => {
      await scrollThrough(page, 4)
      await expectScrolled(page)
    })

    await test.step('check the hero image resolved', async () => {
      await noteProductImage(page, title, testInfo)
    })

    await test.step('pick a colour, which is what swaps the picture', async () => {
      const color = await pickColor(page)
      if (color === null) {
        testInfo.annotations.push({ type: 'colors', description: 'this product has fewer than two colour variants' })
        return
      }
      expect(color.length, 'the swatch has no accessible name').toBeGreaterThan(0)
      testInfo.annotations.push({ type: 'color', description: color })
    })

    await test.step('choose a seller offer and check the price line follows it', async () => {
      const offer = await pickOffer(page)
      if (offer === null) {
        // No buyable offer means the panel shows "Out of stock"; there is nothing to price-check.
        expect(await buyButtonLabel(page)).toBe('Out of stock')
        return
      }
      expect(offer.price, `the offer label carries no price: ${offer.label}`).toMatch(PRICE_PATTERN)
      const shown = await currentPrice(page)
      expect(shown, `selected ${offer.label} but the price line says ${shown}`).toContain(offer.price)
      testInfo.annotations.push({ type: 'offer', description: `${offer.label} → ${shown}` })
    })

    await test.step('the quantity field clamps to the selected offer stock', async () => {
      const raw = await quantityMax(page)
      expect(raw, 'the quantity input carries no max attribute').toMatch(/^\d+$/)
      const max = Number(raw)

      await setQuantity(page, '2')
      await expect(quantityInput(page)).toHaveValue(String(Math.min(2, max)))

      await setQuantity(page, String(max + 50))
      await expect(quantityInput(page)).toHaveValue(String(max))

      await setQuantity(page, '1')
      await expect(quantityInput(page)).toHaveValue('1')
    })

    await test.step('follow a recommendation to another listing', async () => {
      const related = await openRecommendation(page)
      if (related === null) {
        testInfo.annotations.push({ type: 'recommendations', description: 'this product has no similar recommendations' })
        return
      }
      expect(related).not.toBe(title)
      // The image helper keys off the product name, so re-check it for the new page too.
      await noteProductImage(page, related, testInfo)
    })

    await test.step(`${journey.profile.label}: the listing fits the viewport`, async () => {
      // A real responsive check rather than a screenshot: nothing may overflow
      // horizontally at this width, which is what a shopper feels as a sideways scrollbar.
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
      expect(overflow, `the page overflows its ${journey.profile.use.viewport.width}px viewport by ${overflow}px`).toBeLessThanOrEqual(1)
    })

    await assertStayedOnStorefront(page)
  })

  test('adding to the cart is only attempted when writes are explicitly allowed', async ({ page }, testInfo) => {
    await gotoReady(page, ROUTES.home)
    const { slug } = await firstProductSlug(page)
    await openProduct(page, slug)

    if (!allowsWriteOps()) {
      // Default path: assert the control exists and is wired, without POSTing /cart/items.
      const label = await buyButtonLabel(page)
      expect(['Add to cart', 'Out of stock', 'Adding…']).toContain(label)
      testInfo.annotations.push({
        type: 'write-skipped',
        description: `the buy button reads "${label}"; set BSTORE_ALLOW_WRITE_OPS=1 to create a local guest cart row`,
      })
      return
    }

    const label = await addToCart(page)
    testInfo.annotations.push({
      type: 'write-performed',
      description: label === 'Add to cart' ? 'created one guest cart row (POST /cart/items)' : `button read "${label}", nothing was posted`,
    })
  })
})
