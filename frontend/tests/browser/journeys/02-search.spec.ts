import { test, expect } from '../fixture'
import { ROUTES, productsUrl } from '../fixtures/urls'
import { SEARCH_MIN_TERM } from '../fixtures/test-data'
import {
  clearSearch,
  discoverSearchTerm,
  drillDownTile,
  expectSummaryTotal,
  filterCategoryFromDrawer,
  filterFirstCategory,
  isDescending,
  reportedTotal,
  setSort,
  sortButton,
  submitCurrentTerm,
  useKeyboardSuggestions,
  visiblePrices,
} from '../helpers/catalog'
import { assertStayedOnStorefront, gotoReady, productCards } from '../helpers/nav'
import { openFirstCardFromGrid } from '../helpers/product'
import { productTotal } from '../helpers/settings'

/**
 * Visitor 2 - the shopper who arrives with a question.
 *
 * Every term used here is taken from a product the grid itself returned: the catalog is
 * seeded data, so hardcoding "camera" would make the journey fail the day the demo data
 * changes. The listing keeps its state in the query string, which is what lets each filter
 * be checked by URL as well as by what is on screen.
 *
 * Read-only throughout - no cart row, no contact message, no account.
 */

test.describe('Visitor 2 · search and filtering', () => {
  test('searches, sorts, filters by category and opens a listing', async ({ page, journey }, testInfo) => {
    let term = ''

    await test.step('learn a search term from the seeded catalog', async () => {
      await gotoReady(page, ROUTES.home)
      term = await discoverSearchTerm(page)
      expect(term.length, 'a term shorter than the API minimum cannot match').toBeGreaterThanOrEqual(SEARCH_MIN_TERM)
    })

    await test.step('type it and use the suggestion overlay with the keyboard', async () => {
      const suggestion = await useKeyboardSuggestions(page, term)
      expect(suggestion.length, 'the first suggestion had no label').toBeGreaterThan(0)
      testInfo.annotations.push({ type: 'suggestion', description: `first hit: ${suggestion}` })
    })

    await test.step('submit the term and land on the results grid', async () => {
      // The overlay is already closed by Escape, so Enter reaches the form's submit handler.
      const response = await submitCurrentTerm(page, term)
      expect(await productCards(page).count(), 'the search returned an empty grid').toBeGreaterThan(0)

      // Double entry: the count the API reported for this exact query is the count the grid
      // has to settle on. A one-word term may legitimately match a single product - the demo
      // store's newest item is a one-off - so the ordering is judged on the category grid
      // below, where every top-level category holds several products.
      const total = await reportedTotal(response)
      expect(total, 'the products response carried no meta.total').not.toBeNull()
      expect(total!, `the API answered ${total} hits out of ${productTotal()} published products`).toBeLessThanOrEqual(productTotal())

      const summary = await expectSummaryTotal(page, total!)
      expect(summary, 'the summary line does not echo the term').toContain(term)
      testInfo.annotations.push({ type: 'search', description: `"${term}" -> ${total} product(s)` })
    })

    await test.step('narrow to a category using the chrome this viewport ships', async () => {
      const name = journey.profile.phoneLayout
        ? await filterCategoryFromDrawer(page)
        : await filterFirstCategory(page)

      const params = new URL(page.url()).searchParams
      expect(params.get('category'), 'the category filter never reached the URL').toBeTruthy()
      // Verified behaviour, not a guess: the category links point at /products?category=…
      // and therefore drop the search term, which is what a shopper expects from the bar.
      expect(params.get('search'), 'a category click kept the old search term').toBeNull()
      testInfo.annotations.push({ type: 'category', description: name })
    })

    await test.step('sort by highest price where there is a grid to order', async () => {
      await setSort(page, 'Highest price', 'price_desc')
      const prices = await visiblePrices(page)
      expect(prices.length, 'the category grid showed no numeric price at all').toBeGreaterThan(0)
      if (prices.length < 2) {
        // A category this thin cannot demonstrate an ordering. Saying so beats passing.
        testInfo.annotations.push({ type: 'sort-order', description: `only ${prices.length} priced card(s), so price_desc ordering is not judgeable` })
      } else {
        // Soft: a store can legitimately tie two prices, and a card without one is skipped.
        expect.soft(isDescending(prices), `price_desc came out as ${prices.join(', ')}`).toBe(true)
      }
    })

    await test.step('drill one level deeper through a tile', async () => {
      const tile = await drillDownTile(page)
      if (tile === null) {
        testInfo.annotations.push({ type: 'drilldown', description: 'no sub-category or brand tile changed the filter for this category' })
        return
      }
      expect(new URL(page.url()).search, 'the tile click did not change the query').not.toBe('')
      testInfo.annotations.push({ type: 'drilldown', description: tile })
    })

    await test.step('open a listing from the grid', async () => {
      await expect(productCards(page).first()).toBeVisible()
      // The helper reads the heading itself, so a detail request the limiter refused is told
      // apart from a card that goes nowhere (see openFirstCardFromGrid in helpers/product.ts).
      await openFirstCardFromGrid(page)
    })

    await assertStayedOnStorefront(page)
  })

  test('a shared filtered URL rebuilds the grid, and the clear button resets it', async ({ page }) => {
    await gotoReady(page, productsUrl({ sort: 'price_asc' }))
    await expect(sortButton(page, 'Lowest price')).toHaveAttribute('aria-pressed', 'true')

    // Reaching for the first card's title gives a term the suggestion endpoint can answer.
    const term = await discoverSearchTerm(page)
    await test.step('search from the listing page itself', async () => {
      await useKeyboardSuggestions(page, term)
      const response = await submitCurrentTerm(page, term)
      const total = await reportedTotal(response)
      expect(total, 'the products response carried no meta.total').not.toBeNull()
      expect(await expectSummaryTotal(page, total!), 'the summary line does not echo the term').toContain(term)

      // Verified behaviour rather than a wish: site-header.tsx submits to
      // /products?search=… , so searching restarts the listing and drops the sort the
      // shopper had picked. If that ever changes, this is where it shows up.
      expect(new URL(page.url()).searchParams.get('sort'), 'a search unexpectedly kept the sort').toBeNull()
    })

    await test.step('clear the term from inside the field', async () => {
      await clearSearch(page)
      expect(new URL(page.url()).searchParams.get('search')).toBeNull()
    })

    await assertStayedOnStorefront(page)
  })
})
