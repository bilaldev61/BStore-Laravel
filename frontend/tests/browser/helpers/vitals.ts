import { mkdir, writeFile } from 'node:fs/promises'
import path from 'node:path'
import type { Page } from '@playwright/test'

/**
 * A local Web Vitals collector.
 *
 * It exists because nothing else in the stack measures the journey that actually ran: these
 * numbers come from the same document the interactions happened in, on the machine doing the
 * work. That makes it the right tripwire for a regression a commit just introduced, and the
 * wrong number to quote as a visitor's experience - which is why helpers/audit.ts runs the same
 * routes under simulated slow-4G and a 4x CPU slowdown, and why both are reported.
 *
 * Only page-load metrics are collected, and they accumulate per document: a `page.goto` resets
 * the total and a soft navigation keeps adding to it, so a multi-route test reports the last
 * document's figure rather than the whole session's.
 */

export type VitalsSnapshot = {
  /** Largest Contentful Paint, ms from navigationStart. */
  lcp: number | null
  /** Interaction to Next Paint, ms - the worst duration observed in this document. */
  inp: number | null
  /** Cumulative Layout Shift, unitless score. */
  cls: number
  /** First Contentful Paint, ms. */
  fcp: number | null
  /** Time To First Byte, ms from navigationStart. */
  ttfb: number | null
  /** Interactions seen, so a thin journey cannot masquerade as a good INP. */
  interactions: number
  /** The elements that moved, biggest shift first - a CLS number without a name is not actionable. */
  clsShifts: { value: number; moved: string }[]
}

declare global {
  interface Window {
    __bstoreVitals?: VitalsSnapshot
  }
}

/** TypeScript's lib.dom has no LayoutShiftMetric yet; these are the fields the spec defines. */
type LayoutShiftEntry = PerformanceEntry & {
  hadRecentInput: boolean
  value: number
  sources?: { node?: Node | null }[]
}

/**
 * Passed to `context.addInitScript`, which serialises the function - so it must not
 * close over anything from this module.
 */
export function installVitalCollector(): void {
  const vitals: VitalsSnapshot = { lcp: null, inp: null, cls: 0, fcp: null, ttfb: null, interactions: 0, clsShifts: [] }
  window.__bstoreVitals = vitals

  // Kept inside the installer for the same reason as everything else here: the function is
  // serialised into the page, so it can only use what it declares.
  const describe = (node?: Node | null): string => {
    if (!(node instanceof Element)) return 'an unknown node'
    const tag = node.tagName.toLowerCase()
    const classes = node.classList.length ? `.${Array.from(node.classList).slice(0, 2).join('.')}` : ''
    const text = (node.getAttribute('aria-label') ?? node.textContent ?? '').replace(/\s+/g, ' ').trim().slice(0, 32)
    return `${tag}${classes}${text ? ` "${text}"` : ''}`
  }

  const observe = (type: string, callback: PerformanceObserverCallback, extra: Record<string, unknown> = {}) => {
    try {
      new PerformanceObserver(callback).observe({ type, buffered: true, ...extra } as PerformanceObserverInit)
    } catch {
      // Chromium without the entry type (or an old build) simply leaves that metric null.
    }
  }

  observe('largest-contentful-paint', (entries) => {
    const last = entries.getEntries().at(-1)
    if (last) vitals.lcp = Math.round(last.startTime)
  })

  observe('layout-shift', (entries) => {
    for (const entry of entries.getEntries() as LayoutShiftEntry[]) {
      // "recent input" shifts are excluded by the CWV definition itself.
      if (entry.hadRecentInput) continue
      vitals.cls += entry.value
      const moved = entry.sources?.[0] ? describe(entry.sources[0].node) : 'unattributed shift'
      vitals.clsShifts.push({ value: Number(entry.value.toFixed(4)), moved })
      vitals.clsShifts.sort((a, b) => b.value - a.value)
      vitals.clsShifts.splice(4)
    }
    vitals.cls = Number(vitals.cls.toFixed(4))
  })

  observe(
    'event',
    (entries) => {
      for (const entry of entries.getEntries()) {
        vitals.interactions += 1
        if (vitals.inp === null || entry.duration > vitals.inp) vitals.inp = Math.round(entry.duration)
      }
    },
    // Below 40ms Chromium does not report the event at all, so the threshold is not ours to lower.
    { durationThreshold: 40 },
  )

  observe('paint', (entries) => {
    for (const entry of entries.getEntries()) {
      if (entry.name === 'first-contentful-paint') vitals.fcp = Math.round(entry.startTime)
    }
  })

  // The navigation entry exists once the response has started, so TTFB is available
  // without an observer.
  const readNavigation = () => {
    const nav = performance.getEntriesByType('navigation')[0] as PerformanceResourceTiming | undefined
    if (nav && nav.responseStart > 0) vitals.ttfb = Math.round(nav.responseStart)
  }
  if (document.readyState === 'complete') readNavigation()
  else window.addEventListener('load', readNavigation, { once: true })
}

export async function readVitals(page: Page): Promise<VitalsSnapshot | null> {
  try {
    return await page.evaluate(() => (window.__bstoreVitals ? { ...window.__bstoreVitals } : null))
  } catch {
    // The tab may already be gone after a failed step; the absence of numbers is not a failure.
    return null
  }
}

/**
 * "Good / needs improvement / poor" cut-offs published by web-vitals.info. They are
 * fixed thresholds, not project opinions, so they are inlined instead of configurable.
 */
const GRADES: Record<keyof Omit<VitalsSnapshot, 'cls' | 'interactions' | 'clsShifts'>, [number, number]> = {
  lcp: [2500, 4000],
  inp: [200, 500],
  fcp: [1800, 3000],
  ttfb: [800, 1800],
}

function gradeMs(value: number | null, key: keyof typeof GRADES): string {
  if (value === null) return 'n/a'
  const [good, poor] = GRADES[key]
  return value <= good ? 'good' : value <= poor ? 'needs-improvement' : 'poor'
}

function gradeCls(value: number): string {
  return value <= 0.1 ? 'good' : value <= 0.25 ? 'needs-improvement' : 'poor'
}

const ms = (value: number | null) => (value === null ? 'n/a' : `${value}ms`)

export function formatVitals(vitals: VitalsSnapshot): string {
  return (
    `LCP ${ms(vitals.lcp)} (${gradeMs(vitals.lcp, 'lcp')}) · ` +
    `INP ${ms(vitals.inp)} (${gradeMs(vitals.inp, 'inp')}) · ` +
    `CLS ${vitals.cls.toFixed(3)} (${gradeCls(vitals.cls)}) · ` +
    `FCP ${ms(vitals.fcp)} (${gradeMs(vitals.fcp, 'fcp')}) · ` +
    `TTFB ${ms(vitals.ttfb)} (${gradeMs(vitals.ttfb, 'ttfb')}) · ` +
    `${vitals.interactions} interactions`
  )
}

const slugify = (value: string) => value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60)

/**
 * Writes one JSON file per (project, test) so a profile comparison is a diff and not a
 * screenshot. Lives under test-results/, which is git-ignored.
 */
export async function writeVitalsReport(
  outputDir: string,
  projectName: string,
  title: string,
  payload: VitalsSnapshot & { baseUrl: string; target: string },
): Promise<string> {
  const dir = path.join(outputDir, 'vitals')
  await mkdir(dir, { recursive: true })
  const file = path.join(dir, `${slugify(projectName)}--${slugify(title)}.json`)
  await writeFile(file, JSON.stringify(payload, null, 2), 'utf8')
  return file
}
