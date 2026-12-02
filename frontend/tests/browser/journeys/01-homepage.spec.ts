import { test, expect } from '../fixture'
import { ROUTES } from '../fixtures/urls'
import {
  assertStayedOnStorefront,
  backToTop,
  closeCategoryPanel,
  closePhoneDrawer,
  footer,
  gotoReady,
  grid,
  openCategoryPanel,
  openPhoneDrawer,
  phoneBar,
  productCards,
  scrollThrough,
} from '../helpers/nav'

/**
 * Visitor 1 - the homepage arrival.
 *
 * Covers: first paint, the catalog leaving its skeleton, the only carousel in the app,
 * responsive navigation (category panel on wide viewports, bottom bar + drawer on
 * phones), the theme control, and the footer's return to the top.
 */

test.describe('Visitor 1 · homepage', () => {
  test('arrives, reads the catalog and gets back to the top', async ({ page, journey }) => {
    await test.step('open the homepage and wait until it is usable', async () => {
      await gotoReady(page, ROUTES.home)
      await expect(page.getByRole('heading', { name: 'Where would you like to start?' })).toBeVisible()
      expect(await productCards(page).count(), 'the grid stayed a skeleton').toBeGreaterThan(0)
    })

    await test.step('drive the banner carousel', async () => {
      const carousel = page.getByRole('region', { name: 'Store banners' })
      await expect(carousel).toHaveAttribute('aria-roledescription', 'carousel')

      const dots = page.getByRole('button', { name: /^Banner \d+$/ })
      const total = await dots.count()
      test.skip(total < 2, 'a single banner has no carousel controls to exercise')

      await expect(dots.first()).toHaveAttribute('aria-current', 'true')
      await dots.nth(1).click()
      await expect(dots.nth(1)).toHaveAttribute('aria-current', 'true')

      // The arrows are `hidden sm:grid`, so this half only runs where they exist.
      const next = page.getByRole('button', { name: 'Next banner' })
      if (await next.isVisible()) {
        await next.click()
        await expect(dots.nth(2 < total ? 2 : 0)).toHaveAttribute('aria-current', 'true')
      }
    })

    await test.step('scroll the whole page', async () => {
      const scrolledTo = await scrollThrough(page)
      expect(scrolledTo, 'the page did not scroll').toBeGreaterThan(0)
      await expect(footer(page).getByRole('button', { name: 'Back to top' })).toBeVisible()
    })

    await test.step('open the navigation this viewport actually ships', async () => {
      if (journey.profile.phoneLayout) {
        const dialog = await openPhoneDrawer(page)
        await expect(dialog.getByLabel('Search for products')).toBeVisible()
        // The drawer has two tabs; the Menu tab is where the real routes live. `exact` is
        // required: the backdrop is <button aria-label="Close menu">, so a substring match
        // on "Menu" resolves to two elements (mobile-bottom-nav.tsx:77).
        await dialog.getByRole('button', { name: 'Menu', exact: true }).click()
        await expect(dialog.getByRole('link', { name: 'Wishlist' })).toBeVisible()
        await expect(dialog.getByRole('button', { name: 'Categories', exact: true })).toHaveAttribute('aria-pressed', 'false')
        await closePhoneDrawer(page)
      } else {
        const { links } = await openCategoryPanel(page)
        const drilled = links.nth((await links.count()) - 1)
        const label = (await drilled.innerText()).trim()
        await drilled.click()
        await expect(page).toHaveURL(/\/products\?category=/)
        await expect(grid(page).getByText(label).first()).toBeVisible()
        await gotoReady(page, ROUTES.home)
        await closeCategoryPanel(page)
      }
    })

    await test.step('switch the theme, which only touches localStorage', async () => {
      const toggle = page.getByRole('button', { name: /Switch to (dark|light) mode/ })
      const before = await page.evaluate(() => document.documentElement.classList.contains('dark'))
      await toggle.click()
      await expect
        .poll(() => page.evaluate(() => document.documentElement.classList.contains('dark')))
        .toBe(!before)
      expect(await page.evaluate(() => localStorage.getItem('sm_theme'))).toBe(before ? 'light' : 'dark')
      await toggle.click()
    })

    await test.step('return to the top from the footer', async () => {
      await scrollThrough(page, 2)
      await backToTop(page)
    })

    await assertStayedOnStorefront(page)
  })

  test('the phone navigation bar is only reachable on a phone viewport', async ({ page, journey }) => {
    await gotoReady(page, ROUTES.home)
    const bar = phoneBar(page)
    const visible = await bar.isVisible()

    // This asserts the breakpoint contract rather than assuming it: below Tailwind's
    // `sm` the bottom bar replaces the desktop category strip.
    expect(visible).toBe(journey.profile.phoneLayout)
    expect(await page.locator('header nav[aria-label="Product categories"]').isVisible()).toBe(!journey.profile.phoneLayout)
  })
})
