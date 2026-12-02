import { test as base, expect } from '@playwright/test'
import path from 'node:path'
import { profileFor, type DeviceProfile } from './devices/profiles'
import { readTarget, resolveBaseUrl, workerCount } from './helpers/settings'
import { formatVitals, installVitalCollector, readVitals, writeVitalsReport } from './helpers/vitals'
import { apiBudget, recordApiCalls, throttle, waitForApiHeadroom } from './helpers/throttle'

/**
 * The one fixture every journey shares.
 *
 * It is `auto`, so the instrumentation exists before the first navigation even when a
 * journey never mentions it: the Web Vitals collector must be installed before any document
 * loads, and the error listener must exist before anything can throw. Both would miss their
 * window if a spec opted in later.
 *
 * Isolation comes for free from Playwright's defaults - each test gets a fresh context,
 * so cookies, localStorage (sm_token, sm_cart_session, the wishlist) and the service
 * worker scope never cross between journeys.
 */

/**
 * Chromium reports an unfinished ResizeObserver loop as an uncaught error and then recovers
 * from it on the next frame, by design. It is a known source of false failures in automated
 * suites, so this one message is excluded. Everything else the app throws still fails.
 */
const BENIGN_PAGE_ERRORS = /ResizeObserver loop (completed with undelivered notifications|limit exceeded)/

export type Journey = {
  profile: DeviceProfile
  baseUrl: string
  /** How much of the backend's 60 requests/minute this test spent, and how much of it was refused. */
  api: { calls: number; throttled: number }
}

type Fixtures = {
  journey: Journey
}

export const test = base.extend<Fixtures>({
  journey: [
    async ({ page, context }, use, testInfo) => {
      const profile = profileFor(testInfo.project.name)
      const baseUrl = resolveBaseUrl()

      await context.addInitScript(installVitalCollector)

      // Playwright does not fail a test when the page throws: an uncaught exception is only
      // an event. So a gallery that dies, or a reducer that blows up in a branch no
      // assertion visits, passes. Collecting and asserting at teardown closes that gap -
      // a suite that is green means the app did not throw, not merely that nothing broke
      // visibly on the four paths the journeys walk.
      const pageErrors: string[] = []
      page.on('pageerror', (error) => {
        if (BENIGN_PAGE_ERRORS.test(error.message)) return
        pageErrors.push(`${error.name}: ${error.message}\n${(error.stack ?? '').trim()}`)
      })

      // The storefront and the throttle share one budget and one client IP, so the run keeps
      // score: a journey that spent 30 of 60 requests per minute is worth knowing about.
      const api = { calls: 0, throttled: 0 }
      page.on('response', (response) => {
        if (!new URL(response.url()).pathname.startsWith('/api/')) return
        api.calls += 1
        if (response.status() === 429) api.throttled += 1
      })
      const recoveries = throttle.recoveries

      // Headroom is checked before the journey as well as after it. Counting only the previous
      // test's spend is what let a whole preview run (33 tests, one IP) tip past 60/minute and
      // lose an autocomplete call to a 429 - helpers/throttle.ts.
      const reserved = await waitForApiHeadroom(apiBudget(workerCount()))
      if (reserved > 0) {
        testInfo.annotations.push({
          type: 'paced',
          description: `waited ${(reserved / 1000).toFixed(1)}s before starting, to keep this test's requests inside the API window`,
        })
      }

      testInfo.annotations.unshift({
        type: 'device',
        description: `${profile.label} · dsf ${profile.use.deviceScaleFactor} · touch ${profile.use.hasTouch ? 'yes' : 'no'} · phone chrome ${profile.phoneLayout ? 'yes' : 'no'}`,
      })

      await use({ profile, baseUrl, api })

      // Teardown must never turn a passing test into a failing one, so every read here
      // is best-effort and the vitals file is advisory.
      try {
        if (throttle.recoveries > recoveries) {
          testInfo.annotations.push({
            type: 'rate-limited',
            description: 'the API throttle (60/min per IP) answered this test; the suite waited one window and reloaded',
          })
        }
        if (api.calls > 0) {
          testInfo.annotations.push({ type: 'api-requests', description: `${api.calls} request(s), ${api.throttled} refused with 429` })
        }

        const vitals = await readVitals(page)
        if (vitals) {
          testInfo.annotations.push({ type: 'web-vitals (this machine, unthrottled)', description: formatVitals(vitals) })
          // Above the 0.1 budget the number is worth naming: which element moved, and by how much.
          if (vitals.cls > 0.1 && vitals.clsShifts.length > 0) {
            testInfo.annotations.push({
              type: 'cls-source',
              description: vitals.clsShifts.map((shift) => `${shift.moved} (${shift.value})`).join(' | '),
            })
          }
          const file = await writeVitalsReport(testInfo.project.outputDir || path.resolve('test-results'), testInfo.project.name, testInfo.title, {
            ...vitals,
            baseUrl,
            target: readTarget(),
          })
          testInfo.annotations.push({ type: 'vitals-report', description: file })
        }
        // Pacing happens between tests rather than in front of the user's browser: the whole
        // run shares one IP and one 60/minute window, and a journey that spent its budget
        // would otherwise fail on a 429 that has nothing to do with the storefront.
        recordApiCalls(api.calls)
        // workerCount() is the number the config was built with, so the split matches. A
        // --workers flag that overrides it makes this budget conservative, never generous.
        const paced = await waitForApiHeadroom(apiBudget(workerCount()))
        if (paced > 0) {
          testInfo.annotations.push({ type: 'paced', description: `waited ${(paced / 1000).toFixed(1)}s after the run to stay inside the API throttle` })
        }
      } catch {
        testInfo.annotations.push({ type: 'web-vitals', description: 'unavailable (the page closed before they could be read)' })
      }

      // Deliberately outside the try/catch above: teardown reads are best-effort, but an
      // uncaught application error is a finding, and swallowing it here would put this
      // assertion back into the blind spot it exists to close.
      expect(
        pageErrors,
        `${pageErrors.length} uncaught browser error(s) during "${testInfo.title}":\n\n${pageErrors.join('\n\n')}`,
      ).toHaveLength(0)
    },
    { auto: true },
  ],
})

export { expect }
