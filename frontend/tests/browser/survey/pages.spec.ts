import { mkdirSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import type { Page } from '@playwright/test'
import survey from '../../../survey.config.mjs'
import { test, expect } from '../fixture'
import { auditRoutes, formatAudit, type AuditTarget, type RouteAudit } from '../helpers/audit'
import { gotoReady, gotoShell, scrollThrough } from '../helpers/nav'
import { surveyPages, type PageType } from '../helpers/sitemap'
import { isRateLimited } from '../helpers/throttle'
import { attributionLines, formatVitals, readVitals, type VitalsSnapshot } from '../helpers/vitals'
import { lighthouseAudits, surveyTraces } from '../helpers/settings'
import { formatTraceSize, startChromeTrace } from '../helpers/trace'

/**
 * The full-site survey: every page on the list, one at a time, both instruments, one dashboard.
 *
 * `npm run survey:all` runs this file and nothing else. It is deliberately separate from
 * journeys/05-performance.spec.ts, which is the gate: four routes, hard budgets, a ratchet that
 * only turns one way. Forty-nine routes and a wall of red would teach nothing there, and a gate
 * that can be widened cannot be trusted to stay narrow.
 *
 * So this file measures and reports, and asserts only that a measurement exists: a page that never
 * rendered, a Chrome that could not audit, a screenshot that was not taken. Judgement belongs to
 * the dashboard, which colours each number against Google's published targets.
 *
 * Both phases write to the run directory named by `output.results` in survey.config.mjs, at the
 * frontend root (git-ignored):
 *   data/vitals/<device>__<page>.json   one row per page per device, from the journey below
 *   data/audit/<device>__<page>.json    one row per page per device, from Lighthouse
 *   reports/<device>-<page>.html        Lighthouse's own report, linked from the dashboard
 *   shots/<device>__<page>.jpg          the thumbnail
 *   traces/<device>__<page>.json        a Chrome performance trace, only where the journey breached
 * `scripts/survey.mjs` joins them into `dashboard.html` and `survey-results.json` beside them.
 *
 * Lighthouse stays the load diagnosis: it throttles the network and the CPU, which a journey on this
 * machine cannot. The journey and its trace answer the question Lighthouse does not - what happened
 * after the page was up, and what the browser was busy with when the layout moved.
 */

/** Frontend root, so the output paths do not depend on where the process was started from. */
const FRONTEND = path.resolve(import.meta.dirname, '..', '..', '..')
// Not inside `test-results/`, even though that is where Playwright normally puts things: Playwright
// wipes its output directory at the start of *every* run, so a journey test launched after a
// forty-minute survey would delete the survey it is not about. The census outlives the next test
// only if it is written somewhere the next test does not own.
const SURVEY_DIR = path.join(FRONTEND, String(survey.output.results))
const VITALS_DIR = path.join(SURVEY_DIR, 'data', 'vitals')
const AUDIT_DIR = path.join(SURVEY_DIR, 'data', 'audit')
const SHOT_DIR = path.join(SURVEY_DIR, 'shots')
const REPORT_DIR = path.join(SURVEY_DIR, 'reports')
const TRACE_DIR = path.join(SURVEY_DIR, 'traces')

/** Read at collection time: Playwright needs the test list before anything can be awaited. */
const PAGES = surveyPages()

// Created here rather than by the wrapper, so `npx playwright test --config=playwright.survey.config.ts`
// on its own still has somewhere to write. `mkdir -p` semantics: existing rows survive.
for (const dir of [VITALS_DIR, AUDIT_DIR, SHOT_DIR, TRACE_DIR]) mkdirSync(dir, { recursive: true })

/** How much of the page a thumbnail shows, and how hard it is compressed. */
const THUMB_HEIGHT = Number(survey.journey.thumb.height)
const THUMB_QUALITY = Number(survey.journey.thumb.quality)

/**
 * A trace is recorded for every journey and kept only where the journey was bad: Google's "good"
 * boundary for INP and CLS, the same two bands the dashboard colours against. The decision has to be
 * made after the numbers exist, and the reason it is made at all is size - measured on this machine, a
 * journey trace is about 5.5 MB of JSON (roughly 0.4 MB over the wire, since Chrome gzip's the stream),
 * so a census that kept all 147 would spend most of its disk on files nobody asked for.
 *
 * `${prefix}_SURVEY_TRACE=all` keeps every one anyway, and `=0` does not record them at all.
 */
const TRACE_INP_MS = Number(survey.trace.inpMs)
const TRACE_CLS = Number(survey.trace.cls)
const TRACE_MODE = surveyTraces()

/** The page types that carry the catalog grid, and so can be waited on for cards. */
const GRID_TYPES = new Set(survey.journey.ready.gridTypes as string[])
const READY_TIMEOUT_MS = Number(survey.journey.ready.idleTimeoutMs)
const SETTLE_MS = Number(survey.journey.settleMs)
const TOP_SETTLE_MS = Number(survey.journey.topSettleMs)
const SCROLL_STEPS = Number(survey.journey.scrollSteps)
const CLS_GOOD_CEILING = Number(survey.thresholds.cls[0])
/** The one interaction INP is measured from, and what the report calls it. */
const CLICK = survey.journey.click
const VITALS_GLOBAL = String(survey.collector.globalName)

/** Same sanitising audit.ts uses for report names, so a page maps to one obvious stem. */
const stemOf = (pathname: string) => pathname.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'root'

const write = (file: string, payload: unknown) => writeFileSync(file, JSON.stringify(payload, null, 2), 'utf8')

/**
 * Gives the document a moment after the last interaction.
 *
 * Layout-shift and event entries are delivered asynchronously, so a read taken in the same frame as
 * the click misses the shift the click caused - which is precisely the class of regression a
 * post-scroll CLS number exists to catch.
 */
async function settle(page: Page, ms = SETTLE_MS): Promise<void> {
  await page.waitForTimeout(ms)
}

async function waitForIdle(page: Page): Promise<string | null> {
  try {
    await page.waitForLoadState('networkidle', { timeout: READY_TIMEOUT_MS })
    return null
  } catch {
    // A page that keeps a socket or an animation open is still a page worth measuring; the note
    // keeps the row honest about what "ready" meant for it.
    return `never went idle within ${Math.round(READY_TIMEOUT_MS / 1000)}s - late requests may not be in these numbers`
  }
}

type VitalsRow = {
  device: string
  pathname: string
  type: PageType
  label: string
  url: string
  /** The page's own heading, when it has one - a slug is not a name. */
  title: string | null
  viewport: { width: number; height: number }
  vitals: VitalsSnapshot
  /** The biggest single thing that moved, named. `clsShifts` is already sorted by size. */
  moved: string | null
  scrolledTo: number
  clicked: boolean
  thumb: string
  /** `traces/<device>__<page>.json`, relative to survey-results, when the journey breached. */
  trace: string | null
  /** Bytes written. 0 whenever `trace` is null. */
  traceBytes: number
  /** Bytes Chrome produced even when the file was thrown away - what discarding a trace cost. */
  traceCaptured: number
  /** Bytes read off the CDP stream, i.e. the trace gzip'd - the part that costs time. */
  traceWire: number
  notes: string[]
  measuredAt: string
}

test.describe('Survey phase 1 - the vitals journey on every surveyed page', () => {
  for (const item of PAGES) {
    test(`vitals ${item.pathname}`, async ({ page, journey }, testInfo) => {
      const url = `${journey.baseUrl}${item.pathname}`
      const notes: string[] = []
      const stem = stemOf(item.pathname)

      // Tracing opens before the navigation and closes after the last read, so one file covers
      // everything the numbers below describe. A test that throws leaves the recording un-stopped;
      // the CDP session dies with the context, so nothing leaks into the next page.
      const trace = TRACE_MODE === 'off' ? null : await startChromeTrace(page)

      // Only the page types that carry the catalog grid can be waited on for cards. Every other page
      // gets the shell plus a network settle: waiting for cards that never exist would burn 30 seconds
      // and then throw.
      if (GRID_TYPES.has(item.type)) {
        await gotoReady(page, item.pathname)
      } else {
        await gotoShell(page, item.pathname)
        const idle = await waitForIdle(page)
        if (idle) notes.push(idle)
      }

      await scrollThrough(page, SCROLL_STEPS)

      // One generic click, for INP. What it is belongs to the site, not to this file: the role and name
      // pattern come from `journey.click` and the report calls it `brand.click`. On BStore that is the
      // theme toggle (repaints the shell, writes localStorage, navigates nowhere); a different site
      // picks a different control and pays a different cost, and the config comment is where that has
      // to be written down. It is not a shopper's action on any site, and the dashboard says so.
      const target = page
        .getByRole(CLICK.role as Parameters<Page['getByRole']>[0], { name: new RegExp(String(CLICK.namePattern), String(CLICK.flags)) })
        .first()
      await expect(target, `${url} has no ${survey.brand.click} - the page did not render its controls`).toBeVisible()
      await target.click()
      await settle(page)

      const vitals = await readVitals(page)
      expect(vitals, `the collector never installed on ${url} - window.${VITALS_GLOBAL} is missing`).not.toBeNull()

      // A row measured on the limiter notice is not a row about the site. The suite paces
      // itself (helpers/throttle.ts), so this firing means the pacing lost.
      const throttled = await isRateLimited(page)
      expect(throttled, `${url} was served the API rate-limit page, so its vitals describe an error card`).toBe(false)

      const title = await page
        .locator('h1')
        .first()
        .innerText()
        .then((text) => text.replace(/\s+/g, ' ').trim().slice(0, 90))
        .catch(() => null)

      // Back to the top for the thumbnail: a mid-page crop of a product grid says nothing about the
      // page. The scroll is not animated away because a screenshot taken during one captures motion.
      await page.evaluate(() => window.scrollTo(0, 0))
      await settle(page, TOP_SETTLE_MS)

      const { width, height } = journey.profile.use.viewport
      const thumb = `shots/${journey.profile.name}__${stem}.jpg`
      await page.screenshot({
        path: path.join(SHOT_DIR, path.basename(thumb)),
        type: 'jpeg',
        quality: THUMB_QUALITY,
        // `css` so a 3x phone profile does not write a 1170 px wide JPEG into the dashboard.
        scale: 'css',
        clip: { x: 0, y: 0, width, height: Math.min(height, THUMB_HEIGHT) },
      })

      const row: VitalsRow = {
        device: journey.profile.name,
        pathname: item.pathname,
        type: item.type,
        label: item.label,
        url,
        title,
        viewport: { width, height },
        // Re-read after the screenshot so the figure includes every shift the page made.
        vitals: (await readVitals(page)) ?? vitals!,
        moved: vitals!.clsShifts[0]?.moved ?? null,
        scrolledTo: await page.evaluate(() => Math.round(window.scrollY)),
        clicked: true,
        thumb,
        notes,
        trace: null,
        traceBytes: 0,
        traceCaptured: 0,
        traceWire: 0,
        measuredAt: new Date().toISOString(),
      }

      // Only now can the trace be judged: keeping it depends on the numbers the journey produced.
      // A trace that failed to reach the disk is a note on the row, never a failed test.
      if (trace) {
        const breached = (row.vitals.inp ?? 0) > TRACE_INP_MS || row.vitals.cls > TRACE_CLS
        const keep = TRACE_MODE === 'all' || breached
        const outcome = await trace.finish(keep ? path.join(TRACE_DIR, `${row.device}__${stem}.json`) : null)
        row.traceBytes = outcome.bytes
        row.traceCaptured = outcome.captured
        row.traceWire = outcome.wire
        if (outcome.error) notes.push(`trace: ${outcome.error}`)
        if (keep && outcome.bytes) row.trace = `traces/${row.device}__${stem}.json`
      }

      write(path.join(VITALS_DIR, `${row.device}__${stem}.json`), row)
      testInfo.annotations.push({ type: `vitals ${item.pathname} (${row.device})`, description: formatVitals(row.vitals) })
      if (row.moved && row.vitals.cls > CLS_GOOD_CEILING) {
        testInfo.annotations.push({
          type: 'cls-source',
          description: row.vitals.clsShifts.map((s) => `${s.moved} (${s.value}): ${s.why}`).join(' | '),
        })
      }
      for (const line of attributionLines(row.vitals)) {
        testInfo.annotations.push({ type: `cause ${item.pathname} (${row.device})`, description: line })
      }
      console.log(`  [vitals:${row.device}] ${item.pathname.padEnd(34)} ${formatVitals(row.vitals)}`)
      for (const line of attributionLines(row.vitals)) console.log(`      ${line}`)
      if (row.trace) {
        console.log(`      trace kept ${formatTraceSize(row.traceBytes)} (${formatTraceSize(row.traceWire)} read back) -> ${row.trace} (open in Chrome DevTools > Performance)`)
      } else if (row.traceCaptured) {
        console.log(`      trace discarded: ${formatTraceSize(row.traceCaptured)} recorded, ${formatTraceSize(row.traceWire)} read back, INP and CLS inside the budget`)
      }
    })
  }
})

type AuditRow = RouteAudit & { device: string; type: PageType; pathname: string }

test.describe('Survey phase 2 - Lighthouse on every surveyed page', () => {
  test('all pages get a report with the four categories', async ({ journey }, testInfo) => {
    test.skip(!lighthouseAudits(), 'the survey config turns the Lighthouse pass on; nothing else should run it here')

    // Forty-nine routes at roughly fifteen seconds each. The budget is generous on purpose: a
    // timeout here would throw away twenty minutes of measurement, the same reason phase 1 keeps
    // every page in its own test.
    test.setTimeout(3_000_000)

    const targets: AuditTarget[] = PAGES.map((item) => ({ key: item.pathname, label: item.label, pathname: item.pathname }))
    const rows: AuditRow[] = []

    // Persisted inside the callback rather than after the loop: one route that Lighthouse cannot
    // finish must not take the forty-seven numbers before it out of the run.
    const persist = (audit: RouteAudit) => {
      const match = PAGES.find((page) => page.pathname === audit.key)
      const row: AuditRow = { ...audit, device: journey.profile.name, type: match?.type ?? String(survey.pages.fallbackType), pathname: audit.key }
      rows.push(row)
      write(path.join(AUDIT_DIR, `${row.device}__${stemOf(audit.key)}.json`), row)
      testInfo.annotations.push({ type: `lighthouse ${audit.key}`, description: formatAudit(audit) })
      const m = audit.metrics
      console.log(
        `  [lighthouse:${row.device}] ${audit.key.padEnd(34)} perf ${pct(audit.performanceScore)} ` +
          `a11y ${pct(scoreOf(audit, 'accessibility'))} bp ${pct(scoreOf(audit, 'best-practices'))} seo ${pct(scoreOf(audit, 'seo'))} ` +
          `| LCP ${m.lcp}ms CLS ${m.cls} TBT ${m.tbt}ms FCP ${m.fcp}ms SI ${m.speedIndex}ms ` +
          // The count goes on the line so a score of 93 is never mistaken for "almost fine": the
          // names are in the annotation and the dashboard, this says whether there is anything there.
          `| failed checks ${audit.checks.length || 'none'}`,
      )
    }

    let failure: string | null = null
    try {
      await auditRoutes({ profile: journey.profile, baseUrl: journey.baseUrl, routes: targets, outDir: REPORT_DIR, onAudit: persist })
    } catch (error) {
      failure = error instanceof Error ? error.message : String(error)
    }

    console.log(`  [lighthouse:${journey.profile.name}] ${rows.length} of ${targets.length} routes reported`)

    // Soft, so the console line above and every annotation already pushed survive to the report, and
    // a truncated survey cannot be mistaken for a finished one.
    expect.soft(failure, `the Lighthouse pass stopped early: ${failure}`).toBeNull()
    expect.soft(rows.length, `only ${rows.length} of ${targets.length} pages produced a Lighthouse report`).toBe(targets.length)
  })
})

function pct(score: number | null): string {
  return score === null ? ' ? ' : String(Math.round(score * 100)).padStart(3, ' ')
}

function scoreOf(audit: RouteAudit, id: string): number | null {
  return audit.otherScores.find((entry) => entry.label === id)?.score ?? null
}
