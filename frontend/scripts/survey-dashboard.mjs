/**
 * Renders the survey dashboard: one HTML file, one row per page per device.
 *
 * It reads what `tests/browser/survey/pages.spec.ts` left in `survey-results/` and joins the
 * two instruments on (device, pathname). Nothing is fetched, nothing is installed, nothing is
 * uploaded: the file opens straight off the disk, and the only network access it makes is to the
 * Lighthouse HTML report linked from each row - which is also on the disk.
 *
 * Colours are Google's published cut-offs, not opinions: `good` / `needs improvement` / `poor` for
 * the timings, and Lighthouse's own 90 / 50 bands for the category scores. Anything the run could
 * not measure is printed as `n/a` rather than as a green zero.
 */
import { existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'

/** Thresholds: [good ceiling, poor ceiling]. Above the second one is `poor`. */
const TIMINGS = {
  lcp: [2500, 4000],
  fcp: [1800, 3000],
  tbt: [200, 600],
  si: [3400, 5800],
  inp: [200, 500],
  ttfb: [800, 1800],
  cls: [0.1, 0.25],
}

const CATEGORY_BANDS = [90, 50]

/**
 * How far the same page moves between two runs of the same code.
 *
 * Measured, not assumed: three census runs of this storefront (the two whose logs survived, plus the
 * current one) were joined per page and per device, and the spread of |runA - runB| was sorted. Each
 * pair below is [p75, p95]. A delta inside p75 is what this machine does to itself while nothing has
 * changed; past p95 it is bigger than anything three identical runs produced.
 *
 *   lab LCP   median 153 ms  p75 259  p95 631  max 1644
 *   lab FCP   median  49 ms  p75 142  p95 518  max 2639
 *   lab TBT   median  35 ms  p75  65  p95 157  max  228
 *   lab SI    median  89 ms  p75 252  p95 1019 max 29082
 *   lab CLS   median .017    p75 .078 p95 .196 max .206
 *   perf      median   3 pts p75   7  p95  14  max   22
 *   a11y / bp / seo  0 on all 147 rows across all three runs.
 *
 * The last line is why the failed-check lists need no floor: a check that disappeared is a fact. The
 * journey metrics are `null` because only one run's per-row files survive, so their noise is real but
 * unmeasured - a delta there is labelled rather than coloured.
 */
const NOISE = {
  lcp: [259, 631],
  fcp: [142, 518],
  tbt: [65, 157],
  si: [252, 1019],
  clsLab: [0.078, 0.196],
  perf: [7, 14],
  a11y: [0, 0],
  bp: [0, 0],
  seo: [0, 0],
  inp: null,
  cls: null,
  ttfb: null,
}

/** For these, a smaller number is the better number. Scores are the other way round. */
const LOWER_IS_BETTER = new Set(['lcp', 'fcp', 'tbt', 'si', 'inp', 'ttfb', 'cls', 'clsLab'])
const SCORE_KEYS = new Set(['perf', 'a11y', 'bp', 'seo'])

const METRIC_LABELS = {
  lcp: 'LCP lab',
  fcp: 'FCP',
  tbt: 'TBT',
  si: 'Speed Index',
  clsLab: 'CLS lab',
  cls: 'CLS journey',
  inp: 'INP journey',
  ttfb: 'TTFB journey',
  perf: 'Perf',
  a11y: 'A11y',
  bp: 'BP',
  seo: 'SEO',
}

const grade = (key, value) => {
  if (value === null || value === undefined) return 'na'
  const [good, poor] = TIMINGS[key]
  return value <= good ? 'good' : value <= poor ? 'warn' : 'bad'
}

const scoreGrade = (value) => {
  if (value === null || value === undefined) return 'na'
  return value >= CATEGORY_BANDS[0] ? 'good' : value >= CATEGORY_BANDS[1] ? 'warn' : 'bad'
}

/**
 * How badly this row failed, as one sortable number.
 *
 * A `poor` metric counts twice because that is the band Google calls out to real users in the
 * CrUX field data, and a category score counts once because a red SEO score is a checklist, not a
 * visitor leaving. The point of the number is only ever to order a table, and it is shown in the
 * table so the ordering is never a black box.
 */
function riskOf(row) {
  let risk = 0
  const add = (g) => {
    risk += g === 'bad' ? 2 : g === 'warn' ? 1 : 0
  }
  for (const key of ['lcp', 'fcp', 'tbt', 'si', 'inp', 'ttfb']) add(grade(key, row[key]))
  // Both CLS figures are graded on the same scale: the lab one from Lighthouse, the journey one
  // from the scroll-and-click pass. A page can fail one and pass the other, and that split is the
  // most useful thing on this dashboard.
  add(grade('cls', row.cls))
  add(grade('cls', row.clsLab))
  for (const key of ['perf', 'a11y', 'bp', 'seo']) add(scoreGrade(row[key]))
  return risk
}

/**
 * Joins the two instruments into one flat row per page per device.
 *
 * `raw` adds the untouched journey and Lighthouse objects to each row. The dashboard does not need
 * them - it needs one field per cell - and embedding them would double the HTML file, so only
 * `survey-results.json` asks for them: a reader that is a program wants the whole attribution and
 * every priced audit finding, not the top three.
 */
function readRows(root, { raw = false } = {}) {
  const dir = (sub) => path.join(root, 'data', sub)
  const load = (sub) => {
    if (!existsSync(dir(sub))) return []
    return readdirSync(dir(sub))
      .filter((file) => file.endsWith('.json'))
      .map((file) => JSON.parse(readFileSync(path.join(dir(sub), file), 'utf8')))
  }

  const audits = new Map(load('audit').map((row) => [`${row.device}__${row.pathname}`, row]))
  const vitals = new Map(load('vitals').map((row) => [`${row.device}__${row.pathname}`, row]))
  const keys = [...new Set([...audits.keys(), ...vitals.keys()])]

  return keys.map((key) => {
    const audit = audits.get(key)
    const local = vitals.get(key)
    const v = local?.vitals ?? {}
    const score = (id) => {
      const found = audit?.otherScores?.find((entry) => entry.label === id)
      return found?.score == null ? null : Math.round(found.score * 100)
    }
    // The biggest mover is the one the row has to name: `clsShifts` is sorted by size in the page.
    const shift = (v.clsShifts ?? [])[0] ?? null
    const worst = v.worstEvent ?? null
    const frame = (v.longFrames ?? [])[0] ?? null

    const row = {
      device: (audit ?? local).device,
      pathname: (audit ?? local).pathname,
      type: (audit ?? local).type ?? 'static',
      title: local?.title ?? null,
      url: (audit ?? local).url ?? local?.url ?? '',
      perf: audit?.performanceScore == null ? null : Math.round(audit.performanceScore * 100),
      a11y: score('accessibility'),
      bp: score('best-practices'),
      seo: score('seo'),
      lcp: audit?.metrics?.lcp ?? null,
      fcp: audit?.metrics?.fcp ?? null,
      tbt: audit?.metrics?.tbt ?? null,
      si: audit?.metrics?.speedIndex ?? null,
      clsLab: audit?.metrics?.cls ?? null,
      inp: v.inp ?? null,
      cls: v.cls ?? null,
      ttfb: v.ttfb ?? null,
      interactions: v.interactions ?? 0,
      /** The Event Timing floor this row was collected with. Absent on rows written before the field
       * existed, which were collected at 40 - the note has to say the floor that was in force, not the
       * one in the code today, or a baseline cell reads as if it had been measured at 16. */
      inpFloor: v.inpFloor ?? 40,
      /** Whether the journey's one deliberate click actually happened. True on all 147 baseline rows. */
      clicked: local?.clicked ?? null,
      moved: local?.moved ?? null,
      emulation: audit?.emulation ?? null,
      // Relative to the dashboard file, which sits beside `reports/` and `shots/`.
      report: audit?.reportPath ? path.relative(root, audit.reportPath).split(path.sep).join('/') : null,
      thumb: local?.thumb && existsSync(path.join(root, local.thumb)) ? local.thumb : null,
      // --- attribution, measured during the journey and collected by helpers/vitals.ts ---
      clsAt: shift?.at ?? null,
      clsY: shift?.y ?? null,
      clsStage: shift?.stage ?? null,
      clsWhen: shift?.when ?? null,
      clsPhase: shift?.phase ?? null,
      clsCause: shift?.cause ?? null,
      clsWhy: shift?.why ?? null,
      clsGap: shift?.gap ?? null,
      clsNear: shift?.near ?? null,
      clsMovedBy: shift?.delta?.top ?? null,
      inpEvent: worst ? `${worst.kind} on ${worst.target}` : null,
      inpDelay: worst?.delay ?? null,
      inpProcessing: worst?.processing ?? null,
      inpPresentation: worst?.presentation ?? null,
      inpCause: worst?.causedBy ?? null,
      inpFrameMs: worst?.frameMs ?? null,
      worstFrameMs: frame?.duration ?? null,
      worstFrameScript: frame?.scripts?.[0] ? describeScript(frame.scripts[0]) : null,
      // --- the Chrome performance trace, kept only where the journey breached ---
      trace: local?.trace && existsSync(path.join(root, local.trace)) ? local.trace : null,
      traceBytes: local?.traceBytes ?? 0,
      traceCaptured: local?.traceCaptured ?? 0,
      traceWire: local?.traceWire ?? 0,
      notes: [...(local?.notes ?? []), ...(audit ? [] : ['no Lighthouse report for this page'])],
      fixes: (audit?.findings ?? [])
        .slice(0, 3)
        .map((f) => ({ id: f.id, title: f.title, text: f.saving, ms: f.ms ?? 0, kb: f.kb ?? 0 })),
      // The failing accessibility / best-practice / SEO audits. `checkIds` is the join key for the
      // comparison, because a title is prose and a category-qualified id is a thing that can be
      // counted as gone. A row whose audit JSON predates the field gets [] and `checksAged: true`, so
      // "no failures" is never claimed about data that never recorded any.
      checks: (audit?.checks ?? []).map((c) => ({ ...c, key: `${c.category}|${c.id}` })),
      checkIds: (audit?.checks ?? []).map((c) => `${c.category}|${c.id}`),
      checkCount: (audit?.checks ?? []).length,
      checksAged: audit ? !Array.isArray(audit.checks) : false,
      // Filled in by `compareRuns` when a pinned baseline is present.
      deltaMoves: null,
      deltaImproved: null,
    }
    if (raw) {
      row.journey = local ?? null
      row.lighthouse = audit ?? null
    }
    // A null INP has three causes that mean different things: the click never happened, the click
    // happened but answered faster than Event Timing can report, or an interaction was seen and then
    // dropped. Printing `n/a` for all of them is how a measurement gap gets read as a fast page, so the
    // row says which one it is. `clicked` is stored by the journey spec and is true on every baseline
    // row - the toggle was pressed, the entry simply never crossed the floor.
    row.inpNote =
      row.inp !== null
        ? null
        : row.clicked === false
          ? 'no click registered - the theme toggle was never pressed on this page'
          : row.interactions === 0
            ? `the click finished under the ${row.inpFloor} ms Event Timing floor, so no entry was delivered${
                row.inpFloor > 16 ? ' (16 ms is what the spec lets Chromium report, and a re-run uses it)' : ''
              }`
            : `${row.interactions} interaction(s) reported, none with a duration at or above the ${row.inpFloor} ms floor`
    row.emulationLabel = emulationLabel(row)
    row.risk = riskOf(row)
    return row
  })
}

/**
 * The Lighthouse throttling preset, phrased the way the question is asked: which viewport was used,
 * which emulation was applied to it, what the network and CPU were held at.
 *
 * `helpers/audit.ts` stores it the other way round (`mobile · 820x1180 @2x · simulate ...`) because the
 * machine record is grouped by preset. That order reads as an error on the tablet rows - a tablet page
 * labelled `mobile` - so the label is rebuilt from the device here, and the stored string is left
 * untouched for anything that consumes the JSON. The tablet really was run through Lighthouse's mobile
 * preset, which is the whole reason the number is not comparable to the mobile column.
 */
function emulationLabel(row) {
  const parts = String(row.emulation ?? '').split(' · ')
  if (parts.length < 2) return row.emulation ?? null
  const [, dims, throttle] = parts
  const preset = row.device === 'tablet' ? ', mobile emulation' : ''
  return `${row.device} viewport${preset}: ${dims}${throttle ? ` · ${throttle}` : ''}`
}

/** `handleToggle() in index-4f2a.js`, from a LoAF script entry. */
function describeScript(script) {
  if (!script) return null
  const where = script.url && script.url !== 'unnamed' ? script.url : ''
  if (script.fn && script.fn !== 'anonymous') return `${script.fn}() in ${where || script.invoker}${script.ms ? ` (${script.ms} ms)` : ''}`
  return `${script.invoker}${where ? ` (${where})` : ''}${script.ms ? ` - ${script.ms} ms` : ''}`
}

function fmtBytes(bytes) {
  if (!bytes) return '0 B'
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

const PHASE_LABELS = {
  image: 'an image finished loading and pushed the layout',
  font: 'a webfont applied and reflowed text',
  content: 'content was inserted with no space reserved',
  scroll: 'content arrived late while scrolling',
  interaction: 'the layout changed right after an interaction',
  loading: 'the page was still loading its own layout',
  unknown: 'nothing measurable happened before it',
}

/**
 * Groups the journey's own explanations, so "the footer moves on 45 of 49 tablet pages" is a line on
 * the page rather than something a reader has to discover by sorting a 147-row table.
 *
 * Counted over breaches only: a page at CLS 0.002 has a `clsShifts[0]` too, and folding it in would
 * make the busiest cause a lie about pages nobody needs to fix.
 */
function summariseCauses(rows) {
  const causes = new Map()
  for (const row of rows) {
    if (!(row.cls > 0.1) || !row.clsPhase) continue
    const entry = causes.get(row.clsPhase) ?? {
      phase: row.clsPhase,
      means: PHASE_LABELS[row.clsPhase] ?? row.clsPhase,
      rows: 0,
      pages: new Set(),
      worst: null,
      example: null,
    }
    entry.rows += 1
    entry.pages.add(row.pathname)
    if (entry.worst === null || row.cls > entry.worst) {
      entry.worst = row.cls
      entry.example = `${row.device} ${row.pathname} - ${row.moved ?? 'unnamed element'}: ${row.clsWhy ?? ''}`
    }
    causes.set(row.clsPhase, entry)
  }
  return [...causes.values()]
    .map((entry) => ({ phase: entry.phase, means: entry.means, rows: entry.rows, pages: entry.pages.size, worst: entry.worst, example: entry.example }))
    .sort((a, b) => b.pages - a.pages || b.rows - a.rows)
}

/** Same idea for INP: which script the Long Animation Frames keep blaming. */
function summariseFrames(rows) {
  const frames = new Map()
  for (const row of rows) {
    if (!(row.inp > 200) || !row.inpCause) continue
    const entry = frames.get(row.inpCause) ?? { cause: row.inpCause, rows: 0, pages: new Set(), worstInp: null, example: null }
    entry.rows += 1
    entry.pages.add(row.pathname)
    if (entry.worstInp === null || row.inp > entry.worstInp) {
      entry.worstInp = row.inp
      entry.example = `${row.device} ${row.pathname} - INP ${row.inp} ms (${row.inpEvent ?? 'unknown event'})`
    }
    frames.set(row.inpCause, entry)
  }
  return [...frames.values()]
    .map((entry) => ({ cause: entry.cause, rows: entry.rows, pages: entry.pages.size, worstInp: entry.worstInp, example: entry.example }))
    .sort((a, b) => b.pages - a.pages || b.rows - a.rows)
}

/** `render-blocking-resources` on 49 of 49 pages is a project task; on 3 pages it is trivia. */
function summariseFixes(rows, pageTotal) {
  const fixes = new Map()
  for (const row of rows) {
    const seen = new Set()
    for (const fix of row.fixes) {
      if (seen.has(fix.id)) continue
      seen.add(fix.id)
      const entry = fixes.get(fix.id) ?? { id: fix.id, title: fix.title, rows: 0, pages: new Set(), ms: 0, kb: 0 }
      entry.rows += 1
      // Count the page, not the page × device: a `--all` run has three rows for `/products/a7-iv`
      // and the sentence has to read "49 of 49 pages", which is the unit a fix gets scheduled in.
      // `rows` is kept beside it so the average below can be seen to be per report, not per page.
      entry.pages.add(row.pathname)
      entry.ms += fix.ms
      entry.kb += fix.kb
      fixes.set(fix.id, entry)
    }
  }
  return [...fixes.values()]
    .map((entry) => ({
      id: entry.id,
      title: entry.title,
      rows: entry.rows,
      // Distinct pages, so a `--all` run reports "49 of 49" and not "147 of 147".
      pages: entry.pages.size,
      pageTotal,
      ms: Math.round(entry.ms / Math.max(1, entry.rows)),
      kb: Math.round(entry.kb / Math.max(1, entry.rows)),
    }))
    .sort((a, b) => b.pages - a.pages || b.ms - a.ms)
}

/** Same idea for the checks that have no price tag: which audit, on how many pages. */
function summariseChecks(rows, pageTotal) {
  const checks = new Map()
  for (const row of rows) {
    // A row whose Lighthouse data predates the `checks` field carries [] because nothing was recorded,
    // not because nothing failed. Counting it as a pass would be a invented green.
    if (row.checksAged) continue
    const seen = new Set()
    for (const check of row.checks) {
      if (seen.has(check.key)) continue
      seen.add(check.key)
      const entry = checks.get(check.key) ?? {
        key: check.key,
        category: check.category,
        id: check.id,
        title: check.title,
        rows: 0,
        pages: new Set(),
        elements: [],
        worst: null,
        displayValue: check.displayValue || '',
      }
      entry.rows += 1
      entry.pages.add(row.pathname)
      if (!entry.elements.length && check.elements.length) entry.elements = check.elements.slice(0, 3)
      if (entry.worst === null || check.score < entry.worst) entry.worst = check.score
      checks.set(check.key, entry)
    }
  }
  return [...checks.values()]
    .map((entry) => ({ ...entry, pages: entry.pages.size, pageTotal }))
    .sort((a, b) => b.pages - a.pages || String(a.category).localeCompare(String(b.category)) || String(a.id).localeCompare(String(b.id)))
}

/**
 * One number against the same number from the pinned baseline, with the noise said out loud.
 *
 * A raw delta is not a finding: measured on this machine, the lab CLS of one unchanged page moved by
 * 0.196 between runs, and 50 of 441 same-code comparisons changed Google band. So every delta carries
 * how sure the tool is - `noise` (inside the measured p75), `possible`, `signal` (past the p95) - or
 * `unknown` where the noise was never measured, which is every journey number.
 */
function deltaOf(key, now, before) {
  if (typeof now !== 'number' || typeof before !== 'number') return null
  const round = (value) => (Math.abs(value) < 1 ? Number(value.toFixed(4)) : Math.round(value))
  const diff = round(now - before)
  const band = NOISE[key]
  if (diff === 0) return { key, from: round(before), to: round(now), diff: 0, dir: 'same', level: 'same', band: null }
  const spread = Math.abs(diff)
  let level
  if (!band) level = 'unknown'
  else if (spread > band[1]) level = 'signal'
  else if (spread > band[0]) level = 'possible'
  else level = 'noise'
  const better = LOWER_IS_BETTER.has(key) ? diff < 0 : diff > 0
  // `clsLab` and `cls` share the CLS scale; the timing keys are their own.
  const scale = key === 'clsLab' ? 'cls' : key
  const bandOf = (value) => (SCORE_KEYS.has(key) ? scoreGrade(value) : grade(scale, value))
  const beforeBand = bandOf(before)
  const afterBand = bandOf(now)
  return {
    key,
    from: round(before),
    to: round(now),
    diff,
    dir: better ? 'improved' : 'regressed',
    level,
    band: beforeBand !== afterBand ? `${beforeBand}->${afterBand}` : null,
  }
}

/** The metrics worth comparing, in the order the comparison table shows them. */
const COMPARE_KEYS = ['lcp', 'clsLab', 'cls', 'inp', 'ttfb', 'perf', 'a11y', 'bp', 'seo']

/**
 * Joins the current run to the pinned baseline and produces both halves of the answer: per-row
 * deltas for the table, and the per-metric / per-check roll-ups for the summary.
 *
 * Pages that only one side has are listed rather than dropped. That is not trivia - the sitemap step
 * was added precisely so a new route shows up here, so "3 pages appear in this run only" is the
 * report saying the census found them.
 */
function compareRuns(baselineRows, rows, meta) {
  const byKey = new Map(baselineRows.map((row) => [`${row.device}|${row.pathname}`, row]))
  const currentKeys = new Set(rows.map((row) => `${row.device}|${row.pathname}`))
  const matched = []

  for (const row of rows) {
    const before = byKey.get(`${row.device}|${row.pathname}`)
    if (!before) {
      row.baseline = null
      continue
    }
    const d = {}
    for (const key of COMPARE_KEYS) d[key] = deltaOf(key, row[key], before[key])
    row.baseline = d
    // A sortable "did anything actually move" number: deltas inside the measured noise of unchanged
    // code are not progress, so they do not count here.
    row.deltaMoves = Object.values(d).filter((x) => x && x.dir !== 'same' && x.level !== 'noise').length
    row.deltaImproved = Object.values(d).filter((x) => x && x.dir === 'improved' && x.level !== 'noise').length
    row.checksAdded = row.checkIds.filter((id) => !before.checkIds.includes(id))
    row.checksRemoved = before.checkIds.filter((id) => !row.checkIds.includes(id))
    matched.push(row)
  }

  const metrics = COMPARE_KEYS.map((key) => {
    const list = matched.map((row) => row.baseline?.[key]).filter(Boolean)
    const count = (test) => list.filter(test).length
    const moved = list.filter((d) => d.dir !== 'same' && d.level !== 'noise')
    const worst = [...list]
      .filter((d) => d.dir === 'regressed')
      .sort((a, b) => Math.abs(b.diff) - Math.abs(a.diff))[0]
    const best = [...list]
      .filter((d) => d.dir === 'improved')
      .sort((a, b) => Math.abs(b.diff) - Math.abs(a.diff))[0]
    return {
      key,
      label: METRIC_LABELS[key],
      rows: list.length,
      improved: count((d) => d.dir === 'improved'),
      regressed: count((d) => d.dir === 'regressed'),
      same: count((d) => d.dir === 'same'),
      withinNoise: count((d) => d.level === 'noise' && d.dir !== 'same'),
      signal: count((d) => d.level === 'signal'),
      possible: count((d) => d.level === 'possible'),
      unmeasured: count((d) => d.level === 'unknown'),
      bandFlips: count((d) => d.band),
      // The largest real move either way, so the headline can name a page instead of a count.
      best: best ? { device: matched.find((r) => r.baseline?.[key] === best)?.device, pathname: matched.find((r) => r.baseline?.[key] === best)?.pathname, from: best.from, to: best.to } : null,
      worst: worst ? { device: matched.find((r) => r.baseline?.[key] === worst)?.device, pathname: matched.find((r) => r.baseline?.[key] === worst)?.pathname, from: worst.from, to: worst.to } : null,
      floor: NOISE[key],
      moved: moved.length,
    }
  })

  // Checks are compared by the page set, which is the unit a fix is scheduled in.
  const pagesOf = (rowList, key) => new Set(rowList.flatMap((row) => (row.checkIds?.includes(key) ? [row.pathname] : [])))
  const allKeys = [...new Set([...rows.flatMap((r) => r.checkIds), ...baselineRows.flatMap((r) => r.checkIds)])]
  const titleOf = new Map([...rows, ...baselineRows].flatMap((row) => row.checks.map((c) => [c.key, c])))
  const checks = allKeys
    .map((key) => {
      const before = pagesOf(baselineRows, key).size
      const after = pagesOf(rows, key).size
      return {
        key,
        category: key.split('|')[0],
        id: key.split('|')[1],
        title: titleOf.get(key)?.title ?? key,
        before,
        after,
        status: before && !after ? 'gone' : !before && after ? 'new' : before === after ? 'same' : after < before ? 'fewer' : 'more',
      }
    })
    .sort((a, b) => b.before - a.before || b.after - a.after || a.id.localeCompare(b.id))

  const aged = rows.filter((row) => row.checksAged).length
  const baselineAged = baselineRows.filter((row) => row.checksAged).length

  return {
    capturedAt: meta?.capturedAt ?? null,
    sourceRun: meta?.source ?? null,
    rowsMatched: matched.length,
    rowsTotal: rows.length,
    // Only counted when both sides recorded checks, or a comparison of two runs that predate the field
    // would print "nothing failed" for the whole site.
    checksComparable: !aged && !baselineAged,
    rowsWithoutCheckData: aged,
    baselineRowsWithoutCheckData: baselineAged,
    pagesAdded: [...currentKeys].filter((key) => !byKey.has(key)).map((key) => ({ device: key.split('|')[0], pathname: key.split('|')[1] })),
    pagesRemoved: [...byKey.keys()].filter((key) => !currentKeys.has(key)).map((key) => ({ device: key.split('|')[0], pathname: key.split('|')[1] })),
    metrics,
    checks,
  }
}

/**
 * Terminal lines for the two sections nobody should have to open a browser to read: the failed
 * accessibility / best-practice / SEO checks, and what moved against the pinned baseline.
 *
 * Shared by `scripts/survey.mjs` and the re-render entry point at the bottom of this file, so adding a
 * column cannot leave one of the two describing the dashboard differently from the other.
 */
function summaryLines(payload) {
  const s = payload.summary
  const lines = []

  // Pass/fail rules carry no Lighthouse estimate, so they never appear among the priced fixes above.
  if (s.checks.length) {
    lines.push('  failed accessibility / best-practice / SEO checks:')
    for (const check of s.checks) {
      lines.push(`    - ${check.title} [${check.id}] ${check.pages} of ${check.pageTotal} pages (${check.rows} page+device rows, ${check.category})`)
    }
  }
  if (s.checksAgedRows) {
    lines.push(`    note: ${s.checksAgedRows} of ${s.rows} rows recorded no checks (their audit JSON predates the field).`)
    lines.push('          node scripts/survey-baseline.mjs --backfill-live recovers them from reports/ without re-measuring.')
  }

  // An absent journey INP means one of two opposite things, so the row says which instead of printing n-a.
  for (const row of payload.rows.filter((entry) => entry.inp === null)) {
    lines.push(`    no journey INP: ${row.pathname} [${row.device}] - ${row.inpNote}`)
  }

  const c = s.comparison
  if (!c) {
    lines.push('  change vs baseline: none - no survey-baseline/ yet, run `npm run survey:baseline` to pin this run')
    return lines
  }
  lines.push(`  change vs the baseline captured ${c.capturedAt} (${c.rowsMatched} of ${c.rowsTotal} rows matched):`)
  for (const m of c.metrics) {
    if (!m.improved && !m.regressed) {
      lines.push(`    ${m.label.padEnd(13)} identical on all ${m.rows} comparable rows`)
      continue
    }
    lines.push(
      `    ${m.label.padEnd(13)} ${m.improved} improved / ${m.regressed} regressed / ${m.same} identical,` +
        ` of ${m.rows} rows; ${m.withinNoise} inside the noise floor, ${m.signal} beyond it, ${m.bandFlips} band change(s)`,
    )
    if (m.worst) lines.push(`      biggest regression: ${m.worst.pathname} [${m.worst.device}] ${m.worst.from} -> ${m.worst.to}`)
    if (m.best) lines.push(`      biggest fix:      ${m.best.pathname} [${m.best.device}] ${m.best.from} -> ${m.best.to}`)
  }
  const moved = c.checks.filter((check) => check.status !== 'same')
  if (!c.checksComparable) {
    lines.push(`    checks: not comparable - ${c.rowsWithoutCheckData} rows this run and ${c.baselineRowsWithoutCheckData} in the baseline recorded none`)
  } else if (moved.length) {
    lines.push('    checks that changed (these scores did not move at all between runs of unchanged code):')
    for (const check of moved) lines.push(`      - ${check.title} [${check.id}] ${check.before} -> ${check.after} pages (${check.status})`)
  } else {
    lines.push('    checks: every failed check is on the same page count as the baseline')
  }
  if (c.pagesAdded.length || c.pagesRemoved.length) {
    lines.push(`    page set: +${c.pagesAdded.length} new, -${c.pagesRemoved.length} gone (${[...c.pagesAdded, ...c.pagesRemoved].map((p) => `${p.pathname}[${p.device}]`).join(', ')})`)
  }
  return lines
}

const fmtMs = (value) => (value === null ? 'n/a' : `${value.toLocaleString('en-US')} ms`)
const fmtCls = (value) => (value === null ? 'n/a' : value.toFixed(3))

function buildDashboard({ root, devices, meta = {}, baselineDir = null }) {
  // Read once with the raw blocks attached, then split: the HTML gets one field per cell, the JSON
  // gets the untouched journey and Lighthouse objects as well. A dashboard that embedded every audit
  // finding would be a several-megabyte page for a table that shows three lines per row.
  const all = readRows(root, { raw: true })

  // The pinned baseline, read through the same `readRows` as the live run so both sides carry
  // identical fields. Without it the comparison section is absent rather than empty: a dashboard
  // that says "0 regressions" when nothing was ever compared is the worst kind of green.
  //
  // It runs against `all`, before the HTML rows are split off, because `compareRuns` writes the per-row
  // deltas onto the rows it is given - and `survey-results.json` has to carry them too, or the file a
  // program reads is the one place the comparison is missing.
  const baselineRoot = baselineDir && existsSync(path.join(baselineDir, 'data', 'audit')) ? baselineDir : null
  let baselineMeta = null
  let comparison = null
  if (baselineRoot) {
    const before = readRows(baselineRoot)
    const metaFile = path.join(baselineRoot, 'BASELINE.json')
    baselineMeta = existsSync(metaFile) ? JSON.parse(readFileSync(metaFile, 'utf8')) : {}
    comparison = compareRuns(before, all, { capturedAt: baselineMeta.capturedAt ?? null, source: baselineMeta.source ?? null })
  }

  const rows = all.map((row) => ({ ...row, journey: undefined, lighthouse: undefined }))
  const pages = [...new Set(rows.map((row) => row.pathname))]
  const checks = summariseChecks(rows, pages.length)

  const byDevice = devices.map((device) => ({
    device,
    rows: rows.filter((row) => row.device === device),
  }))

  const average = (list, key) => {
    const values = list.map((row) => row[key]).filter((value) => typeof value === 'number')
    return values.length ? Math.round(values.reduce((total, value) => total + value, 0) / values.length) : null
  }
  const averageCls = (list) => {
    const values = list.map((row) => row.cls).filter((value) => typeof value === 'number')
    return values.length ? Number((values.reduce((total, value) => total + value, 0) / values.length).toFixed(3)) : null
  }

  const worst = [...rows].sort((a, b) => b.risk - a.risk || (a.perf ?? 0) - (b.perf ?? 0)).slice(0, 5)
  const fixes = summariseFixes(rows, pages.length)

  // Traces are counted three ways on purpose. `bytes` is what the run left on disk, `capturedBytes` is
  // what Chrome produced while it ran - including the traces that were thrown away, which is the real
  // price of the option - and `wireBytes` is what crossed the CDP stream after gzip, which is the part
  // that costs wall-clock time.
  const kept = rows.filter((row) => row.trace)
  const traces = {
    kept: kept.length,
    pages: new Set(kept.map((row) => row.pathname)).size,
    bytes: kept.reduce((total, row) => total + row.traceBytes, 0),
    recorded: rows.filter((row) => row.traceCaptured > 0).length,
    capturedBytes: rows.reduce((total, row) => total + row.traceCaptured, 0),
    wireBytes: rows.reduce((total, row) => total + row.traceWire, 0),
    rule: 'recorded on every journey, kept only where journey INP > 200 ms or journey CLS > 0.1',
    dir: 'traces/',
    openWith: 'Chrome DevTools > Performance > Load performance profile',
  }

  const payload = {
    generatedAt: new Date().toISOString(),
    startedAt: meta.startedAt ?? null,
    finishedAt: meta.finishedAt ?? null,
    durationMs: meta.durationMs ?? null,
    baseURL: meta.baseURL ?? 'http://localhost:4173',
    devices,
    thresholds: TIMINGS,
    noise: NOISE,
    // The client renders the per-row delta cells, so it needs the same join order and the same words for
    // them as the summary table above. Repeating the list inside the inline script gives you two lists
    // that drift apart the first time a metric is added.
    compare: COMPARE_KEYS.map((key) => ({ key, label: METRIC_LABELS[key], lowerIsBetter: LOWER_IS_BETTER.has(key) })),
    baseline: baselineMeta
      ? {
          capturedAt: baselineMeta.capturedAt ?? null,
          rows: baselineMeta.rows ?? null,
          pages: baselineMeta.pages ?? null,
          devices: baselineMeta.devices ?? [],
          source: baselineMeta.source ?? null,
          checksBackfilled: baselineMeta.checks?.backfilledFromReports ?? 0,
        }
      : null,
    rows,
    summary: {
      rows: rows.length,
      pages: pages.length,
      byDevice: byDevice.map((entry) => ({
        device: entry.device,
        rows: entry.rows.length,
        perf: average(entry.rows, 'perf'),
        a11y: average(entry.rows, 'a11y'),
        bp: average(entry.rows, 'bp'),
        seo: average(entry.rows, 'seo'),
        lcp: average(entry.rows, 'lcp'),
        tbt: average(entry.rows, 'tbt'),
        cls: averageCls(entry.rows),
        inp: average(entry.rows, 'inp'),
        ttfb: average(entry.rows, 'ttfb'),
      })),
      worst: worst.map((row) => ({
        device: row.device,
        pathname: row.pathname,
        title: row.title,
        risk: row.risk,
        perf: row.perf,
        lcp: row.lcp,
        cls: row.cls,
        clsLab: row.clsLab,
        inp: row.inp,
        moved: row.moved,
        clsWhy: row.clsWhy,
        inpCause: row.inpCause,
        trace: row.trace,
      })),
      fixes: fixes.slice(0, 8),
      checks,
      // Rows the check list could say nothing about, and rows that name at least one failure. Without
      // the first number an empty column reads as a clean bill of health.
      checksAgedRows: rows.filter((row) => row.checksAged).length,
      rowsWithChecks: rows.filter((row) => row.checks.length > 0).length,
      comparison,
      causes: summariseCauses(rows),
      frameCauses: summariseFrames(rows),
      traces,
    },
  }

  const file = path.join(root, 'dashboard.html')
  writeFileSync(file, render(payload), 'utf8')

  const resultsFile = path.join(root, 'survey-results.json')
  writeFileSync(resultsFile, JSON.stringify(buildResults({ payload, all, meta }), null, 2), 'utf8')

  // The payload comes back as well, so `scripts/survey.mjs` can print the same summary the file
  // shows instead of re-deriving it from the JSON a second time.
  return {
    file,
    resultsFile,
    payload,
    rows: payload.rows.length,
    pages: payload.summary.pages,
    fixes: payload.summary.fixes,
    checks: payload.summary.checks,
    comparison: payload.summary.comparison,
    causes: payload.summary.causes,
    frameCauses: payload.summary.frameCauses,
    traces: payload.summary.traces,
  }
}

/**
 * The machine-readable twin of the dashboard, written beside it as `survey-results.json`.
 *
 * It is the same join, the same summary and the same thresholds, plus the nested `journey` and
 * `lighthouse` objects per row - every LoAF, every attributed shift, every priced audit finding. The
 * caveats are part of the artifact and not a comment: a program reading `inp: 96` needs to know it is
 * a warm, unthrottled floor from a theme-toggle click, or it will be quoted as a field measurement.
 */
function buildResults({ payload, all, meta }) {
  return {
    schema: 'bstore-survey/2',
    generatedAt: payload.generatedAt,
    tool: {
      command: 'npm run survey:all',
      rerenderOnly: 'node scripts/survey-dashboard.mjs',
      instruments: {
        journey: 'Playwright + helpers/vitals.ts + helpers/trace.ts (this machine, unthrottled)',
        load: 'Lighthouse via helpers/audit.ts, under simulated slow-4G and a 4x CPU slowdown (see the lighthouse entry in package.json for the version)',
      },
    },
    baseURL: payload.baseURL,
    devices: payload.devices,
    startedAt: payload.startedAt,
    finishedAt: payload.finishedAt,
    durationMs: payload.durationMs,
    run: meta ?? {},
    thresholds: { timings: TIMINGS, categoryBands: CATEGORY_BANDS },
    // The measured spread of the same page between runs of the same code, as [p75, p95]. A reader
    // comparing two of these files should not treat a delta inside p75 as a change.
    noise: payload.noise,
    baseline: payload.baseline,
    caveats: [
      'Lighthouse columns (perf, a11y, bp, seo, lcp, fcp, tbt, si, clsLab) are lab data under a simulated slow phone: 4x CPU slowdown, 150 ms RTT, 1638.4 kbps, cold cache, one navigation.',
      'Journey columns (inp, cls, ttfb, interactions, clsShifts, longFrames) are this machine, unthrottled and warm, measured while a Playwright page scrolled and clicked once.',
      'inp comes from a generic theme-toggle click, not a shopper interaction. It is collected with durationThreshold 16 ms, which is Chromium\'s floor (durations are quantised to 8 ms), so a row with no INP means the click answered faster than 16 ms - `inpNote` on the row says which, and `inpFloor` says what the row was measured against.',
      'cls is the whole journey including the part after scrolling; clsLab is Lighthouse single-navigation CLS. They can disagree, and that split is informative.',
      'Attribution (clsAt, clsStage, clsWhen, clsPhase, clsWhy, inpCause) is observational evidence ranked by likely cause, not a measurement. clsNear records the gap to every candidate.',
      'inp counts only entries Chromium marked as an interaction (a shared interactionId), so hover and pointer-move events are not in it; interactions is that distinct count.',
      'Traces are recorded on every journey and kept only where journey INP > 200 ms or journey CLS > 0.1. A kept file is Chrome trace JSON, roughly 2-9 MB per journey on this machine; Chrome gzips the stream, so about a fifteenth of that crossed CDP. Open a kept trace in Chrome DevTools > Performance.',
      'checks are the failing accessibility / best-practice / SEO audits, named, with up to three blamed elements. They have no ms or KB: Lighthouse prices performance work and only counts these.',
      'Comparing two runs needs the noise field. Measured on this machine across three runs of unchanged code: lab CLS moved up to 0.196 on one page, lab LCP up to 1644 ms, and 50 of 441 same-code CLS comparisons changed Google band. a11y, bp and seo scores moved by exactly 0.',
      'Nothing here is CrUX field data, and no measured number can fail the run: the survey measures, the dashboard judges.',
    ],
    files: {
      dashboard: 'dashboard.html',
      journeyRows: 'data/vitals/<device>__<page>.json',
      auditRows: 'data/audit/<device>__<page>.json',
      lighthouseReports: 'reports/',
      thumbnails: 'shots/',
      chromeTraces: 'traces/',
    },
    summary: payload.summary,
    rows: all,
  }
}

const esc = (value) =>
  String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[char])

/** The static parts of the page: summary, legend, controls. The table body is rendered client-side. */
function render(payload) {
  const s = payload.summary
  const minutes = payload.durationMs ? (payload.durationMs / 60000).toFixed(1) : 'n/a'

  const deviceCards = s.byDevice
    .map((entry) => {
      const cell = (label, value, kind) => `<div class="mini"><span>${esc(label)}</span><b class="${kind === 'cls' ? clsClass(value) : msClass(value, kind)}">${esc(value ?? 'n/a')}</b></div>`
      return `<div class="card"><h3>${esc(entry.device)} <small>${entry.rows} rows</small></h3>
        <div class="minis">
          ${cell('Perf', entry.perf, 'score')}${cell('A11y', entry.a11y, 'score')}${cell('BP', entry.bp, 'score')}${cell('SEO', entry.seo, 'score')}
          ${cell('LCP', entry.lcp, 'lcp')}${cell('TBT', entry.tbt, 'tbt')}${cell('CLS', entry.cls, 'cls')}${cell('INP', entry.inp, 'inp')}${cell('TTFB', entry.ttfb, 'ttfb')}
        </div></div>`
    })
    .join('')

  const worstRows = s.worst
    .map(
      (row, index) => `<li><b>${index + 1}.</b> <code>${esc(row.pathname)}</code> <span class="tag">${esc(row.device)}</span>
        ${row.title ? `<span class="title">${esc(row.title)}</span>` : ''}
        <em>risk ${row.risk} · perf ${row.perf ?? 'n/a'} · LCP ${fmtMs(row.lcp)} · CLS lab ${fmtCls(row.clsLab)} · CLS journey ${fmtCls(row.cls)} · INP ${fmtMs(row.inp)}</em>
        ${row.moved ? `<span class="moved">moved: ${esc(row.moved)}${row.clsWhy ? ` - ${esc(row.clsWhy)}` : ''}</span>` : ''}
        ${row.inpCause ? `<span class="moved">INP: ${esc(row.inpCause)}</span>` : ''}
        ${row.trace ? `<span class="moved">trace: ${esc(row.trace)} (open in Chrome DevTools &gt; Performance)</span>` : ''}</li>`,
    )
    .join('')

  const fixRows = s.fixes
    .map(
      (fix) =>
        `<li><b>${esc(fix.title)}</b> <code>${esc(fix.id)}</code>
         <span class="count">${fix.pages} of ${fix.pageTotal} pages${fix.rows > fix.pages ? ` <span class="muted">(${fix.rows} page+device rows)</span>` : ''}</span>
         <em>~${fix.ms.toLocaleString('en-US')} ms · ${fix.kb.toLocaleString('en-US')} KB each</em></li>`,
    )
    .join('')

  // The two questions the Lighthouse columns cannot answer: what pushed the layout during the
  // journey, and what the main thread was doing when input arrived. Both are counted over breached
  // rows only, so the headline is about pages that need work.
  const causeRows = s.causes
    .map(
      (cause) =>
        `<li><b>${esc(cause.phase)}</b> <span class="count">${cause.pages} of ${s.pages} pages</span>
         <em>${esc(cause.means)} · worst journey CLS ${fmtCls(cause.worst)} across ${cause.rows} row(s)</em>
         <span class="moved">${esc(cause.example ?? '')}</span></li>`,
    )
    .join('')

  const frameRows = s.frameCauses
    .map(
      (entry) =>
        `<li><b>${esc(entry.cause)}</b> <span class="count">${entry.pages} of ${s.pages} pages</span>
         <em>worst INP ${fmtMs(entry.worstInp)} across ${entry.rows} row(s)</em>
         <span class="moved">${esc(entry.example ?? '')}</span></li>`,
    )
    .join('')

  const t = s.traces
  // Rows written before the CDP byte counter existed carry no wire total, so it can legitimately be
  // zero for a run that did move traces - say nothing rather than report zero bytes.
  const wire = t.wireBytes ? `, ${fmtBytes(t.wireBytes)} read back over CDP (Chrome gzips the stream)` : ''
  const traceNote = t.recorded
    ? `<b>${t.kept} trace(s) kept</b> · ${fmtBytes(t.bytes)} on ${t.pages} of ${s.pages} pages, from ${t.recorded} journeys recorded
       · ${fmtBytes(t.capturedBytes)} of trace in all${wire}. ${esc(t.openWith)}.`
    : 'No Chrome traces were recorded in this run (`BSTORE_SURVEY_TRACE=0`).'

  // --- failed checks, grouped by the category that scored them ---------------------------------

  const CHECK_TITLES = { accessibility: 'Accessibility checks', 'best-practices': 'Best-practice checks', seo: 'SEO checks' }
  const checkColumns = ['accessibility', 'best-practices', 'seo']
    .map((category) => {
      const list = s.checks.filter((check) => check.category === category)
      const items = list
        .map(
          (check) => `<li><b>${esc(check.title)}</b> <code>${esc(check.id)}</code>
         <span class="count">${check.pages} of ${check.pageTotal} pages</span>
         <em>${check.rows} page+device rows${check.displayValue ? ` · ${esc(check.displayValue)}` : ''}</em>
         ${check.elements.length ? `<span class="moved">on e.g. ${check.elements.map((node) => `<code>${esc(node)}</code>`).join(', ')}</span>` : ''}</li>`,
        )
        .join('')
      return `<div><h3>${CHECK_TITLES[category]}</h3><ol>${items || '<li class="sub">No failing check recorded in this run.</li>'}</ol></div>`
    })
    .join('')

  // Rows written before `helpers/audit.ts` collected these have to say so, instead of showing an empty
  // list that reads like a clean bill of health.
  const agedNote = s.checksAgedRows
    ? `<p class="sub"><b>${s.checksAgedRows} of ${s.rows} rows carry no failed-check data.</b> Their Lighthouse JSON was written before the <code>checks</code> field existed, so an empty cell there means <i>not recorded</i>, never <i>nothing failed</i>. Re-running the survey collects it; <code>node scripts/survey-baseline.mjs --backfill-live</code> rebuilds it from the reports already on disk without measuring anything.</p>`
    : ''

  // --- the pinned-baseline comparison ----------------------------------------------------------

  const c = s.comparison
  const fmtValue = (key, value) => {
    if (value === null || value === undefined) return 'n/a'
    if (key === 'cls' || key === 'clsLab') return Number(value).toFixed(3)
    if (['perf', 'a11y', 'bp', 'seo'].includes(key)) return String(Math.round(value))
    return Number(value).toLocaleString('en-US')
  }
  const comparisonHead = c
    ? `<p class="sub">Against the baseline captured ${esc(c.capturedAt ?? 'unknown')} - ${c.rowsMatched} of ${c.rowsTotal} rows matched by page and device. Source run: ${esc(c.sourceRun?.startedAt ?? 'unknown')}.</p>`
    : ''
  /**
   * The floors every colour below is judged against, printed next to the colours. A delta of 300 ms on
   * lab LCP looks like progress and is nothing: unchanged code moved 259 ms between runs at p75.
   */
  const noiseLine = Object.entries(payload.noise ?? {})
    .filter(([, floor]) => Array.isArray(floor))
    .map(([key, floor]) => `${METRIC_LABELS[key] ?? key} ${floor[0] === 0 ? 'did not move at all' : `p75 ${fmtValue(key, floor[0])} / p95 ${fmtValue(key, floor[1])}`}`)
    .join(' - ')
  const noiseNote = c
    ? `<p class="sub">Measured on this machine across three runs of <b>unchanged</b> code, so a delta inside these numbers is not progress: ${noiseLine}.
       Journey INP, journey CLS and journey TTFB have no measured floor - only one run's per-row files survive a re-run - so a delta there is labelled <span class="lv unknown">noise unmeasured</span> instead of coloured.
       A row missing a number on either side is left out of that metric's count, so the Rows column shows how much of the run was actually comparable.</p>`
    : ''
  const baselineMissing = `<p class="sub">No pinned baseline is available, so nothing here is a before/after. Capture the current run with <code>node scripts/survey-baseline.mjs</code> - it copies <code>survey-results/data</code> aside into <code>survey-baseline/</code>, which survives the next run wiping <code>survey-results/</code> - and this section then shows what changed per page and per metric.</p>`
  const comparisonTable = c
    ? `<table class="cmp"><thead><tr><th>Metric</th><th>Rows</th><th>Improved</th><th>Regressed</th><th>Within noise</th><th>Beyond p95</th><th>Band flips</th><th>Largest move</th></tr></thead><tbody>${c.metrics
        .map(
          (m) => `<tr>
        <td><b>${esc(m.label)}</b></td>
        <td class="num">${m.rows}</td>
        <td class="num up">${m.improved}</td>
        <td class="num down">${m.regressed}</td>
        <td class="num">${m.withinNoise}</td>
        <td class="num">${m.signal}</td>
        <td class="num">${m.bandFlips}</td>
        <td>${
          m.best || m.worst
            ? [m.best ? `best ${esc(m.best.pathname)} [${esc(m.best.device)}] ${fmtValue(m.key, m.best.from)} &rarr; ${fmtValue(m.key, m.best.to)}` : '', m.worst ? `worst ${esc(m.worst.pathname)} [${esc(m.worst.device)}] ${fmtValue(m.key, m.worst.from)} &rarr; ${fmtValue(m.key, m.worst.to)}` : '']
                .filter(Boolean)
                .join(' · ')
            : 'no numeric pair to compare'
        }${m.unmeasured ? `<span class="muted"> (${m.unmeasured} rows with noise unmeasured)</span>` : ''}</td>
      </tr>`,
        )
        .join('')}</tbody></table>`
    : ''
  const comparisonChecks = c
    ? c.checksComparable
      ? (() => {
          const gone = c.checks.filter((check) => check.status === 'gone')
          const fewer = c.checks.filter((check) => check.status === 'fewer')
          const more = c.checks.filter((check) => check.status === 'more')
          const added = c.checks.filter((check) => check.status === 'new')
          const line = (check, note) => `<li><b>${esc(check.title)}</b> <code>${esc(check.id)}</code> <span class="count">${check.before} &rarr; ${check.after} pages</span> <em>${note}</em></li>`
          return `<ol>${
            [
              ...gone.map((check) => line(check, 'fixed - no page fails this check any more')),
              ...fewer.map((check) => line(check, 'partly fixed')),
              ...more.map((check) => line(check, 'worse: it now affects more pages')),
              ...added.map((check) => line(check, 'new failure in this run')),
            ].join('') || `<li class="sub">Every failed check is on the same page count as the baseline. a11y, bp and seo scores moved by zero between runs of unchanged code, so this line is not noise.</li>`
          }</ol>`
        })()
      : `<p class="sub">The failed-check comparison is unavailable: ${c.rowsWithoutCheckData} of ${c.rowsTotal} rows in this run and ${c.baselineRowsWithoutCheckData} baseline rows carry no \`checks\` field. Re-run the survey to collect them.</p>`
    : ''
  const pageDiff = c
    ? `<p class="sub">Pages only in this run: ${c.pagesAdded.length ? c.pagesAdded.map((p) => `<code>${esc(p.pathname)}</code> <span class="tag">${esc(p.device)}</span>`).join(' ') : 'none'}. Pages only in the baseline: ${c.pagesRemoved.length ? c.pagesRemoved.map((p) => `<code>${esc(p.pathname)}</code> <span class="tag">${esc(p.device)}</span>`).join(' ') : 'none'}.</p>`
    : ''

  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BStore survey - every page, every metric</title>
<style>
  :root { color-scheme: light dark; --line: #d8dee7; --fg: #12161d; --muted: #5a6472;
    --good: #0f7b3f; --good-bg: #e2f5e9; --warn: #8a5300; --warn-bg: #fdeccd; --bad: #a2101c; --bad-bg: #fbdcdc; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 14px/1.45 ui-sans-serif, system-ui, "Segoe UI", sans-serif; color: var(--fg); background: #f6f7f9; }
  header, main, section { padding: 0 20px; max-width: 1680px; margin: 0 auto; }
  h1 { font-size: 21px; margin: 18px 0 4px; }
  h2 { font-size: 15px; margin: 22px 0 8px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
  h3 { font-size: 14px; margin: 0 0 6px; }
  .sub { color: var(--muted); margin: 0 0 14px; }
  .warn-box { border: 1px solid #e3c98a; background: #fdf6e3; border-radius: 8px; padding: 10px 14px; margin: 0 0 18px; }
  .warn-box b { color: #7a5a12; }
  .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
  .card { background: #fff; border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; }
  .card small { color: var(--muted); font-weight: 500; }
  .minis { display: flex; flex-wrap: wrap; gap: 6px; }
  .mini { display: flex; flex-direction: column; min-width: 62px; border-radius: 6px; padding: 4px 8px; border: 1px solid var(--line); }
  .mini span { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
  .mini b { font-size: 15px; }
  .cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 14px; }
  ol { margin: 0; padding-left: 18px; }
  li { margin: 0 0 8px; }
  li em { display: block; color: var(--muted); font-style: normal; font-size: 12.5px; }
  .moved { font-size: 12px; color: #8a5300; }
  .why, .when { font-size: 12px; max-width: 340px; }
  .when div, .why div { white-space: nowrap; }
  .why b { font-size: 12px; }
  .trace-cell { font-size: 12px; white-space: nowrap; }
  .trace-cell .how { display: block; color: var(--muted); font-size: 11px; white-space: normal; max-width: 150px; }
  .trace-cell a { color: #0b57d0; }
  .why-box { border: 1px solid #cdd7e3; background: #eef3fa; border-radius: 8px; padding: 10px 14px; margin: 0 0 18px; }
  .why-box b { color: #1d3a5f; }
  code { font-family: ui-monospace, Consolas, monospace; font-size: 12px; }
  .tag { border: 1px solid var(--line); border-radius: 999px; padding: 0 7px; font-size: 11px; color: var(--muted); }
  .title { color: var(--muted); font-size: 12px; }
  .count { font-weight: 700; margin-left: 4px; }
  .muted { color: var(--muted); font-weight: 500; }
  .controls { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 18px 0 10px; }
  .controls select { padding: 5px 8px; border-radius: 6px; border: 1px solid var(--line); background: #fff; font: inherit; }
  .tabs button { padding: 5px 11px; margin-right: 4px; border: 1px solid var(--line); border-radius: 999px; background: #fff; cursor: pointer; font: inherit; }
  .tabs button[aria-pressed="true"] { background: var(--fg); color: #fff; border-color: var(--fg); }
  .tablewrap { background: #fff; border: 1px solid var(--line); border-radius: 10px; overflow: auto; margin-bottom: 30px; max-height: 78vh; }
  table { border-collapse: collapse; width: 100%; }
  th, td { border-bottom: 1px solid var(--line); padding: 6px 8px; text-align: left; vertical-align: middle; }
  thead th { position: sticky; top: 0; background: #eef1f5; z-index: 2; font-size: 12px; white-space: nowrap; }
  thead tr.groups th { top: 0; background: #e3e8ee; text-transform: uppercase; letter-spacing: .05em; font-size: 11px; color: #35404f; border-right: 2px solid #fff; }
  thead tr.cols2 th { top: 27px; cursor: pointer; }
  thead tr.cols2 th.sorted::after { content: " " attr(mark); color: var(--bad); }
  tbody tr:hover { background: #f7fafc; }
  td.num { font-variant-numeric: tabular-nums; white-space: nowrap; }
  .good { background: var(--good-bg); color: var(--good); font-weight: 700; }
  .warn { background: var(--warn-bg); color: var(--warn); font-weight: 700; }
  .bad { background: var(--bad-bg); color: var(--bad); font-weight: 800; }
  .na { color: var(--muted); }
  img.thumb { display: block; width: 108px; height: 86px; object-fit: cover; object-position: top; border: 1px solid var(--line); border-radius: 4px; background: #fff; }
  .page { max-width: 300px; }
  .page a { color: var(--fg); text-decoration: none; border-bottom: 1px dotted var(--muted); }
  .page a:hover { color: #0b57d0; }
  .fixes { font-size: 12px; max-width: 380px; }
  .fixes div { margin: 0 0 2px; }
  .fixes .sav { color: var(--bad); font-weight: 700; }
  .note { font-size: 11.5px; color: #8a5300; }
  table.cmp { background: #fff; border: 1px solid var(--line); border-radius: 8px; font-size: 13px; }
  table.cmp th, table.cmp td { padding: 5px 8px; }
  table.cmp thead th { position: static; background: #eef1f5; }
  td.up { color: var(--good); font-weight: 700; }
  td.down { color: var(--bad); font-weight: 700; }
  .lv { display: inline-block; border-radius: 4px; padding: 0 6px; font-size: 11px; font-weight: 700; white-space: nowrap; }
  .lv.signal { background: #dbe7f5; color: #1d3a5f; }
  .lv.possible { background: var(--warn-bg); color: var(--warn); }
  .lv.noise { background: #eceff3; color: var(--muted); }
  .lv.unknown { background: #eceff3; color: var(--muted); border: 1px dashed #b9c3cf; }
  .lv.same { background: transparent; color: var(--muted); font-weight: 500; }
  .delta { font-size: 12px; max-width: 240px; white-space: nowrap; }
  .delta div { margin: 0 0 1px; }
  .delta .was { color: var(--muted); }
  .delta .better { color: var(--good); }
  .delta .worse { color: var(--bad); }
  td.num .how { display: block; font-size: 10.5px; font-weight: 500; color: var(--muted); white-space: normal; max-width: 150px; }
  .chk { font-size: 12px; max-width: 420px; }
  .chk div { margin: 0 0 2px; }
  .chk .gone { color: var(--good); }
  .chk .new { color: var(--bad); font-weight: 700; }
  footer { padding-bottom: 40px; color: var(--muted); font-size: 12.5px; }
  .legend span { display: inline-block; padding: 1px 8px; border-radius: 4px; margin-right: 6px; }
</style>
</head>
<body>
<header>
  <h1>BStore storefront survey - every page, every metric</h1>
  <p class="sub">
    ${esc(payload.baseURL)} · ${s.rows} rows · ${s.pages} pages · ${esc(payload.devices.join(' + '))} ·
    ${minutes} min · generated ${esc(payload.generatedAt)}
  </p>
  <div class="warn-box">
    <b>How to read these numbers.</b>
    The Lighthouse columns are <b>lab data under a simulated slow phone</b>: Moto G Power class CPU (4x slowdown),
    150&nbsp;ms RTT and 1.6&nbsp;Mbps, cold cache, one navigation - not what a visitor on your machine experienced.
    The <i>journey</i> columns (INP, CLS after scrolling, TTFB) are <b>this machine, unthrottled, warm</b>, measured
    while a Playwright page scrolled and clicked: the click is a <b>generic theme toggle, not a shopper's
    interaction</b>, so INP here is a floor, not a field measurement. Neither column is CrUX field data.
  </div>
  <div class="why-box">
    <b>What the attribution columns are.</b> <i>CLS when / CLS why</i> come from the collector watching the page
    while the journey ran: it notes every image that loaded, webfont that applied, block of nodes that was
    inserted and scroll sample, then attaches the most likely one to each shift (<code>phase</code>,
    <code>why</code>, and the gap to every candidate in <code>near</code>). <i>INP script</i> names what the
    Long Animation Frames recorded during the slow interaction. Both are evidence ranked by cause, not
    measurements - and where a row keeps a <b>Chrome trace</b>, that trace is the raw record of the same
    journey, openable in Chrome DevTools &gt; Performance.
  </div>
  <p class="legend">
    <span class="good">good</span><span class="warn">needs improvement</span><span class="bad">poor</span>
    <span class="na">n/a - not measured</span>
    targets: LCP 2500/4000 ms · CLS 0.1/0.25 · INP 200/500 ms · TTFB 800/1800 ms · FCP 1800/3000 ms ·
    TBT 200/600 ms · SI 3400/5800 ms · scores 90/50
  </p>
</header>

<section>
  <h2>Averages by device</h2>
  <div class="cards">${deviceCards}</div>
</section>

<section class="cols">
  <div>
    <h2>5 worst rows (worst first = most Google-target breaches)</h2>
    <ol>${worstRows}</ol>
  </div>
  <div>
    <h2>Most common fixes across all pages</h2>
    <ol>${fixRows || '<li>Lighthouse named no priced fix on any page.</li>'}</ol>
  </div>
</section>

<section class="cols">
  <div>
    <h2>Why the layout moved (journey attribution, breaches only)</h2>
    <ol>${causeRows || '<li>No journey breached CLS 0.1 in this run, so there was nothing to attribute.</li>'}</ol>
  </div>
  <div>
    <h2>What the browser was busy with (Long Animation Frames, INP &gt; 200 ms)</h2>
    <ol>${frameRows || '<li>No journey breached INP 200 ms on this machine, so no interaction was slow enough to blame.</li>'}</ol>
    <p class="sub">${traceNote}</p>
  </div>
</section>

<section>
  <h2>Failed accessibility, best-practice and SEO checks</h2>
  <p class="sub">
    Every audit below scored under 0.9 on at least one row, listed with the number of pages it affects.
    These are pass/fail rules, not timings: <code>meta-description</code> on 49 of 49 pages is one fix in
    one component, and the same audit on 3 pages is trivia. Counts are distinct pages, so a
    <code>--all</code> run of the same page on three devices says "49 of 49", not "147 of 147".
    The <i>Fixes</i> column in the table stays Lighthouse-priced performance work; these have no price tag.
  </p>
  ${agedNote}
  <div class="cols">${checkColumns}</div>
</section>

<section>
  <h2>Change vs the pinned baseline</h2>
  ${c ? comparisonHead + noiseNote + comparisonTable : baselineMissing}
  ${c
    ? `<div class="cols">
        <div><h3>Failed checks that changed</h3>${comparisonChecks}</div>
        <div><h3>Which pages the census found</h3>${pageDiff}</div>
      </div>`
    : ''}
</section>

<main>
  <div class="controls">
    <label>Device <select id="f-device"><option value="">all</option>${payload.devices.map((d) => `<option>${esc(d)}</option>`).join('')}</select></label>
    <label>Page type <select id="f-type"><option value="">all</option>${['home', 'catalog', 'product', 'static'].map((t) => `<option>${t}</option>`).join('')}</select></label>
    <label>Search <input id="f-text" placeholder="/products/..." style="padding:5px 8px;border:1px solid var(--line);border-radius:6px"></label>
    <span class="tabs" id="tabs"></span>
    <span class="sub" id="count"></span>
  </div>
  <div class="tablewrap"><table id="t"><thead></thead><tbody></tbody></table></div>
</main>

<footer>
  <p>Reproduce with <code>npm run survey:all</code> (mobile), <code>--tablet</code>, <code>--desktop</code> or <code>--all</code>.
  One page at a time against a fresh <code>npm run build</code>; nothing is cached and nothing is uploaded.
  Rows are one page per device. A row with <code>n/a</code> in the Lighthouse columns had no report written for it.</p>
  <p>Every number on this page, plus the whole attribution (all Long Animation Frames, every shift's
  evidence, every priced audit finding), is also machine-readable in <code>survey-results.json</code> beside this file.</p>
  <p>Full Lighthouse reports live in <code>survey-results/reports/</code>, the raw per-page rows in
  <code>survey-results/data/</code>, the Chrome traces in <code>survey-results/traces/</code>. This file is generated by
  <code>scripts/survey.mjs</code> and is git-ignored.</p>
</footer>

<script>
const DATA = ${JSON.stringify(payload).replace(/</g, '\\u003c')};

const TH = DATA.thresholds;
const GROUPS = [
  ['page', 'Page'],
  ['cwv', 'Core Web Vitals'],
  ['cause', 'Why it happened (journey attribution)'],
  ['perf', 'Performance'],
  ['a11y', 'Accessibility'],
  ['bp', 'Best Practices'],
  ['seo', 'SEO'],
  ['checks', 'Failed checks (a11y / BP / SEO)'],
  ['fixes', 'Top 3 fixes (Lighthouse estimate)'],
  ['delta', 'Change vs baseline'],
];

const COLUMNS = [
  { group: 'page', key: 'risk', label: 'Risk', kind: 'num' },
  { group: 'page', key: 'thumb', label: '', kind: 'thumb' },
  { group: 'page', key: 'pathname', label: 'Page / device', kind: 'page' },
  { group: 'cwv', key: 'lcp', label: 'LCP lab', kind: 'ms', th: 'lcp' },
  { group: 'cwv', key: 'clsLab', label: 'CLS lab', kind: 'cls', th: 'cls' },
  { group: 'cwv', key: 'cls', label: 'CLS journey (after scroll)', kind: 'cls', th: 'cls' },
  { group: 'cwv', key: 'inp', label: 'INP journey (generic click)', kind: 'ms', th: 'inp' },
  { group: 'cwv', key: 'ttfb', label: 'TTFB journey', kind: 'ms', th: 'ttfb' },
  { group: 'cwv', key: 'moved', label: 'Element that moved', kind: 'text' },
  { group: 'cause', key: 'clsAt', label: 'CLS when', kind: 'when' },
  { group: 'cause', key: 'clsWhy', label: 'CLS why', kind: 'why' },
  { group: 'cause', key: 'inpCause', label: 'INP script (LoAF)', kind: 'cause' },
  { group: 'cause', key: 'trace', label: 'Chrome trace', kind: 'trace' },
  { group: 'perf', key: 'perf', label: 'Perf', kind: 'score' },
  { group: 'perf', key: 'fcp', label: 'FCP', kind: 'ms', th: 'fcp' },
  { group: 'perf', key: 'tbt', label: 'TBT', kind: 'ms', th: 'tbt' },
  { group: 'perf', key: 'si', label: 'Speed Index', kind: 'ms', th: 'si' },
  { group: 'a11y', key: 'a11y', label: 'A11y', kind: 'score' },
  { group: 'bp', key: 'bp', label: 'BP', kind: 'score' },
  { group: 'seo', key: 'seo', label: 'SEO', kind: 'score' },
  { group: 'checks', key: 'checks', label: 'Failed checks', kind: 'checklist', sort: 'checkCount' },
  { group: 'fixes', key: 'fixes', label: 'Fixes', kind: 'fixes' },
  { group: 'delta', key: 'baseline', label: 'Now vs baseline', kind: 'delta', sort: 'deltaMoves' },
];

let sortKey = 'risk', sortDir = -1, group = '';

const el = (tag, cls, html) => '<' + tag + (cls ? ' class="' + cls + '"' : '') + '>' + (html ?? '') + '</' + tag + '>';
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[c]);
const fmtBytesClient = (n) => (n < 1024 ? n + ' B' : n < 1048576 ? Math.round(n / 1024) + ' KB' : (n / 1048576).toFixed(1) + ' MB');
// Which part of the page's life the shift landed in - the difference between reserving space for an
// image and deferring a component that mounts after hydration.
const STAGES = { parsing: 'while the document was still parsing', loading: 'during the initial load', settled: 'after the page had settled' };

function grade(key, value) {
  if (value === null || value === undefined) return 'na';
  const [good, poor] = TH[key];
  return value <= good ? 'good' : value <= poor ? 'warn' : 'bad';
}
function scoreGrade(value) {
  if (value === null || value === undefined) return 'na';
  return value >= 90 ? 'good' : value >= 50 ? 'warn' : 'bad';
}

function cell(col, row) {
  const value = row[col.key];
  if (col.kind === 'thumb') {
    return '<td>' + (value ? '<img class="thumb" loading="lazy" src="shots/' + encodeURI(value.split('/').pop()) + '" alt="">' : el('span', 'na', 'n/a')) + '</td>';
  }
  if (col.kind === 'page') {
    const report = row.report ? ' <a href="' + encodeURI(row.report) + '">report</a>' : ' <span class="na">no report</span>';
    const title = row.title ? '<div class="title">' + esc(row.title) + '</div>' : '';
    const notes = row.notes && row.notes.length ? '<div class="note">' + esc(row.notes.join(' · ')) + '</div>' : '';
    return '<td><div class="page"><code>' + esc(row.pathname) + '</code> <span class="tag">' + esc(row.device) +
      '</span> <span class="tag">' + esc(row.type) + '</span>' + report + title + notes + '</div></td>';
  }
  if (col.kind === 'num') return el('td', 'num ' + (value >= 8 ? 'bad' : value > 0 ? 'warn' : 'good'), String(value));
  if (col.kind === 'when') {
    if (value === null || value === undefined) return '<td class="when na">no shift counted</td>';
    const bits = [value.toLocaleString('en-US') + ' ms after navigation', row.clsPhase || 'unattributed'];
    if (row.clsStage) bits.push(STAGES[row.clsStage] || row.clsStage);
    if (row.clsY !== null && row.clsY !== undefined) bits.push(row.clsY.toLocaleString('en-US') + 'px down the page');
    if (row.clsMovedBy !== null && row.clsMovedBy !== undefined) bits.push('element moved ' + Math.abs(row.clsMovedBy) + 'px ' + (row.clsMovedBy >= 0 ? 'down' : 'up'));
    if (row.clsGap !== null && row.clsGap !== undefined) bits.push(row.clsGap + 'ms after the cause');
    return '<td class="when">' + bits.map((b) => '<div>' + esc(b) + '</div>').join('') + '</td>';
  }
  if (col.kind === 'why') {
    if (!value) return '<td class="why na">' + (row.cls > 0.1 ? 'shift not attributed' : 'inside the 0.1 CLS budget') + '</td>';
    const cause = row.clsCause ? ' <span class="muted">(' + esc(row.clsCause) + ')</span>' : '';
    return '<td class="why"><b>' + esc(row.moved ?? '') + '</b><div>' + esc(value) + cause + '</div></td>';
  }
  if (col.kind === 'cause') {
    if (!value) {
      const why = row.inp === null ? 'no interaction sampled' : row.inp > 200 ? 'no long frame overlapped' : 'inside the 200ms INP budget';
      return '<td class="na">' + why + '</td>';
    }
    const frame = row.inpFrameMs ? ' <span class="muted">[' + row.inpFrameMs.toLocaleString('en-US') + 'ms frame]</span>' : '';
    return '<td class="why ' + (row.inp > 200 ? 'bad' : 'warn') + '"><div>' + esc(value) + frame + '</div>' +
      (row.inpEvent ? '<div class="muted">' + esc(row.inpEvent) + '</div>' : '') + '</td>';
  }
  if (col.kind === 'trace') {
    if (!value) {
      const why = row.traceCaptured ? 'inside budget, discarded' : 'not traced';
      return '<td class="na">' + why + (row.traceCaptured ? ' (' + fmtBytesClient(row.traceCaptured) + ')' : '') + '</td>';
    }
    return '<td class="trace-cell"><a href="' + encodeURI(value) + '" title="open in Chrome DevTools &gt; Performance &gt; Load performance profile">' +
      fmtBytesClient(row.traceBytes) + ' trace</a><span class="how">open in Chrome DevTools &gt; Performance</span></td>';
  }
  if (col.kind === 'fixes') {
    if (!value || !value.length) return '<td class="fixes"><span class="na">none priced</span></td>';
    return '<td class="fixes">' + value.map((f) => '<div>' + esc(f.title) + (f.text ? ' <span class="sav">[' + esc(f.text) + ']</span>' : ' <span class="na">(no estimate)</span>') + '</div>').join('') + '</td>';
  }
  if (col.kind === 'text') return el('td', value ? 'warn' : 'na', esc(value ?? 'nothing moved'));
  if (col.kind === 'checklist') {
    if (row.checksAged) return '<td class="chk"><span class="na">not recorded - re-run to collect</span></td>';
    if (!value || !value.length) return '<td class="chk"><span class="good">no failed check</span></td>';
    return '<td class="chk">' + value.map((c) => '<div title="' + esc(c.title) + (c.displayValue ? ' - ' + esc(c.displayValue) : '') + '">' +
      esc(c.id) + ' <span class="muted">' + esc(c.category) + (c.score < 0.5 ? ', poor' : '') + '</span></div>').join('') + '</td>';
  }
  if (col.kind === 'delta') {
    if (!DATA.baseline) return el('td', 'delta na', 'no pinned baseline');
    if (!value) return el('td', 'delta na', 'page not in the baseline');
    const lines = [];
    let unchanged = 0;
    for (const m of DATA.compare) {
      const d = value[m.key];
      if (!d) continue;
      if (d.diff === 0) { unchanged += 1; continue; }
      const arrow = d.dir === 'improved' ? '\u25BC' : '\u25B2';
      lines.push('<div><span class="' + (d.dir === 'improved' ? 'better' : 'worse') + '">' + arrow + '</span> ' + m.label +
        ' ' + fmtDelta(m.key, d.from) + ' &rarr; ' + fmtDelta(m.key, d.to) +
        ' <span class="lv ' + d.level + '" title="' + esc(noiseTip(m.key, d)) + '">' + LEVEL_WORDS[d.level] + '</span>' +
        (d.band ? ' <span class="lv ' + (d.dir === 'improved' ? 'signal' : 'possible') + '" title="crossed a Google band">' + esc(d.band) + '</span>' : '') + '</div>');
    }
    if (!lines.length) return '<td class="delta">' + (unchanged ? '<span class="na">unchanged on all ' + unchanged + ' metric(s)</span>' : '<span class="na">nothing comparable</span>') + '</td>';
    return '<td class="delta">' + lines.slice(0, 5).join('') + (lines.length > 5 ? '<div class="muted">+' + (lines.length - 5) + ' more</div>' : '') + '</td>';
  }
  if (col.key === 'inp' && (value === null || value === undefined)) {
    // A silent n-a here reads as "fast". It means nothing was reported at or above the floor, or no
    // click happened - the row knows which, so the cell says so. (No backticks in this comment: it
    // lives inside the page template, where one would end the string.)
    return '<td class="num na"><span>' + (row.clicked === false ? 'no click' : 'under the floor') + '</span>' +
      '<span class="how">' + esc(row.inpNote ?? 'no interaction recorded') + '</span></td>';
  }
  const cls = col.kind === 'score' ? scoreGrade(value) : grade(col.th, value);
  const shown = value === null || value === undefined ? 'n/a' : col.kind === 'cls' ? Number(value).toFixed(3) : value.toLocaleString('en-US');
  // Every Lighthouse column was taken under the same preset, and on the tablet rows that preset is the
  // mobile one - say which viewport and which emulation, not just the throttle.
  const hint = ['lcp', 'clsLab', 'fcp', 'tbt', 'si'].includes(col.key) && row.emulationLabel ? ' title="' + esc(row.emulationLabel) + '"' : '';
  return '<td class="num ' + cls + '"' + hint + '>' + shown + '</td>';
}

const LEVEL_WORDS = { same: 'unchanged', noise: 'within noise', possible: 'possible', signal: 'beyond noise', unknown: 'noise unmeasured' };
function fmtDelta(key, value) {
  if (value === null || value === undefined) return 'n/a';
  if (key === 'cls' || key === 'clsLab') return Number(value).toFixed(3);
  if (['perf', 'a11y', 'bp', 'seo'].includes(key)) return String(Math.round(value));
  return Number(value).toLocaleString('en-US');
}
function noiseTip(key, d) {
  const floor = DATA.noise[key];
  if (!Array.isArray(floor)) return 'the run-to-run noise of this metric was never measured, so the size of the change carries no judgement';
  if (floor[0] === 0 && floor[1] === 0) return 'this metric did not move at all between runs of unchanged code, so a change here is real';
  return 'run-to-run noise on unchanged code: p75 ' + fmtDelta(key, floor[0]) + ', p95 ' + fmtDelta(key, floor[1]);
}

function visible() {
  const device = document.getElementById('f-device').value;
  const type = document.getElementById('f-type').value;
  const text = document.getElementById('f-text').value.trim().toLowerCase();
  // The page columns stay visible under every tab: a Core Web Vitals tab whose rows have lost
  // their pathname is a list of numbers with nothing to act on.
  const cols = COLUMNS.filter((c) => !group || c.group === group || c.group === 'page');
  const rows = DATA.rows
    .filter((row) => (!device || row.device === device) && (!type || row.type === type) &&
      (!text || row.pathname.toLowerCase().includes(text) || (row.title ?? '').toLowerCase().includes(text)))
    .sort((a, b) => {
      const x = a[sortKey], y = b[sortKey];
      if (x === y) return a.pathname < b.pathname ? -1 : 1;
      if (x === null || x === undefined) return 1;
      if (y === null || y === undefined) return -1;
      return (typeof x === 'string' ? String(x).localeCompare(String(y)) : x - y) * sortDir;
    });
  return { cols, rows };
}

function draw() {
  const { cols, rows } = visible();
  const groups = [];
  for (const col of cols) {
    const last = groups[groups.length - 1];
    if (last && last.group === col.group) last.span += 1;
    else groups.push({ group: col.group, label: GROUPS.find((g) => g[0] === col.group)[1], span: 1 });
  }
  const head = '<tr class="groups">' + groups.map((g) => '<th colspan="' + g.span + '">' + esc(g.label) + '</th>').join('') + '</tr>' +
    '<tr class="cols2">' + cols.map((c) => { const k = c.sort ?? c.key; return '<th class="' + (k === sortKey ? 'sorted' : '') + '" data-key="' + k + '" mark="' + (sortDir < 0 ? '\\u25BC' : '\\u25B2') + '">' + esc(c.label) + '</th>'; }).join('') + '</tr>';
  document.querySelector('thead').innerHTML = head;
  document.querySelector('tbody').innerHTML = rows.map((row) => '<tr>' + cols.map((c) => cell(c, row)).join('') + '</tr>').join('');
  document.getElementById('count').textContent = rows.length + ' of ' + DATA.rows.length + ' rows';
  document.querySelectorAll('thead tr.cols2 th').forEach((th) => {
    th.onclick = () => {
      const key = th.dataset.key;
      if (key === sortKey) sortDir = -sortDir;
      else { sortKey = key; sortDir = key === 'pathname' || key === 'thumb' || key === 'moved' || key === 'fixes' || key === 'clsWhy' || key === 'inpCause' || key === 'trace' ? 1 : -1; }
      draw();
    };
  });
}

const tabs = document.getElementById('tabs');
// A tab for a column nothing ever filled is a click that shows an empty table. Both new groups depend on
// data an older run may not carry: no pinned baseline, or audit JSON written before the checks field.
const GROUP_HAS_DATA = {
  delta: () => DATA.rows.some((row) => row.baseline),
  checks: () => DATA.rows.some((row) => !row.checksAged),
};
const tabbable = (name) => !GROUP_HAS_DATA[name] || GROUP_HAS_DATA[name]();
tabs.innerHTML = '<button data-g="" aria-pressed="true">all columns</button>' +
  GROUPS.filter((g) => g[0] !== 'page' && tabbable(g[0])).map((g) => '<button data-g="' + g[0] + '" aria-pressed="false">' + esc(g[1]) + '</button>').join('');
tabs.querySelectorAll('button').forEach((button) => {
  button.onclick = () => {
    group = button.dataset.g;
    tabs.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    draw();
  };
});
['f-device', 'f-type', 'f-text'].forEach((id) => {
  document.getElementById(id).addEventListener(id === 'f-text' ? 'input' : 'change', draw);
});
draw();
</script>
</body>
</html>
`
}

/** Server-side classes for the static summary cards, mirroring the client's thresholds. */
function msClass(value, key) {
  if (value === null || value === undefined) return 'na'
  if (key === 'score') return scoreGrade(value)
  return grade(key, value)
}
function clsClass(value) {
  return grade('cls', value)
}

// `node scripts/survey-dashboard.mjs` re-renders the dashboard from the JSON already on disk.
// Worth having: the measurement costs forty minutes, the presentation should cost none, and a
// dashboard change you can only see by re-running the survey is a change nobody reviews.
const invokedDirectly = process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)
if (invokedDirectly) {
  const root = path.resolve(import.meta.dirname, '..', 'survey-results')
  // Before the first survey there is nothing to render, and "ENOENT while writing dashboard.html" is
  // a poor way to say so.
  if (!existsSync(path.join(root, 'data', 'vitals'))) {
    console.error(`survey-dashboard: no survey data in ${path.relative(process.cwd(), root)} - run \`npm run survey:all\` first.`)
    process.exit(1)
  }
  const runFile = path.join(root, 'run.json')
  const run = existsSync(runFile) ? JSON.parse(readFileSync(runFile, 'utf8')) : {}
  const baseline = path.resolve(import.meta.dirname, '..', 'survey-baseline')
  const built = buildDashboard({
    root,
    devices: run.devices ?? ['mobile', 'tablet', 'desktop'],
    meta: { startedAt: run.startedAt, finishedAt: run.finishedAt, durationMs: run.durationMs, baseURL: 'http://localhost:4173' },
    // The same baseline `scripts/survey.mjs` passes, or re-rendering by hand would quietly drop the
    // comparison section from a dashboard that had it a moment ago.
    baselineDir: existsSync(path.join(baseline, 'BASELINE.json')) ? baseline : null,
  })
  const s = built.payload.summary
  console.log(`dashboard: ${path.relative(process.cwd(), built.file)} rebuilt from the data on disk - ${s.rows} rows over ${s.pages} pages`)
  console.log(`  results: ${path.relative(process.cwd(), built.resultsFile)}`)
  console.log(`  ${s.fixes.map((fix) => `${fix.id} ${fix.pages}/${fix.pageTotal}`).join('  ')}`)
  if (s.causes.length) console.log(`  cls causes: ${s.causes.map((c) => `${c.phase} ${c.pages}/${s.pages}`).join('  ')}`)
  if (s.frameCauses.length) console.log(`  inp causes: ${s.frameCauses.map((c) => `${c.cause} ${c.pages}/${s.pages}`).join('  ')}`)
  for (const line of summaryLines(built.payload)) console.log(line)
  const t = s.traces
  if (t.recorded) {
    // The gap between produced and kept is the whole point of the keep-rule: every journey is traced,
    // only a bad one leaves a file. Under `BSTORE_SURVEY_TRACE=all` nothing is discarded, so say so.
    const discarded = Math.max(0, t.capturedBytes - t.bytes)
    console.log(
      `  traces: ${t.kept} kept (${fmtBytes(t.bytes)}) of ${t.recorded} recorded, ${fmtBytes(t.capturedBytes)} produced` +
        (discarded ? `, ${fmtBytes(discarded)} discarded` : ', every journey kept its file') +
        (t.wireBytes ? `, ${fmtBytes(t.wireBytes)} read back over CDP` : ''),
    )
  }
}

export { buildDashboard, readRows, summaryLines, TIMINGS }
