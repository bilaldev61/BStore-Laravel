/**
 * `npm run survey:all` - one command, every page, one dashboard.
 *
 * What it does, in order:
 *   1. regenerates `public/sitemap.xml`, because that file is the page list and a stale one measures a
 *      site that no longer exists (it needs the backend up, and warns rather than fails if it cannot);
 *   2. pins the run that is currently on disk into `survey-baseline/` if no baseline is pinned yet,
 *      since step 3 is what would otherwise destroy the "before" half of the next comparison;
 *   3. clears `survey-results/` so nothing from a previous run can be mistaken for this one;
 *   4. runs the Playwright survey spec for the requested devices, one page at a time, against a
 *      freshly built production preview (`npm run build && npm run preview`, never a reused server);
 *   5. renders `survey-results/dashboard.html` and `survey-results.json` from whatever was collected,
 *      compares them to the pinned baseline, and prints the same summary to the terminal. The JSON is
 *      the same data, for a program to read.
 *
 * Device flags:
 *
 *     npm run survey:all                        # mobile, the default
 *     npm run survey:all -- --tablet            # one device
 *     npm run survey:all -- --desktop --all     # all three, plus any --flag=value
 *
 * The `--` is not decoration. npm 12 rejects an unknown flag placed before it -
 * `npm run survey:all --tablet` fails with "Unknown cli flags" long before this script runs - so the
 * arguments have to be forwarded. The `npm_config_*` environment is still read as a fallback, because
 * older npm versions turned flags before `--` into environment variables instead, and a wrapper that
 * only worked on one npm version would be a wrapper people type around.
 *
 * `--limit=N` exists so the plumbing can be checked on three pages before someone waits the forty-plus
 * minutes a full census takes; `--dry-run` prints the plan; `--open` hands the dashboard to the default
 * browser when it finishes.
 *
 * Nothing here talks to a server that is not on this machine, and nothing is uploaded: Lighthouse
 * runs locally, the reports are written to a git-ignored folder, and the dashboard is a static file.
 */
import { spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, rmSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import { buildDashboard, summaryLines } from './survey-dashboard.mjs'

const FRONTEND = path.resolve(import.meta.dirname, '..')
// Not `test-results/survey`: Playwright clears its own output directory before every run, so a
// journey test started after this one would erase forty minutes of measurement. The census keeps a
// directory of its own, git-ignored like the test output it replaced.
const ROOT = path.join(FRONTEND, 'survey-results')
const ORIGIN = 'http://localhost:4173'
const DEVICES = ['mobile', 'tablet', 'desktop']

const argv = process.argv.slice(2)
// `+ 3` is the two leading dashes and the `=`: `--limit=3` starts its value at index name + 3.
const flagValue = (name) =>
  argv.find((arg) => arg.startsWith(`--${name}=`))?.slice(name.length + 3) ??
  ((value) => (value && value !== 'true' ? value : undefined))(process.env[`npm_config_${name}`])
const hasFlag = (name) =>
  argv.includes(`--${name}`) || process.env[`npm_config_${name}`] === 'true' || Boolean(flagValue(name))

const requested = DEVICES.filter((device) => hasFlag(device))
const devices = hasFlag('all') ? DEVICES : requested.length > 0 ? requested : ['mobile']
const limit = Number(flagValue('limit') ?? '0')
if (flagValue('limit') && (!Number.isInteger(limit) || limit < 1)) {
  fail(`--limit wants a positive integer (got "${flagValue('limit')}").`)
}

function fail(message) {
  console.error(`\nsurvey: ${message}\n`)
  process.exit(1)
}

// --- preflight -----------------------------------------------------------------

const sitemap = path.join(FRONTEND, 'public', 'sitemap.xml')
// Always regenerated, never only-when-missing. The sitemap is the page list, and a census that reads a
// stale one measures the site as it was when someone last thought to build it - which is exactly how a
// new route goes unnoticed for a month. `scripts/build-sitemap.mjs` takes a couple of seconds.
const hadSitemap = existsSync(sitemap)
console.log(hadSitemap ? 'survey: regenerating public/sitemap.xml so the census includes new pages' : 'survey: public/sitemap.xml is missing (it is generated, not committed) - building it now')
const made = spawnSync('npm', ['run', 'sitemap'], { cwd: FRONTEND, stdio: 'inherit', shell: process.platform === 'win32' })
if (!hadSitemap && !existsSync(sitemap)) {
  fail(
    `could not generate ${sitemap} (exit ${made.status}).\n` +
      'The generator reads the live catalog, so the backend has to be running:\n\n' +
      '    cd backend\n    .\\serve.ps1\n    cd ..\\frontend\n    npm run sitemap\n',
  )
}
if (made.status !== 0) {
  // There is a sitemap to read, just possibly not a current one. Measuring it beats refusing to run,
  // and the comparison section will name any page that turned up later.
  console.log(`survey: the generator exited ${made.status} - measuring the sitemap already on disk, which may not list the newest pages`)
}

const previewAlive = await fetch(`${ORIGIN}/`, { signal: AbortSignal.timeout(4000) })
  .then((response) => response.status)
  .catch(() => 0)

const plan = {
  devices,
  limit: limit || 'all pages in the sitemap',
  origin: ORIGIN,
  sitemap: 'public/sitemap.xml (regenerated now, not only when missing)',
  baseline: existsSync(path.join(FRONTEND, 'survey-baseline', 'BASELINE.json'))
    ? 'survey-baseline/ - this run will be compared against it'
    : existsSync(path.join(ROOT, 'data', 'vitals'))
      ? 'none pinned yet - the run on disk is snapshotted into survey-baseline/ first'
      : 'none, and nothing on disk to pin - the dashboard skips the comparison section',
  webServer: 'npm run build && npm run preview (always a fresh build, never a reused server)',
  config: 'playwright.survey.config.ts',
  spec: 'tests/browser/survey/pages.spec.ts',
  out: path.relative(FRONTEND, ROOT),
  // One trace per journey is recorded, and only a breached journey keeps its file: about 5.5 MB of JSON
  // each. `BSTORE_SURVEY_TRACE=0` turns the recording off (that is how its cost gets measured) and
  // `=all` keeps every file, which is how the save path gets checked without waiting for a bad page.
  traces: `Chrome performance trace per journey, kept where journey INP > 200ms or CLS > 0.1 (mode: ${process.env.BSTORE_SURVEY_TRACE ?? 'breach'})`,
}

console.log(`survey: ${JSON.stringify(plan, null, 2)}`)

if (hasFlag('dry-run')) {
  console.log('survey: --dry-run, nothing started')
  process.exit(0)
}

if (previewAlive) {
  fail(
    `${ORIGIN} is already answering, and this run must own it: the config refuses to reuse a\n` +
      'server it did not start, because measuring a preview that was built before the last change is\n' +
      'how a regression hides. Stop whatever is serving :4173 and run this again.',
  )
}

// --- run ------------------------------------------------------------------------

// The baseline is pinned before this folder is deleted, because `rmSync` below is exactly what would
// otherwise destroy the "before" half of the next comparison. It only ever fills an empty
// `survey-baseline/` - a baseline you already pinned is never replaced by a run, or it would follow the
// numbers instead of holding them still.
const BASELINE = path.join(FRONTEND, 'survey-baseline')
if (!existsSync(path.join(BASELINE, 'BASELINE.json')) && existsSync(path.join(ROOT, 'data', 'vitals'))) {
  console.log('survey: no pinned baseline exists, snapshotting the run that is on disk before it is cleared')
  const pinned = spawnSync(process.execPath, [path.join(FRONTEND, 'scripts', 'survey-baseline.mjs')], { cwd: FRONTEND, stdio: 'inherit' })
  if (pinned.status !== 0) console.log('survey: the snapshot failed - continuing, and this run will have nothing to compare against')
}

// Fresh every run, and only this folder: the survey writes nothing outside survey-results/.
rmSync(ROOT, { recursive: true, force: true })
for (const dir of ['data/vitals', 'data/audit', 'shots', 'reports', 'traces']) mkdirSync(path.join(ROOT, dir), { recursive: true })

const started = Date.now()
const cli = path.join(FRONTEND, 'node_modules', '@playwright', 'test', 'cli.js')
if (!existsSync(cli)) fail('Playwright is not installed here - run `npm install` in frontend/ first.')

const run = spawnSync(
  process.execPath,
  [cli, 'test', '--config=playwright.survey.config.ts', ...devices.map((device) => `--project=${device}-chromium`)],
  {
    cwd: FRONTEND,
    stdio: 'inherit',
    // One page at a time is already the default (helpers/settings.ts: workerCount() is 1 because
    // `php artisan serve` handles one request at a time); this makes it unambiguous even in a shell
    // that exports BSTORE_WORKERS.
    env: { ...process.env, BSTORE_WORKERS: '1', ...(limit ? { BSTORE_SURVEY_LIMIT: String(limit) } : {}) },
  },
)
const durationMs = Date.now() - started

const finished = new Date().toISOString()
writeFileSync(
  path.join(ROOT, 'run.json'),
  JSON.stringify({ startedAt: new Date(started).toISOString(), finishedAt: finished, durationMs, devices, exitCode: run.status, limit: limit || null }, null, 2),
  'utf8',
)

// --- report ---------------------------------------------------------------------

const built = buildDashboard({
  root: ROOT,
  devices,
  meta: { startedAt: new Date(started).toISOString(), finishedAt: finished, durationMs, baseURL: ORIGIN },
  baselineDir: existsSync(path.join(BASELINE, 'BASELINE.json')) ? BASELINE : null,
})
const minutes = (durationMs / 60000).toFixed(1)
const { summary } = built.payload

console.log(`\nsurvey: ${summary.rows} rows over ${summary.pages} pages on ${devices.join(' + ')} in ${minutes} min (playwright exit ${run.status})`)
console.log(`  averages by device:`)
for (const entry of summary.byDevice) {
  console.log(
    `    ${entry.device.padEnd(8)} ${String(entry.rows).padStart(3)} rows  perf ${pad(entry.perf)} a11y ${pad(entry.a11y)} bp ${pad(entry.bp)} seo ${pad(entry.seo)}` +
      `  LCP ${pad(entry.lcp, 5)}ms TBT ${pad(entry.tbt, 4)}ms CLS ${fmt(entry.cls, 3)} INP ${pad(entry.inp, 4)}ms TTFB ${pad(entry.ttfb, 4)}ms`,
  )
}
console.log('  5 worst rows:')
summary.worst.forEach((row, index) => {
  console.log(
    `    ${index + 1}. ${row.pathname} [${row.device}] risk ${row.risk}  perf ${pad(row.perf)} LCP ${pad(row.lcp, 5)}ms` +
      `  CLS lab ${fmt(row.clsLab, 3)} journey ${fmt(row.cls, 3)} INP ${fmtMs(row.inp)}${row.moved ? `  moved: ${row.moved}` : ''}`,
  )
})
console.log('  most common fixes:')
for (const fix of summary.fixes) {
  // Pages, not rows: a fix on all three devices of all 49 pages is one job of 49, and the
  // row count beside it says how many Lighthouse reports actually named it.
  const rows = fix.rows > fix.pages ? ` (${fix.rows} page+device rows)` : ''
  console.log(`    - ${fix.title} [${fix.id}] ${fix.pages} of ${fix.pageTotal} pages${rows}, ~${fix.ms} ms / ${fix.kb} KB each`)
}
// The pass/fail checks, the rows with no journey INP, and the change against the pinned baseline -
// printed by the same function the re-render entry point uses, so the terminal and the page agree.
for (const line of summaryLines(built.payload)) console.log(line)
// Why the layout moved and what the browser was busy with, from the journey rather than the lab.
if (summary.causes.length) {
  console.log('  why the layout moved (journey attribution, rows over CLS 0.1):')
  for (const cause of summary.causes) {
    console.log(`    - ${cause.phase}: ${cause.means} - ${cause.pages} of ${summary.pages} pages, worst CLS ${fmt(cause.worst, 3)}`)
    console.log(`      e.g. ${cause.example}`)
  }
}
if (summary.frameCauses.length) {
  console.log('  slow interactions blamed on a script (Long Animation Frames, rows over INP 200ms):')
  for (const entry of summary.frameCauses) {
    console.log(`    - ${entry.cause} - ${entry.pages} of ${summary.pages} pages, worst INP ${entry.worstInp}ms`)
    console.log(`      e.g. ${entry.example}`)
  }
}
{
  const t = summary.traces
  // Rows written before the CDP byte counter existed carry no wire total, so it can legitimately be
  // zero for a run that did transfer traces - say nothing rather than report zero bytes moved.
  const wire = t.wireBytes ? `, ${mb(t.wireBytes)} read back over CDP` : ''
  console.log(
    `  traces: ${t.kept} kept (${mb(t.bytes)}) across ${t.pages} of ${summary.pages} pages, from ${t.recorded} journeys recorded;` +
      ` ${mb(t.capturedBytes)} of trace JSON produced${wire}`,
  )
  if (t.kept) console.log(`    open one in Chrome DevTools > Performance (survey-results/${t.dir})`)
}
console.log(`\ndashboard: ${path.relative(FRONTEND, built.file)}`)
console.log(`results:   ${path.relative(FRONTEND, built.resultsFile)} (same numbers, shaped for a program)`)

if (hasFlag('open') && process.platform === 'win32') {
  spawnSync('cmd.exe', ['/c', 'start', '', built.file], { stdio: 'ignore' })
}

process.exit(run.status ?? 0)

function pad(value, width = 3) {
  return value === null || value === undefined ? 'n/a'.padStart(width) : String(value).padStart(width)
}
function fmt(value, digits) {
  return value === null || value === undefined ? 'n/a' : Number(value).toFixed(digits)
}
function fmtMs(value) {
  return value === null || value === undefined ? 'n/a' : `${value}ms`
}
function mb(bytes) {
  return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`
}
