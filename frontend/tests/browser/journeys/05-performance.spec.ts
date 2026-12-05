import { chromium } from '@playwright/test'
import { test, expect } from '../fixture'
import path from 'node:path'
import { ROUTES } from '../fixtures/urls'
import { firstProductSlug } from '../helpers/catalog'
import { gotoReady, scrollThrough } from '../helpers/nav'
import { allowsWriteOps, envKey, lighthouseAudits } from '../helpers/settings'
import { auditRoutes, formFactorFor, formatAudit, type AuditTarget } from '../helpers/audit'
import { readVitals, COLLECTOR } from '../helpers/vitals'

/**
 * Visitor 5 - the performance contract.
 *
 * Two instruments, answering two different questions, over the same build:
 *
 *   1. the in-page Web Vitals collector (helpers/vitals.ts) measures the journey that actually
 *      ran, on this machine, warm and unthrottled. It is the regression tripwire: if a change
 *      moves CLS on the path a visitor takes, this test sees it on every run.
 *   2. Lighthouse (helpers/audit.ts) measures the same routes under simulated slow-4G and a 4x
 *      CPU slowdown, and names the fix with the milliseconds it is worth. It is the diagnosis,
 *      and it runs only under `npm run test:browser:audit` because it costs about a minute per
 *      profile.
 *
 * Neither is a reporting service. Nothing leaves this machine, no token is needed, and a fresh
 * clone gets the same numbers.
 */

test.describe('Web Vitals collected for this profile', () => {
  test('the collector measured all five metrics after real interactions', async ({ page, journey }, testInfo) => {
    await gotoReady(page, ROUTES.home)
    await scrollThrough(page, 4)
    // A click is what produces an INP sample; the theme toggle writes nothing but localStorage.
    await page.getByRole('button', { name: /Switch to (dark|light) mode/ }).click()

    const vitals = await readVitals(page)
    expect(vitals, `the collector never installed - window.${COLLECTOR.globalName} is missing`).not.toBeNull()
    const snapshot = vitals!

    testInfo.annotations.push({ type: 'web-vitals (this machine, unthrottled)', description: JSON.stringify(snapshot) })
    testInfo.annotations.push({ type: 'write-mode', description: allowsWriteOps() ? `${envKey('ALLOW_WRITE_OPS')}=1` : 'read-only run' })

    // Presence is asserted, grades are reported: a dev-server number is not a field number,
    // which is why the same suite runs against `npm run build && npm run preview` too, and why
    // the Lighthouse pass below throttles.
    expect(snapshot.fcp, 'no First Contentful Paint was recorded').not.toBeNull()
    expect(snapshot.lcp, 'no Largest Contentful Paint was recorded').not.toBeNull()
    expect(snapshot.ttfb, 'no Time To First Byte was recorded').not.toBeNull()
    expect(Number.isFinite(snapshot.cls), 'CLS is not a number').toBe(true)

    // INP is reported, never demanded. Event Timing only surfaces an interaction whose duration reaches
    // the collector's `durationThreshold`, and that threshold has a hard floor: Chromium rounds
    // durations to 8 ms and clamps the threshold at 16 ms. Helpers used to read 40 here on the belief
    // that nothing lower was delivered, which cost a census row its only measurement (a 32 ms click),
    // so the floor is 16 now and the snapshot itself reports what it was measured against.
    // Zero interactions therefore still means "nothing reached the floor", not a failure. Lighthouse
    // covers the same ground as a lab metric (Total Blocking Time) under a 4x CPU slowdown, which is
    // the number a real device would show.
    const floor = snapshot.inpFloor ?? 40
    if (snapshot.interactions === 0) {
      expect(snapshot.inp, 'nothing crossed the event threshold, yet INP was measured').toBeNull()
      testInfo.annotations.push({
        type: 'inp',
        description: `no interaction reached the ${floor}ms Event Timing floor - the app responded faster, so no INP sample exists locally`,
      })
    } else {
      expect(snapshot.inp, `${snapshot.interactions} interaction(s) were counted but INP is null`).not.toBeNull()
      expect(snapshot.inp!, 'INP').toBeGreaterThan(0)
      expect.soft(snapshot.inp!, `INP ${snapshot.inp}ms against the 200ms "good" budget on ${journey.profile.label}`).toBeLessThanOrEqual(200)
    }

    expect(snapshot.fcp!, 'FCP').toBeGreaterThan(0)
    expect(snapshot.lcp!, 'LCP').toBeGreaterThanOrEqual(snapshot.fcp!)
    expect(snapshot.ttfb!, 'TTFB against the Vite dev server on localhost').toBeGreaterThan(0)

    // The layout-shift budget is the one number this app can be held to on every run,
    // because the catalog deliberately reserves space for its drill-down tiles.
    expect.soft(snapshot.cls, `CLS ${snapshot.cls} exceeds the 0.1 "good" threshold on ${journey.profile.label}`).toBeLessThanOrEqual(0.1)
  })
})

type Budget = { lcp: number; cls: number; tbt: number }

/**
 * Google's published "good" boundary for the lab equivalents. This is the target, and it is what
 * the app is being driven toward - not, today, what the mobile build meets.
 */
const PUBLISHED: Budget = { lcp: 2500, cls: 0.1, tbt: 200 }

/**
 * Mobile-class ceilings this build is actually held to, measured on the production build under the
 * simulated 150 ms / 1638.4 kbps / 4x CPU preset on 2026-12-03.
 *
 * This is a ratchet and it only turns one way. When a fix lands, lower the number to what the route
 * now measures and put the old one in the commit message; never raise it because a run was
 * inconvenient. Anything absent here falls through to `PUBLISHED`, which the build already clears.
 * The measured spread is recorded beside each entry because a budget nobody can re-derive is a
 * budget nobody will trust later.
 *
 * LCP and CLS ceilings sit about 10% above the worst of the runs below, TBT 25-45% above. Why the
 * asymmetry is measured rather than assumed: tablet product CLS read 0.196 in every single run,
 * while tablet catalog LCP read 4773, 4834, 4805 and 5478 ms and one route's TBT read 136, 126, 242
 * and 260 - all on the same build, the same machine, five minutes apart. Simulated throttling
 * removes the network's variance and leaves the laptop's, and that is roughly a tenth.
 *
 * So a ceiling has to be above the noise floor to mean anything, which is why the breach case gets
 * one retry below rather than a number wide enough to never fire. The published figure prints in
 * every assertion message, so the widening stays visible instead of quietly becoming the standard.
 */
const RATCHET: Record<string, Partial<Budget>> = {
  // LCP 3994 / 3357 / 3427 (mobile) and 4554 / 3393 / 3601 (tablet); TBT peaked at 260.
  home: { lcp: 5000, tbt: 350 },
  // The noisiest route: LCP 4771 / 4831 / 4808 (mobile) and 4773 / 4834 / 4805 / 5478 (tablet).
  // TBT 136 / 126 / 242.
  products: { lcp: 6000, tbt: 350 },
  // LCP 3762 / 3906 / 3938 (mobile) and 3847 / 3936 / 3877 / 4242 (tablet). CLS is 0.196 in every
  // run - the unreserved recommendations block that §9 item 7 of docs/browser-testing.md traces.
  product: { lcp: 4700, cls: 0.2, tbt: 350 },
  // The lightest page and the closest to the published target: LCP 2820 / 2900 / 2835 and
  // 3030 / 3037 / 2902. TBT reached 362.
  contacts: { lcp: 3300, tbt: 450 },
}

function budgetFor(key: string, desktop: boolean): Budget {
  return desktop ? PUBLISHED : { ...PUBLISHED, ...RATCHET[key] }
}

test.describe('Lighthouse audit', () => {
  // One retry, and only here: the rest of the suite runs with `retries: 0`, because a functional
  // journey that passes on a second attempt is a bug being hidden. A measurement that does is
  // noise being respected. The retry costs a minute on the one profile that breached, so the
  // ceilings above can sit near the app's real performance instead of near its worst sample.
  test.describe.configure({ retries: 1 })

  test('the key routes pass their budgets under simulated mobile conditions', async ({ page, journey }, testInfo) => {
    // Opt-in: four routes land in about a minute per profile once Chrome is up, which belongs in
    // an audit run rather than in every functional journey. `npm run test:browser:audit` turns it
    // on.
    test.skip(!lighthouseAudits(), 'run `npm run test:browser:audit` for the Lighthouse pass')

    // Measured 52-60s for the four routes below plus the discovery navigation. The budget is
    // fifteen times that on purpose: a timeout here would throw away a whole audit run's worth of
    // information, and a slow machine should still finish.
    test.setTimeout(900_000)

    // The product route cannot be hardcoded - the catalog is seeded data, so the slug has to be
    // read from a card. This is the one place the two instruments genuinely combine: Playwright
    // finds the URL, Lighthouse audits it.
    await gotoReady(page, ROUTES.products)
    const { slug, name } = await firstProductSlug(page)

    const routes: AuditTarget[] = [
      { key: 'home', label: 'homepage', pathname: ROUTES.home },
      { key: 'products', label: 'catalog', pathname: ROUTES.products },
      { key: 'product', label: `product detail (${name})`, pathname: ROUTES.product(slug) },
      { key: 'contacts', label: 'contact enquiry', pathname: ROUTES.contacts },
    ]

    const audits = await auditRoutes({
      profile: journey.profile,
      baseUrl: journey.baseUrl,
      routes,
      outDir: path.resolve('test-results', 'lighthouse'),
      // Playwright's own Chromium, so the version the gate audits is the version its journeys run in.
      chromePath: chromium.executablePath(),
      // Written as each route finishes rather than after all four: a route that throws would
      // otherwise take the numbers of the routes before it out of the report with it.
      onAudit: (audit) => testInfo.annotations.push({ type: `lighthouse - ${audit.label}`, description: formatAudit(audit) }),
    })

    // Google's thresholds, softened into a ratchet this build can meet, and asserted with
    // `expect.soft` so one bad route reports all four rather than aborting on the first - the
    // point of this pass is the whole picture.
    const desktop = formFactorFor(journey.profile) === 'desktop'
    for (const audit of audits) {
      const budget = budgetFor(audit.key, desktop)
      expect.soft(audit.metrics.lcp, `${audit.label}: no LCP was measured`).not.toBeNull()
      expect.soft(audit.metrics.lcp!, `${audit.label}: LCP under ${audit.emulation} - budget ${budget.lcp}ms, published good is 2500ms`).toBeLessThanOrEqual(budget.lcp)
      expect.soft(audit.metrics.cls!, `${audit.label}: CLS under ${audit.emulation} - budget ${budget.cls}, published good is 0.1`).toBeLessThanOrEqual(budget.cls)
      expect.soft(audit.metrics.tbt!, `${audit.label}: TBT under ${audit.emulation} - budget ${budget.tbt}ms, published good is 200ms`).toBeLessThanOrEqual(budget.tbt)
    }

    // Printed on a green run too, which the assertion messages above are not: a passing audit must
    // still show how far the route is from the published number, or the ratchet quietly becomes the
    // standard and the gap stops being anyone's problem.
    if (!desktop) {
      const widened = routes
        .filter((route) => RATCHET[route.key])
        .map((route) => {
          const parts = Object.entries(RATCHET[route.key]!) as [keyof Budget, number][]
          return `${route.key} ${parts.map(([metric, ceiling]) => `${metric.toUpperCase()} ${ceiling} vs ${PUBLISHED[metric]}`).join(', ')}`
        })
      testInfo.annotations.push({
        type: 'budget (ratchet)',
        description:
          `held today instead of published good: ${widened.join(' | ')} - ` +
          'the published figures remain the target, and these only move down. See docs/browser-testing.md §10.',
      })
    }
  })
})
