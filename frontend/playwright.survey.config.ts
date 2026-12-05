import { defineConfig } from '@playwright/test'
import { buildConfig } from './tests/browser/config'

/**
 * The full-site survey: `npm run survey:all`.
 *
 * Same production build as the audit gate (`npm run build && npm run preview`, never a reused
 * server), same one-worker rule, and the Lighthouse switch turned on for every page in the sitemap
 * instead of the four routes the gate holds to a budget.
 *
 * `testDir` points at `tests/browser/survey` rather than `tests/browser/journeys`, so this file
 * cannot be reached by an ordinary `npm run test:browser` run and the journeys cannot be reached
 * from here. The survey is a measurement; the journeys are the contract.
 *
 * The reporter is the list and nothing else. The dashboard at
 * `survey-results/dashboard.html` is this run's report - adding a second HTML view of the same
 * rows would be the extra dashboard the brief rules out.
 */
const base = buildConfig('preview', { lighthouse: true })

export default defineConfig({
  ...base,
  testDir: './tests/browser/survey',

  // The factory's 180s belongs to a functional journey. A vitals row is a navigation, a scroll, a
  // click and a screenshot; the Lighthouse phase sets its own much larger timeout in the spec.
  timeout: 300_000,

  reporter: [['list']],

  metadata: { ...base.metadata, suite: 'survey' },
})
