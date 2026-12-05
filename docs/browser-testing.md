# Browser testing and performance auditing

Playwright drives the storefront as four simulated visitors across three device profiles, and
Lighthouse audits the same build on the routes those visitors take. Both run entirely on this
machine: no account, no token, no vendor, no data leaves the laptop. This document is the
contract between the two instruments: what runs, where it is measured, and what it is allowed to
touch.

```
Playwright          -> executes browser journeys (behaviour, plus a same-build Web Vitals read)
Lighthouse         -> audits those routes under simulated mobile network and CPU
```

They are not interchangeable, and neither replaces the other. Playwright's collector answers
"what did this journey experience on this machine"; Lighthouse answers "why, and what would the
fix be worth", because it throttles instead of flattering your laptop and every failing audit
carries a saving in ms and KB. See §7.

This is **not** load testing. Nothing here simulates concurrent users, and no k6, Grafana,
Prometheus or self-built metrics pipeline is part of the design.

---

## 1. What the project actually is

Verified by reading the code, not assumed:

| Layer | Finding |
| --- | --- |
| Storefront | React 19 SPA, TypeScript, Vite 7 (`frontend/`), served on `http://localhost:5173` |
| Routing | `react-router-dom` v7 in `frontend/src/App.tsx`; every page is a client route |
| Backend | Laravel 13 API under `/api/v1` (`backend/routes/api.php`), served on `:8000` |
| Blade | Only `backend/resources/views` for the `/admin` panel. The public site never renders Blade |
| Public pages | `/`, `/products`, `/products/{slug}`, `/cart`, `/wishlist`, `/about-us`, `/contacts`, `/login`, `/register` |
| Enquiry form | One, `frontend/src/features/site/contact-form.tsx`, POSTs to `/api/v1/contact` |
| Existing monitoring | None. No analytics, no RUM, no performance script was present |

Two consequences for the brief:

1. There is **no shared Blade layout** for the storefront. The equivalent is
   `frontend/index.html`, which matters if you ever *do* want a measurement script on every page:
   it is the one file the SPA cannot avoid. Nothing is injected there now - the storefront ships
   no monitoring code at all, and `frontend/vite.config.ts` is a plain Vite config.
2. The "property listings / property detail / search filters" of the brief are this app's
   **product catalog**: `/products` with `?search=`, `?category=`, `?sort=`, `?page=`, and
   `/products/{slug}`.

Things the brief asked for that this application does not have, and were therefore *not*
invented:

- **No image gallery or lightbox** on the product page. There is one `RemoteImage` that swaps
  when you pick a variant, so journey 3 exercises the variant switch instead of a nonexistent
  gallery.
- **No add-to-cart button on catalog cards.** Clicking a card *navigates* to the product page;
  only the detail page's buy button POSTs to `/cart/items`.
- The header search **drops the active sort** (`site-header.tsx:109` navigates to
  `/products?search=…` with no other params). Journey 02 asserts that behaviour rather than
  working around it.

---

## 2. Layout

```
frontend/
  playwright.config.ts              dev-server target (Vite on :5173)
  playwright.preview.config.ts      production-build target (vite preview on :4173)
  playwright.audit.config.ts        the same, with the Lighthouse pass switched on
  playwright.survey.config.ts       every page in the sitemap, one row per page per device (§7)
  tests/browser/
    tsconfig.json                   types for the suite only
    config.ts                       the config factory all three entry configs share
    global-setup.ts                 safety gate + environment probe
    fixture.ts                      the `journey` fixture (auto: vitals, page errors, API accounting)
    devices/profiles.ts             desktop / mobile / tablet descriptors
    fixtures/test-data.ts           synthetic form values + the copy asserted against
    fixtures/urls.ts                route table mirrored from src/App.tsx
    helpers/settings.ts             every BSTORE_* switch, in one file
    helpers/nav.ts                  gotoReady, scrolling, header/drawer/category panel
    helpers/catalog.ts              search, sort, category filters, URL/grid agreement
    helpers/product.ts              open a listing, read its title
    helpers/forms.ts                enquiry form + the write gate
    helpers/vitals.ts               local LCP/INP/CLS/FCP/TTFB collector, with attribution (advisory)
    helpers/trace.ts                Chrome performance trace over CDP, kept only for bad journeys (§7)
    helpers/audit.ts                Lighthouse as a library, driven by Playwright's Chromium
    helpers/sitemap.ts              the survey's page list, read from public/sitemap.xml
    helpers/throttle.ts             the backend's 60 requests/minute, handled not fought
    journeys/01-homepage.spec.ts    Visitor 1
    journeys/02-search.spec.ts      Visitor 2
    journeys/03-product-detail.spec.ts  Visitor 3
    journeys/04-enquiry.spec.ts     Visitor 4
    journeys/05-performance.spec.ts Web Vitals per profile + the Lighthouse audit
    survey/pages.spec.ts            the census: vitals, Lighthouse and a thumbnail for every page
  scripts/survey.mjs                `npm run survey:all` - build, preview, run, render, summarise
  scripts/survey-dashboard.mjs      renders dashboard.html and survey-results.json from the data on disk
```

No application source file is part of the measurement. The storefront is instrumented by the
suite from outside (`addInitScript`), so nothing that ships to a visitor exists because of these
tests.

`npm run test:browser:report` opens the HTML report; each test carries annotations for its
device, its local Web Vitals and its API spend, plus one `lighthouse - <route>` block per
audited route on an audit run.

---

## 3. Running it

### Prerequisites

The suite never starts the backend. `backend/serve.ps1` refuses to join an already-bound port,
and a second server quietly disagrees about configuration, so you start it yourself:

```powershell
cd d:\2024\BStore\backend
.\serve.ps1                                  # http://localhost:8000
```

```powershell
cd d:\2024\BStore\frontend
npm install
npm run test:browser:install                 # playwright install chromium
```

The Vite dev server is started by Playwright's own `webServer` block (`reuseExistingServer:
true`, so a dev server you already have is reused).

### Exact commands

From `d:\2024\BStore\frontend` (PowerShell: separate statements with `;`, not `&&`):

```powershell
npm run test:browser:desktop                 # mobile profile:  --project=mobile-chromium
npm run test:browser:mobile                  # tablet profile:   --project=tablet-chromium
npm run test:browser:tablet                  # all three:        npm run test:browser
```

Production build, which is the run whose numbers describe the code you would actually ship:

```powershell
npm run test:browser:preview                 # builds, serves :4173, runs all three profiles
npm run test:browser:audit                   # the same build, plus a Lighthouse pass per route
```

The audit is its own command rather than part of every run: it takes its own build plus about a
minute per profile, and 95% of the time you want to know whether the app *works*, not why it is
slow. §7 covers what it produces.

The census over every page, when you want to know what to fix first rather than whether the app is
still green:

```powershell
npm run survey:all                     # every sitemap page, mobile profile
npm run survey:all -- --tablet         # or --desktop
npm run survey:all -- --all            # all three, ~45 minutes, 147 rows
npm run survey:all -- --mobile --limit=3 --open    # check the plumbing before committing to an hour
npm run survey:baseline                # pin the run on disk as the "before" half of a comparison
npm run survey:baseline -- --status    # what is pinned, and when it was measured
```

`survey:all` runs `npm run sitemap` itself before anything else (§7), and pins a baseline first if the
folder holds a run and `survey-baseline/` holds none, so the 45 minutes you are about to spend cannot
destroy the only "before" you had.

The `--` before a flag is not decoration: npm 12 rejects an unknown flag placed before it, so
`npm run survey:all --tablet` dies with "Unknown cli flags" before the wrapper ever runs. Older npm
versions turned those flags into `npm_config_*` variables, which the wrapper still reads as a
fallback, so both spellings work and only one of them is documented as correct.

A run leaves three kinds of thing in `survey-results/`: `dashboard.html` to read, `survey-results.json`
to parse (§7), and the expensive raw data behind both - Lighthouse reports, thumbnails, and a Chrome
performance trace for the journeys that were bad enough to earn one (§7).

It writes only to `survey-results/` and no measured number can fail it - only a broken run can
(a route that errored, a page that hit the limiter, a missing report). §7's "Surveying every page"
covers what one row contains and why the gate stays separate.

One journey, one profile:

```powershell
npx playwright test journeys/02-search.spec.ts --project=mobile-chromium
```

Static checks (no browser):

```powershell
npm run test:browser:types                   # tsc -p tests/browser/tsconfig.json
npm run test:browser:report                  # show the last HTML report
```

Against a staging deployment instead of localhost (see §6 for the two confirmations this
requires):

```powershell
$env:BSTORE_TARGET = 'custom'
$env:BSTORE_BASE_URL = 'https://staging.example.com'
$env:BSTORE_ALLOW_REMOTE = '1'
$env:BSTORE_CONFIRM_NOT_PRODUCTION = 'staging'
npm run test:browser
```

Turn the flags off again afterwards (`Remove-Item Env:BSTORE_ALLOW_REMOTE`), because a stale
environment variable is how an automated run ends up pointed at the wrong host.

---

## 4. Device profiles

`tests/browser/devices/profiles.ts`. Emulated profiles, not physical devices: Playwright sets
viewport, scale factor, touch surface and user agent, and Chromium applies the same CSS media
rules a real device would. **No network throttling** is configured in the journeys - a throttled
run on a shared laptop measures that laptop's contention rather than the storefront, so it is
reproducible, and a fake-slow localhost is not the field either. The throttled numbers come from
the Lighthouse pass instead, which uses *simulated* throttling and is therefore both slow and
reproducible (§7).

| Project | Viewport | dsf | touch | isMobile | Chrome |
| --- | --- | --- | --- | --- | --- |
| `desktop-chromium` | 1920 x 1080 | 1 | no | no | desktop header + category bar |
| `mobile-chromium` | 390 x 844 | 3 | yes | yes | bottom bar + slide-in drawer |
| `tablet-chromium` | 820 x 1180 | 2 | yes | no | desktop header + category bar |

Two deliberate departures from stock Playwright descriptors:

- Mobile starts from `devices['Pixel 7']` rather than an iPhone descriptor, because the iPhone
  descriptors carry a WebKit browser type and this suite standardises on Chromium.
- 820 CSS px is wider than Tailwind's `sm` breakpoint (640 px), so a **tablet renders the
  desktop header** while still reporting a touch surface. Journeys branch on
  `profile.phoneLayout`, never on "not desktop means phone". `isMobile` stays false for the
  same reason: the mobile viewport-meta shrink would fight the layout the CSS actually
  produces.

---

## 5. Journeys

Every test gets its own browser context, so `sm_token`, `sm_cart_session`, the wishlist and
cookies never cross between journeys.

| # | Visitor | What it does | What it refuses to do |
| --- | --- | --- | --- |
| 01 | Homepage | load, banner carousel dots/arrows, full-page wheel scroll, Back to top, theme toggle (localStorage only), then the navigation this viewport ships: desktop category panel -> drill-down, phone drawer -> Menu/Categories tabs | never submits anything |
| 02 | Search | type a term derived from a real product name, Enter, assert the grid matches the API's `meta.total`, sort, filter by category, share/reload a filtered URL, Clear search | asserts the documented "search drops the sort" behaviour instead of hiding it |
| 03 | Product detail | open a card, read title/price, switch variant (radio + colour + offer), watch the image and price change, follow a recommendation, breadcrumb back | add-to-cart unless `BSTORE_ALLOW_WRITE_OPS=1` |
| 04 | Enquiry | `/contacts`, all three client-side validation branches, fill RFC 2606 `example.com` test data, then build a valid POST and **abort it at the network layer** | never creates a `ContactMessage` row, unless `BSTORE_ALLOW_ENQUIRY_SUBMIT=1` **and** the origin is local |
| 05 | Performance | run the homepage journey, scroll and click, then read back the five metrics the page recorded; on an audit run, Lighthouse each key route and list the failing audits with their savings | never demands a number the browser cannot produce (INP) or a score that moves for unrelated reasons |

Selectors are roles, labels and aria attributes - the app has no `data-testid` hooks, and
adding them purely for tests was judged not worth the surface area. The one CSS selector used
is `header`/`footer` scoping, because `nav[aria-label="Product categories"]` is rendered in
both.

---

## 6. Configuration switches

`tests/browser/helpers/settings.ts` reads all of them; nothing is guessed silently.

| Variable | Default | Effect |
| --- | --- | --- |
| `BSTORE_TARGET` | `dev` | `dev` (:5173), `preview` (:4173, production build), `custom` (staging URL) |
| `BSTORE_BASE_URL` | - | the origin, **only** honoured with `BSTORE_TARGET=custom`; a conflict aborts |
| `BSTORE_API_URL` | `http://localhost:8000/api/v1` | the API global-setup probes before any browser starts |
| `BSTORE_WORKERS` | `1` | parallel browsers (see the note below) |
| `BSTORE_API_BUDGET` | `60` | the requests/minute the suite paces itself against |
| `BSTORE_ALLOW_WRITE_OPS` | off | click add-to-cart (local origins only) |
| `BSTORE_ALLOW_ENQUIRY_SUBMIT` | off | really POST `/contact` (local origins only) |
| `BSTORE_ALLOW_REMOTE` | off | permit a non-local origin at all |
| `BSTORE_CONFIRM_NOT_PRODUCTION` | - | must literally equal `staging` before a remote origin is accepted |
| `BSTORE_LIGHTHOUSE` | off | run the Lighthouse pass; set by `playwright.audit.config.ts`, not by the shell |
| `BSTORE_SURVEY_TRACE` | `breach` | survey traces: record every journey and keep the file where INP > 200 ms or CLS > 0.1 (`all` keeps each file, `0` records none) |

**Workers default to 1** because of the backend, not Playwright: `php artisan serve` is the
single-threaded built-in web server, so two contexts each asking for categories, banners,
products and recommendations on first paint queue behind one another until a fetch is
abandoned and the storefront shows its "Could not reach the server" card. `fullyParallel` is
on, so `BSTORE_WORKERS=2` spreads by test rather than by file and still finishes in one pass.

Writes and enquiry submissions are refused on a remote host **even when explicitly requested**,
so a run cannot add rows to a database someone else is measuring. The gate is
`checkSafetyGuards()` in `global-setup.ts`, which aborts the whole run before a browser opens.

### `survey.config.mjs` - which site this is

Every variable above says *how* to measure. None of them says *what* is being measured. That is
`frontend/survey.config.mjs`, and it is the only file in the tool that knows: the origin, the ports,
the serve commands, where the page list comes from, how a pathname is classified, the one click INP
is taken from, the readiness selectors, the viewports, the rate limit the suite paces against, the
noise floors, the output directories, the `BSTORE_` env prefix and the words printed on the dashboard.
No file under `tests/browser/` or `scripts/` names a port, a product path, a selector or the word
BStore a second time.

It is `.mjs` rather than `.json` because a number nobody can justify is a number nobody will trust,
and the justification is a comment. It is one file rather than a folder because the seam is the point:
one file to read, one file to edit, and a whole site switch fits in a diff. Every key has at least
one real consumer - a field nobody reads is a field that was deleted.

To measure a site that is already being served (staging, a local WordPress), set `site.origin` and
the tool stops building and stops starting a web server; `pages.probe = null` and
`budgets.rateLimitPerMinute = 0` drop the catalog assumption and the pacing assumption; and
`journey.ready.gridSelector = null` makes the product-grid wait fall back to a bounded
`networkidle`. The header of the config file carries a worked example of exactly that edit, plus the
list of what it does *not* buy you - chiefly that `noise` is this machine's spread on this site and
has to be re-measured before it can be quoted about another one.

---

## 7. The Lighthouse pass

### Why both instruments

Playwright can already emit Core Web Vitals - `helpers/vitals.ts` does, in about ninety lines -
so the honest question is what Lighthouse adds. Four things, none of them the number itself:

1. **Throttling.** The collector measures localhost on an unthrottled desktop CPU: LCP in the
   300-1700 ms band, TTFB under 10 ms. Lighthouse runs the same URL against a simulated slow
   mobile connection and a 4x CPU slowdown, which is the closest a laptop can get to what a
   real phone on a real network sees. A 500 ms LCP here can be a 4 s LCP there.
2. **Diagnosis, not measurement.** A CLS of 0.317 tells you something is wrong. Lighthouse v13
   states the fix as *insights* - `render-blocking-insight`, `image-delivery-insight`,
   `font-display-insight`, `duplicated-javascript-insight`, `cls-culprits-insight`, and fourteen
   more - each carrying an estimated saving on LCP, TBT or CLS. That is the half Playwright never
   had. (§9 item 9 covers a trap in how v13 weights them, which will bite anyone who filters on
   `weight`.)
3. **The rest of the audit surface.** Accessibility and best-practices categories alongside
   performance, and the things a journey cannot see because it never renders them: unused
   JavaScript, cache lifetimes, image delivery, main-thread work, contrast, label semantics.
4. **Reproducibility without a service.** A score is attached to a commit and a build. Nothing
   has to be deployed, nothing needs a public URL or a valid certificate, and a fresh clone
   reproduces it. This is the wall a hosted lab scanner hits: its crawler cannot reach
   `localhost`, so a local project gets no lab numbers from it at all.

What Lighthouse cannot do is replace the journey: it navigates, records, and leaves. It never
searches, switches a variant or fills a form, so it cannot tell you that a *flow* broke - and
it does not fail your build on an uncaught exception unless you add that yourself (see the
`pageerror` note in §8).

### How it is wired

`tests/browser/helpers/audit.ts`, using `lighthouse` and `chrome-launcher` as ordinary
devDependencies. It is a library call inside a Playwright test, not a CLI invoked by hand:

```ts
const chrome = await launch({ chromePath: chromium.executablePath(), chromeFlags: ['--headless', '--disable-gpu'] })
const result = await lighthouse(url, { port: chrome.port, /* ... */ }, formFactor === 'desktop' ? desktopConfig : undefined)
```

The decisions worth knowing, each of which is a deliberate departure from "just run Lighthouse":

| Choice | Why |
| --- | --- |
| Chrome binary = `chromium.executablePath()` | Playwright's Chromium **is** a Chrome for Testing build, so Lighthouse audits the same engine the journeys run in and the repo stays a single browser install. Lighthouse's own default is to go find a system Chrome, which may be a different major version or absent. |
| One `launch()` for all routes | Process startup dominates. A fresh Chrome per route would triple the run for no extra signal; each route is still a fresh Lighthouse navigation, so nothing carries over. |
| `screenEmulation` from `devices/profiles.ts` | Lighthouse v13's own mobile default is a Moto G Power at 412x823 @ dsf 1.75 (`core/config/constants.js`). Our mobile profile is 390x844 @ 3, and Tailwind's breakpoints are what the profile claims to exercise - auditing a different geometry than the journeys use measures a layout nobody visits. |
| `formFactor`: `desktop` -> desktop, `mobile` **and `tablet`** -> mobile | Lighthouse has two buckets, not three. An 820 px tablet renders the desktop layout (`isMobile: false`, see §4) but stands for a mobile-class machine, and the desktop preset's 1x CPU would report a number nobody on a tablet will ever see. A judgement call, recorded as one. |
| `throttlingMethod: 'simulate'` | The default, and kept explicitly. Real (`devtools`) throttling on a shared laptop makes every run measure a different machine; simulation gathers at full speed then models the slow network, so the number is comparable across runs. |
| `onlyCategories: ['performance', 'accessibility', 'best-practices']` | Drops the `seo` and `pwa` sets, which are about how a site ranks and installs rather than how this storefront performs. |
| HTML report written to `test-results/lighthouse/` | That is the artefact a human opens - it has the filmstrip, the waterfall and the expander for every audit. Git-ignored, so it never lands in a commit. |

The product-detail route is the reason this lives in a Playwright test rather than a config file:
the catalog is seeded data, so the slug has to be read off a card at runtime
(`firstProductSlug`). Playwright finds the URL, Lighthouse audits it.

### What a run prints

Per route, one annotation (`formatAudit`), plus the HTML file:

```
homepage (http://localhost:4173/) - perf 89/100, LCP 3427ms, CLS 0, TBT 164ms, FCP 1603ms, SI 1780ms
  conditions: mobile · 390x844 @3x · simulate 150ms/1638.4kbps/cpu 4x
  other categories: accessibility 93, best-practices 100
  lost points: Use efficient cache lifetimes [838 KB] | Improve image delivery [638 KB] | Render-blocking requests [1153 ms] | Reduce unused JavaScript [150 ms, 44 KB] | LCP request discovery (no estimate) | Network dependency tree (no estimate) | +3 more in the report
  report: D:\2024\BStore\frontend\test-results\lighthouse\mobile-root.html
```

Verbatim from a run on this machine (§10 has the whole table). Three formatting decisions in that
`lost points` line, all of them learned the hard way:

- it is called **lost points**, not "to fix", because the list is the audits that scored below 0.9 -
  not a promise that fixing them restores the score, and not necessarily in order of impact;
- a bracketed number is what Lighthouse says the fix is worth, and the two trailing tags say what a
  number is *not*: `(measured)` marks a figure offered as context with no saving attached (the
  `Max Potential First Input Delay` diagnostic), `(no estimate)` marks an audit that names work
  without pricing it. Showing `LCP request discovery [no estimate] (no estimate)` - which is what
  the first version printed - reads like a parsing failure rather than a finding;
- it stops at six and says `+3 more in the report`. The annotation is a summary; the HTML file below
  it has every audit, the filmstrip and the waterfall.

The `conditions` line is read back out of `lhr.configSettings` rather than hardcoded, so the
report states the throttling Lighthouse actually applied. If a future version changes the preset,
the annotation changes with it instead of quietly lying about the conditions.

### What is asserted, and what is only reported

Three metric budgets, asserted with `expect.soft` so one bad route still reports the other three:
LCP present, LCP, CLS, TBT.

| | Desktop profile | Mobile-class profiles |
| --- | --- | --- |
| Asserted | Google's published "good": LCP 2500 ms, CLS 0.1, TBT 200 ms | the same, except where a measured ratchet says otherwise |
| Result on this build | passes with room to spare (96-100 perf, LCP 658-1429 ms) | passes on the ratchet; LCP is 1.0-2.2x the published number across the five runs |

The ratchet lives in `RATCHET` at the top of `05-performance.spec.ts`, keyed by route, and it is a
deliberate compromise rather than a softening of the standard:

- **Why not assert 2500 ms everywhere?** Because then `npm run test:browser:audit` is red on every
  run until somebody fixes mobile LCP, and a command that is always red is a command nobody runs -
  the diagnosis in the annotations dies with the gate. A green suite that states its distance from
  the target keeps both.
- **Why not report without asserting?** A number no one is ever held to drifts. The whole point of
  §9 item 12 is that a test which never runs tells you nothing.
- **Where the numbers come from:** the worst of five full runs of this build, LCP and CLS rounded up
   about 10%, TBT 25-45%. That asymmetry is measured, not tidied: tablet product CLS read 0.196 in
   every single run, while tablet catalog LCP read 4773, 4834, 4805, 5478 and 4905 ms and mobile
   catalog TBT read 136, 126, 242, 159 and 191 - one unchanged app, disagreeing with itself about
   which side of the published 200 ms it is on. Simulated throttling takes the network's variance
   away and leaves the laptop's, which is roughly a tenth - so a ceiling set 5% above a sample fires
   red on an unchanged app, and that trains you to ignore red just as reliably as an always-red gate
   does.
- **One retry, here and nowhere else.** `retries: 0` is the suite-wide setting, because a functional
   journey that passes on the second attempt is a bug being hidden. A *measurement* that passes on
   the second attempt is noise being respected, which is a different thing - so the Lighthouse
   describe sets `retries: 1`. That is what lets the ceilings sit near the app's real performance
   instead of near its worst sample. A profile that breaches, then clears, reports as `flaky` rather
   than silently green, and the two attempts' numbers both stay in the report.
- **The rules that make it honest:** the published figure is printed in every assertion message and
   in a `budget (ratchet)` annotation on the passing run too, so the gap stays visible; a ratchet
   value only moves *down*, when the route that carries it improves; and a route absent from the
   table is held to Google's number.

Reported, never asserted: the performance score itself, and the accessibility /
best-practices scores. A performance score is a weighted blend of five metrics (FCP 10, LCP 25, TBT
30, CLS 25, SI 10 - `default-config.js`) and it moves for reasons that have nothing to do with this
storefront - turning it into a gate would train you to ignore the findings that actually matter. The
failing audits are listed with their savings for the same reason: they are a work queue, not a
verdict.

Soft assertions still fail the test at the end of the run. If a route breaches its budget, the audit
run is red - which is the point of running it - but you get all four routes' numbers on the way
there rather than the first one's stack trace.

### What this gives up, and how to get it back

Dropping the hosted RUM vendor removes exactly one capability: **field data**. Everything in this
document measures a browser this machine launched, which means:

- it is one device, one network, one location, and a cold cache unless a journey warms it;
- the p75 across your real visitors is not something a local tool can produce, because your real
  visitors are not on this machine;
- **INP is a floor here, not a field measurement** - Chromium's Event Timing reports an interaction only
  once its duration reaches the observer's `durationThreshold`, and the spec clamps that value to 16 ms
  with reported durations quantised to 8 ms. `helpers/vitals.ts` asks for 16; the 40 it asked for
  earlier was chosen on the belief that nothing smaller is ever delivered, which is false - the mobile
  `/about-us` theme click measures 32 ms on the production build and was simply absent from that run.
  A row with no INP now names its own floor instead of printing `n/a` (§9 item 4). Lighthouse covers
  that ground as TBT under a 4x CPU slowdown instead.
- nothing accumulates: there is no trend line, no alert when a deploy regresses mobile LCP, and
  no record of what a visitor in another country experienced.

If field data ever becomes a requirement, the honest options are a hosted RUM product (which needs
a public URL and spends a monthly page-view allowance on your own traffic), the
[Web Vitals JavaScript library](https://github.com/GoogleChrome/web-vitals) POSTing to an endpoint
you own (which is a metrics pipeline you build and keep, and the brief ruled a self-built collector
out), or Chrome User Experience Report, which describes origin-level traffic and therefore needs
the site to be public and have visitors. None of the three is a test suite, and this document will
not pretend otherwise.

### Running it

```powershell
npm run test:browser:audit                     # all three profiles, four routes each
npx playwright test --config=playwright.audit.config.ts journeys/05-performance.spec.ts --project=mobile-chromium
```

The npm script narrows the run to `journeys/05-performance.spec.ts`: the four functional journeys
add nothing to an audit and would cost another seven minutes. The Web Vitals test in the same file
*does* run beside it, as a same-build cross-check, so one report carries both the unthrottled and
the throttled number for the same routes.

Only the `BSTORE_LIGHTHOUSE` flag turns the audit on, and `playwright.audit.config.ts` sets it
through the config factory rather than the npm script assigning an environment variable, because
every shell has its own syntax for that and only one of them is not shell-specific. On a plain
`npm run test:browser:preview` the audit test reports `skipped: run
'npm run test:browser:audit' for the Lighthouse pass`, so it cannot silently disappear from a run.

The preview `webServer` block always rebuilds, so the audited `dist/` is the one your working tree
produced. `test.setTimeout(900_000)` covers the whole set; a timeout there would throw away an
entire audit run's worth of information, which is the expensive artefact of the session.

### Verifying it is really wired

Three things have to be true for a number to mean anything, and each has its own check:

- **The dependency resolved.** `npm ls lighthouse chrome-launcher` - both are devDependencies, so
  a `npm ci` on a fresh clone gets them without a flag.
- **Lighthouse audited the browser you think it did.** Every annotation prints its `conditions`
  line; `mobile · 390x844 @3x` there is the proof the profile geometry reached the audit rather
  than Lighthouse's own default being silently used.
- **The reports exist.** `test-results\lighthouse\*.html` - one per profile per route. An empty
  directory with a green test means the audit was skipped, not that it passed; the report says
  which, because a skipped test is not a passing test (§9 item 12).

If `chrome-launcher` cannot start the browser, the test throws rather than reporting a zero: a
missing Chrome looks identical to a catastrophically slow site otherwise, and the second is a
finding while the first is a broken run.

### Surveying every page

Four routes are the gate. `npm run survey:all` is the census: the same two instruments - Lighthouse
for the throttled lab number, `helpers/vitals.ts` for the unthrottled journey number - run over
every public page in the sitemap and land in one sortable HTML file.

```powershell
npm run survey:all -- --all
```

**Where the page list comes from.** `tests/browser/helpers/sitemap.ts` reads `public/sitemap.xml`
(the same file `npm run sitemap` generates from the live catalog and the same list robots.txt
serves), keeps pathnames, drops query-string variants like `/products?category=cameras` because
they are the same rendered page over different data, and drops every robots-disallowed prefix - the
account, order, vendor and admin surfaces - because a page a crawler cannot reach is not a page a
visitor can be slow on. It reads synchronously at collection time, before the first `test()`, which
is the only moment Playwright allows a test to be declared, and the run prints what it dropped:
`49 pages from public\sitemap.xml, dropped 0 query-string variants, dropped 0 login-only paths`.
A missing sitemap is generated first; if it cannot be generated the run stops rather than
measuring nothing.

`scripts/survey.mjs` regenerates that file on every run rather than only when it is missing. The
sitemap is the page list, so a census reading a stale one measures the site as it was the last time
someone remembered to build it - which is how a new route stays unmeasured for a month. The generator
takes a couple of seconds against the running backend; if it fails and an older sitemap is on disk,
the run says so and measures that rather than refusing to start.

**What one row holds.** Per page × device: the four Lighthouse categories (the `'seo'` added to
`onlyCategories` is the whole cost to the shared helper - the gate asserts on metrics, not
categories, so its verdict cannot move), LCP / FCP / TBT / Speed Index and the top three fixes with
their estimated savings; then from the journey pass INP, the full CLS including what shifted while
scrolling, the element that moved, and TTFB; plus a 320 px thumbnail and a link to that page's full
Lighthouse HTML report. The dashboard sorts on any column, worst first by default, groups the
columns into Core Web Vitals / Performance / Accessibility / Best Practices / SEO, filters by device
and by page type, and colours each cell against Google's published cut-offs - with `n/a` for
whatever was not measured, because an unmeasured metric rendered green is a lie with better manners.

**Naming the cause, not just the number.** A red INP cell says a click was slow; it does not say whose
fault it is. A CLS cell says a layout moved; it does not say what moved, when, or because of what. Two
more browser APIs are collected during the same journey and both land in the dashboard's `cause` column
group:

- **Long Animation Frames** (`long-animation-frame`) report every turn of the event loop slower than
  50 ms and each script that ran inside it, with its `sourceURL` and `sourceFunctionName`. The journey's
  worst interaction is matched to the frame that overlaps it, and that frame's heaviest script becomes
  the row's blame, copied out of the census log:
  `INP 160ms (click on svg.lucide.lucide-moon) = input delay 13ms + handling 2ms + next paint 145ms,`
  `caused by about 40ms of script in a 63ms frame, with no call the browser would name - open the trace`
  `to see what ran [63ms frame]`. Splitting INP into delay / handling / next paint is what makes it
  actable - 2 ms of handling says the handler is innocent and something else held the queue - and the
  blame is only asserted when a frame really overlaps the interaction, because a long frame during
  hydration is a load problem, not an INP one. Across the 147 journeys that rule decided **16 blamed**,
  **130 said `no long animation frame overlapped it`**, and one had no interaction to blame anything on.
  Where an overlapping frame is render-dominated instead of script-dominated the row gets a third
  sentence - `browser rendering, not script: Nms of style, layout and paint in a Nms frame` - which this
  build has never printed, because no click here landed on a frame whose rendering outweighed its
  script.

  The 16 blames named no function, and that is worth stating rather than smoothing over: each of those
  overlapping frames reported script *time* with an empty script list, so there was nothing to name. The
  same 147 journeys did record **375 scripts that Chromium named** (`Qe()` in `index-BLZ2qqjN.js` on the
  build, `performWorkUntilDeadline` in `react-dom_client.js` on the dev server), so the code will print a
  name when the blamed frame has one - it just never found one on the frame that overlapped a click. That
  is the honest boundary of LoAF, and the reason both sentences above end by pointing at a trace file
  instead of pretending to know more.
- **Layout-shift sources**, against a timeline the collector keeps itself. Every image load, font
  application, DOM insertion, scroll sample and press is marked with a timestamp as it happens, and a
  shift is attributed to the most causal mark within 1.5 s: an image, a font or an insertion wins over a
  scroll mark, because those are causes while scrolling is only a condition, and the gap to every
  candidate is kept in `clsNear` so a reader can disagree with the ranking. The row then holds a
  sentence instead of a score, again from the census:
  `CLS 0.0030 a.inline-flex.shrink-0 "Beauty & Health" 0.8s in, at the top, before any scrolling, after`
  ` the page had settled (down 0px): Inter loaded - text reflowed when the webfont applied`.
  A font mark is either a family applying (`loadingdone`, which names it) or the end of font loading
  (`document.fonts.ready`, printed as `the last webfont finished loading`) - the second is a milestone
  rather than a face, and it is worded that way because the mark's text becomes the sentence's subject.
  The census sitting on disk predates that wording, so five of its rows still read `all fonts ready`.

  One ranking rule the census forced. The shifted element's own before/after rect is available, so a
  shift knows whether the element *resized* or was merely *pushed*. When its height changed by 32 px or
  more, an insertion outranks a webfont - because on this app the tablet footer shift is a 205-503 px
  height change, and no font swap moves a box half a screen. Every one of those 45 rows had a node
  insertion within 1.5 s that the old ranking lost to a font 209 ms away, so the site's headline defect
  was being blamed on Inter. The sentence now leads with the measured fact:
  `CLS 0.3163 footer.relative.mt-16 "Secure checkoutEncrypted payment" 1.4s in, at the top, before any`
  ` scrolling, after the page had settled (up 676px): its own box changed height by 503px - 1 node(s)`
  ` inserted, with no space reserved for it`.

The dashboard shows that as `CLS when` (milliseconds after navigation, scroll position, how far the
element moved, and which page stage it landed in: parsing / loading / settled), `CLS why` (the element
plus its cause), and `INP script (LoAF)`; the summary counts the causes across rows, since a column of
prose cannot be sorted. `clsStage` is stored as its own field for exactly that reason - `clsWhen` is the
sentence built from it. Attribution is observation, not measurement, and the JSON carries that as a
caveat rather than hiding it. Two gaps are filled rather than papered over: Event Timing hands back the
click with no element at all, because React has replaced the node the press landed on, so the
collector's capture listener records the element itself and `attributeInp` matches it back by timestamp
(§9 item 14); and a shift with nothing causal in range stays `unknown` and says so.

**A Chrome performance trace, kept only where it is worth the disk.** Where a page is genuinely bad the
useful artefact is not a number but a profile, so `helpers/trace.ts` opens a CDP session
(`context.newCDPSession(page)`), sends `Tracing.start` before the journey, `Tracing.end` after it, and
drains the stream handle the `tracingComplete` event reports through the `IO` domain. This is Chrome's
own main-thread flame chart - script evaluation, event handlers, style, layout, paint - and not
Playwright's trace viewer, which records actions and snapshots for debugging the test. The dashboard row
links the file and tells the reader where to take it: **open in Chrome DevTools > Performance** ("Load
performance profile"). There is no Playwright API for it and nothing was installed for it: `Tracing` and
`IO` are the DevTools protocol, which Playwright already exposes for Chromium.

Two of its decisions came from measuring on this machine rather than from a recipe:

- **Which categories.** `devtools.timeline`, `disabled-by-default-devtools.timeline` plus its `.frame`,
  `v8`, `blink.user_timing`, `user_timing`, `latencyInfo`, `RendererScheduler`. The
  `disabled-by-default-devtools.timeline` entry is load-bearing, not noise: it is the only category that
  emits `TracingStartedInBrowser` and `RunTask`, which is how DevTools builds the process tree and the
  main-thread task bars - without it the panel opens on an empty timeline, and four of the six category
  sets tried did precisely that. The wider set these were selected out of cost 13.4 MB on a `/products`
  journey and 53.9 MB on the homepage, which a 147-row census cannot carry, and `toplevel` alone was
  2.9 MB of browser-process mojo and watcher events. JS call stacks were dropped after two attempts:
  the `...timeline.stack` category emitted no `Sample` events with or without
  `traceConfig.enableSampling`, and `traceConfig` cannot be combined with `categories` at all, so
  chasing stacks meant giving up the timeline for nothing measured (§9 item 15). Function names come
  from Long Animation Frames instead, which is the other half of why a trace is a link and not
  something this suite parses.
- **How it crosses the wire.** `Tracing.start` asks for `streamCompression: 'gzip'` and Chrome honours
  it - 5,490,461 JSON bytes arrived as 357,268 in one probe, about 15x less - and the helper gunzips
  before writing, so the file on disk is plain JSON. DevTools opens compressed traces, but that support
  is not assumed; what a colleague finds in `survey-results/traces/` is a file they can drag in without
  reading this paragraph first.

Chrome traces every journey, because nothing can know in advance which one will be bad; the **keep** is
decided once the numbers exist and writes nothing otherwise. A file lands in `survey-results/traces/`
only where journey INP > 200 ms or journey CLS > 0.1 - Google's own "good" boundary, the same two bands
the dashboard colours against - which is the whole reason for the rule: measured here, a kept file is
3.9-4.4 MB, out of the 1.9-8.4 MB of JSON every single journey produced. Discarded traces are still
counted in the summary (`recorded`, `capturedBytes` and `wireBytes`
beside `kept` and `bytes`), because the honest price of the option includes the files it threw away.
`BSTORE_SURVEY_TRACE=0` skips the recording entirely, which is how that price got measured, and `=all`
keeps every file, which is how the save path was tested on pages too healthy to trigger it. A trace can
never fail a row: a ring-buffer overflow (`dataLossOccurred`), a missing stream or a stalled
`tracingComplete` is a note on the row instead.

**survey-results.json, for a reader that is not a person.** `dashboard.html` and
`survey-results/survey-results.json` are written by the same `buildDashboard` call from the same rows,
so they cannot disagree about a number. The file is schema `bstore-survey/1` and carries `tool` (which
command, and which instrument produced which column), `run`, `baseURL`, `thresholds`, `caveats` - the
lab-versus-journey and attribution-is-observation warnings sitting next to the numbers instead of only
on the page - `files` (where the reports, thumbnails and traces live), `summary` and `rows`.

`summary` is the prioritisation: `rows`/`pages`, `byDevice` (perf, a11y, bp, seo, LCP, TBT, CLS, INP,
TTFB per profile), `worst` (five rows with their mover, their cause and their trace), `fixes` (top
8, each with the page count that says whether it is a project task or trivia), `causes` and
`frameCauses` (the CLS phases and LoAF blames counted across rows, with an example sentence each), and
`traces`. `rows` is one object per page × device with every field the dashboard shows - the metrics, the
attribution (`clsAt`, `clsStage`, `clsWhen`, `clsPhase`, `clsCause`, `clsWhy`, `clsNear`, `clsMovedBy`,
`inpEvent`, `inpDelay`, `inpProcessing`, `inpPresentation`, `inpCause`, `inpFrameMs`), the top fixes,
the trace (`trace`, `traceBytes`, `traceCaptured`, `traceWire`) - plus the untouched `journey` and
`lighthouse` objects, which the HTML drops on purpose: embedding 147 full audit payloads would be a
several-megabyte page for a table that shows three lines per row.

So "which three tablet pages are worst and what should be fixed first" is a query rather than a
screenshot, and `node scripts/survey-dashboard.mjs` rebuilds both files from the data on disk when the
answer needs re-wording instead of re-measuring.

**Why it cannot be mistaken for the gate.** It writes only inside the git-ignored
`survey-results/` (§9 item 13 says why it is not in `test-results/`), and `journeys/05-performance.spec.ts`
is untouched: the four-route gate and its ratchet remain the only place a *number* decides whether a
run is green. Every assertion the census makes is about the run rather than the app - a rate-limited
page, a Lighthouse `runtimeError`, fewer rows than pages - so a slow page is reported, not failed, and
the dashboard is a prioritisation tool rather than a second gate.

**Why it survives its own length.** Forty-odd minutes is long enough to be interrupted, so each
route's result is written the moment it lands (the `onAudit` callback) rather than at the end: a
`runtimeError` on route 30 of 49 leaves 29 finished audits on disk instead of nothing. A truncated
run therefore still produces a dashboard, with `no Lighthouse report` on the rows that never got one,
and the row count is compared with the page count so a short run says so instead of looking
complete. One page at a time is the default and `BSTORE_WORKERS=1` makes it explicit, so the run
sits near 32 API calls/minute against the backend's 60 rather than tripping the limiter forty-nine
times.

**What it costs.** Measured on this machine, production build, one worker: two full `--all` runs took
42.2 and 43.3 minutes - 13.6-14.4 min per profile. The split inside each profile is about six minutes
of journey passes (49 pages: navigate, scroll, click, screenshot) and 7.5-8.1 minutes of Lighthouse
(≈ 10 s a route, four categories, cold cache every time). A single device is therefore a quarter of
an hour, which is what `--limit=3` is for when only the plumbing has changed.

Adding the attribution and the trace did not move the clock: the census that first recorded 147 traces
(R3 below) took 43.6 min, and the one that re-measured the site after the ranking fix (R4) took 45.0
min, against the 42.2 and 43.3 of R1 and R2, which had neither. What it did add is bytes - Chrome
produced **583 MB** of trace JSON across the 147 journeys, of which **43.7 MB** crossed CDP (gzip, 13x)
and the keep-rule wrote **46 files / 195 MB** to disk: 45 tablet pages over CLS 0.1 plus one mobile page
(`/products/sneakers`, 0.160). No INP breach earned a file, because no journey in any run has crossed
200 ms. That is the number to weigh before turning `BSTORE_SURVEY_TRACE=all` on for a full census, and
the reason `=0` exists: the journey measurements and the dashboard do not need the traces to be useful.

**What the full runs saw**, 49 pages × 3 devices, same build as §10's four-route table. Read it beside
that table, not instead of it: the gate answers "is the app still green", this answers "how wide is
the problem". Four `--all` runs were measured, labelled here **R1** (42.2 min), **R2** (43.3), **R3**
(43.6) and **R4** (45.0), because they are not equally informative: R1 and R2 ran before attribution
existed, so they can speak to a score or a count and never to a cause; R3 had the LoAF and CLS columns
on the ranking that has since been fixed; R4 ran after the resize rule and is the only run whose rows are
still on disk, so every sentence quoted below is R4's. R1's and R2's logs survived on disk
(`survey-run-1.log`, `survey-all.log`), which is where their counts come from; R3's did not.

- **LCP is the site, not a page.** Lab LCP exceeded the published 2500 ms on 49 of 49 mobile routes in
  R1, 48 of 49 in R2 and 49 of 49 again in R4; on tablet 49, 48, 49; on desktop never (worst 1555,
  2141, 1351 ms). R4's worst were 4840 ms mobile and 5507 ms tablet. The four-route table showed four
  breaches because it measured four routes, and the routes it left out were not better.
- **The tablet layout shift the gate sees once is the site's own footer.** `footer.relative.mt-16`
  (the "Secure checkout / Encrypted payment" block) is the top mover on 45 of 49 tablet journeys in R4
  and fills all five worst rows in R1 and R2. Lab CLS came in at 0.196 exactly on 10 tablet routes in
  R1, 17 in R2 and 22 in R4, 0.19 or worse on 21 in R1 and 32 in R2, worst 0.227, 0.228, 0.227 across
  those three runs. In R4 Lighthouse's own `Layout shift culprits` insight fired on 44 tablet rows and
  on no desktop or mobile row, which is exactly the set of tablet rows whose lab CLS crossed 0.1 (25 in
  R1, 34 in R2).
- **The journey pass scrolls, so it sees more than Lighthouse ever will.** Tablet journey CLS crossed
  0.1 on 45 of 49 pages in R1, R2 and R4 alike; how far past it goes is the unstable part - 10 pages
  over 0.25 with a worst of 0.345 in R1, none over 0.25 with a worst of 0.229 in R2, 1 page over with a
  worst of 0.318 in R4. Desktop stayed under 0.1 on every page in every run counted; mobile stayed under
  it in R1 (worst 0.078) and R2 (0.094) and crossed once in R4 (`/products/sneakers`, 0.160) - which is
  both the only non-tablet trace the census kept and proof that "45 of 49" is a measurement, not a law.
  Same machine, same build, unthrottled in all of them - the difference is the viewport, which is what
  §9 item 7 concluded from four routes and 49 now confirm.
- **Performance is not the only category with work, it is the only one with a price tag.** Best
  practices 100 on all 147 rows, accessibility 92-100, SEO 91-92 in R4 - and a 92 is not a quiet column,
  it is a named failing audit: `color-contrast` on 48 of 49 pages (144 rows) and `target-size` on 3 of 49
  (5 rows), with `meta-description` missing on 49 of 49 in SEO. Those counts come from the `checks` field
  `helpers/audit.ts` now harvests from all four categories, so the dashboard lists them beside the
  timings rather than leaving a 92 unexplained.
- **The fix list is one line long.** `render-blocking-insight` on 49 of 49 pages in every run, at a mean
  of 864 ms a row in R4 (862 in R1, 897 in R2) - and the mean hides the shape, since the unthrottled
  profile pays a median 356 ms while mobile pays 1060 and tablet 1074. Efficient cache lifetimes and
  image delivery each on 47 of 49 (~200 KB and ~150 KB); everything else on two pages.
  That is the same three items §10 names from four routes, now with the count that says whether they are
  a project task or trivia.
- **The census now names the cause as well as the page.** Counted over the breached rows only, R4's
  `why the layout moved` reads **content - 45 of 49 pages, worst journey CLS 0.318** and **font - 1 of
  49, worst 0.160**. R3, the same census one ranking fix earlier, reached the opposite verdict and
  blamed the tablet footer on Inter, because a webfont mark outranked a nearer node insertion whenever
  both were in range, and this site's shifted footer resizes by 205-503 px. That is the difference
  between changing the font strategy and reserving a height - two different tickets - which is the whole
  argument for ranking by what the element's own rect did (the resize rule above); R3's own counts are
  quoted nowhere here because its log was not kept. `frameCauses` is empty in every run: no journey
  produced an INP over 200 ms, so nothing has ever needed a LoAF blame.
- **INP names the interaction, not the busiest event.** 146 of 147 rows carry a value in R4;
  the exception is a mobile page whose single deliberate click finished under the 40 ms
  `durationThreshold` that run collected with (the collector asks for 16 now), and the row prints which
  floor it was rather than a bare `n/a`. Worst 160 ms desktop, 136 ms tablet, 96 ms mobile.
  `interactions` is 0 or 1 because the journey clicks exactly once - the hover and pointer-move entries
  the earlier definition folded in have no `interactionId` and are not interactions (§9 item 14). R2
  shows what folding them in cost: it logged a desktop row at exactly 200 ms (`/products/headphones-max`,
  "good", off a 31-"interaction" count), which is the boundary the trace keep-rule watches. It is still a
  floor, and §9 item 4's note about the collector's `durationThreshold` applies to every number in that
  column.

### What the dashboard does with a run

The census writes three things beside the metrics, all of them from data already collected - none costs a
minute of measurement.

**Failed checks by category.** `helpers/audit.ts` used to harvest findings from the performance category
only, which is why an accessibility score of 92 arrived with no explanation attached. It now walks the
audit refs of `accessibility`, `best-practices` and `seo` as well and stores the ones that failed -
`score < 0.9`, skipping `manual`, `notApplicable`, `error` and `informative` - into a `checks` array on
each audit row, with the audit id, its title, the score, its `displayValue` and up to three elements
blamed (`node.selector`, falling back to `node.path`). The dashboard groups them by category and counts
**distinct pages**, not rows, so the line reads `Document does not have a meta description - 49 of 49
pages (147 page+device rows)`; the same three figures on a `--all` run would otherwise triple every
count. A table column carries the same list per row.

R4's rows were written before the field existed, so they were not lost: every Lighthouse HTML report
embeds its full LHR as `window.__LIGHTHOUSE_JSON__`, and `node scripts/survey-baseline.mjs
--backfill-live` (or the same code path while snapshotting) extracts `checks` from `reports/*.html` into
the JSON. That is how the three counts quoted above - `meta-description` 147 rows / 49 pages,
`color-contrast` 144 / 48, `target-size` 5 / 3 - describe the run that was already measured. A row whose
report is gone is counted as "no check data" and the dashboard says so rather than showing a clean list.

**A stated INP floor.** A null INP used to render as `n/a`, which is how a missing measurement gets read
as a fast page. The collector records the `durationThreshold` it used (`inpFloor`), and the row now
prints `the click finished under the 40 ms Event Timing floor, so no entry was delivered`, or
`no click registered`, depending on which happened. Rows written before the field existed are read as
the 40 ms that was in force then, not the 16 in the code today.

**The viewport label.** The tablet rows are run through Lighthouse's *mobile* preset at an 820x1180
viewport, which reads as a bug when the hover text says `mobile · 820x1180 @2x`. The dashboard renders
`tablet viewport, mobile emulation: 820x1180 @2x · simulate 150ms/1638.4kbps/cpu 4x` on every Lighthouse
column; `helpers/audit.ts` keeps storing its own machine-readable order.

### Comparing a run against the baseline

`npm run survey:baseline` copies `survey-results/data`, `survey-results.json` and `run.json` into
`survey-baseline/` - outside `survey-results/`, because `scripts/survey.mjs` deletes that folder at the
start of every run and would otherwise destroy the "before" half of the comparison. The baseline is
pinned: a survey run compares against it and never replaces it (`--force` re-pins, `--status` reads).
`survey.mjs` takes the snapshot itself if none exists and the disk has a run to snapshot.

`compareRuns` in `scripts/survey-dashboard.mjs` joins the two runs by `device|pathname` through the same
`readRows`, so both sides carry identical fields, and writes a per-row `baseline` object into the
HTML rows and `survey-results.json`. Summary and per-row table then show `CLS 0.200 → 0.020` with a
confidence word next to it, and the failed-check list gains `gone / fewer / more / new` by page count.
Pages present in only one run are listed rather than dropped - that is the sitemap step reporting the
routes it newly found.

**Why every delta carries a noise word.** Three `--all` runs of *unchanged* code, same machine, same
build, compared page by page (441 same-page pairs): the spread within one page across runs was

| Lab metric | median | p75 | p95 | max |
| --- | --- | --- | --- | --- |
| LCP | 153 ms | 259 | 631 | 1644 |
| FCP | 49 ms | 142 | 518 | 2639 |
| TBT | 35 ms | 65 | 157 | 228 |
| Speed Index | 89 ms | 252 | 1019 | 29082 |
| CLS | 0.017 | 0.078 | 0.196 | 0.206 |
| Perf score | 3 | 7 | 14 | 22 |
| a11y / bp / seo | 0 | 0 | 0 | 0 |

and 50 of the 441 CLS pairs changed Google band on their own, with 34 for LCP, 32 for FCP, 48 for TBT
and 4 for Speed Index. So a raw delta is not a finding: `NOISE` in `scripts/survey-dashboard.mjs` holds
the measured p75 and p95, and a change is labelled `within noise`, `possible` or `beyond noise`. The last
line of that table is the useful one - a11y, bp and seo did not move by a single point on any of the 147
rows in any of the three runs, which is why the failed-check comparison needs no floor at all and can say
`fixed` outright. Journey INP, journey CLS and TTFB are `null` in the table: their per-row files are
overwritten by the next run, so their noise is real but unmeasured, and a delta there is labelled
`noise unmeasured` instead of coloured.

Only the presentation costs anything. `node scripts/survey-dashboard.mjs` re-renders the dashboard and
the JSON from the data on disk, so a column can be changed and looked at without spending forty minutes.

---

## 8. The performance workflow

1. **Start the backend.** `cd backend; .\serve.ps1` - the suite never launches it (§3).
2. **Build and run the functional journeys against the production build:**
   ```powershell
   npm run test:browser:preview
   ```
   Always against a build rather than the dev server: a dev server reports unbundled modules, an
   unminified React and a cold transform per request, so its numbers describe Vite rather than the
   storefront.
3. **Then the audit**, on the same build target:
   ```powershell
   npm run test:browser:audit
   ```
4. **Read it.** `npm run test:browser:report` opens the HTML report. Every test carries a `device`
   annotation, a `web-vitals (this machine, unthrottled)` annotation, its `api-requests` spend, and
   on an audit run one `lighthouse - <route>` block per route. `trace: retain-on-failure` means a
   failed test also has a Playwright trace of exactly what the user saw.
5. **Uncaught errors now fail tests.** The `journey` fixture attaches `page.on('pageerror')` before
   the first navigation and asserts the collected list is empty at teardown. Playwright does **not**
   do this by default - an uncaught exception is only an event - so before this a reducer that blew
   up in a branch no assertion visited still passed. One exception: Chromium reports an unfinished
   ResizeObserver loop as an uncaught error and recovers from it on the next frame, so that single
   message is filtered (`BENIGN_PAGE_ERRORS`); everything else the app throws is a finding.
   Teardown reads stay inside a best-effort `try/catch`; the error assertion sits deliberately
   outside it, because swallowing a real error there would put the blind spot back.
6. **Compare profiles.** Every test writes `test-results/vitals/<project>--<test>.json` with the five
   metrics plus the elements behind the layout shifts (`clsShifts`), the attribution the survey's
   dashboard reads (`longFrames`, `worstEvent`, `markers`, `targets`), the target and the base URL, so
   a profile comparison is a diff. Roughly:
   ```powershell
   Get-ChildItem test-results\vitals\*.json | ForEach-Object { $j = Get-Content $_ -Raw | ConvertFrom-Json
     "{0,-22} LCP {1,6} INP {2,5} CLS {3,6} FCP {4,6} TTFB {5,5}" -f $_.BaseName, $j.lcp, $j.inp, $j.cls, $j.fcp, $j.ttfb }
   ```
   Any test whose CLS passes 0.1 also carries a `cls-source` annotation naming the node that moved,
   largest shift first - which is how §9 item 7 was traced to `footer.relative.mt-16`.

   **Read the number for what it measures.** The collector accumulates per *document*, and a
   `page.goto` starts a new one. So a test that visits three routes reports the shifts of the last
   document only, while a soft navigation keeps adding to the document it started in. Journey 04's
   enquiry tests therefore carry the product page's layout shift rather than the contact form's -
   see §9 item 7, where the regression actually lives.
7. **Open the Lighthouse report for the route that concerns you.** The annotation gives you the path.
   The HTML has the filmstrip, the waterfall, and the expander that shows *which* resource - this is
   the part no annotation can carry, and the reason the file is kept.
8. **Regressions.** The budgets are the published ones, inlined because they are fixed thresholds
   rather than project opinions: LCP 2500/4000 ms, INP 200/500 ms, FCP 1800/3000 ms,
   TTFB 800/1800 ms, CLS 0.1/0.25. The Web Vitals test **asserts presence** for every metric and
   applies the budget *softly*, so a slow local run reports the regression without turning a first
   measurement into a red build. The audit test applies LCP / CLS / TBT softly too, and those are
   throttled numbers, so they mean more - with one caveat recorded in §7: desktop is held to the
   published 2500 / 0.1 / 200, while the mobile-class routes carry a measured ratchet above it. A
   breach there means this build got slower than the last one that was checked in, not that the app
   missed a target it has never met.

### Synthetic is still synthetic

Both instruments drive a browser this machine launched, so neither is field data, and the
difference between them is throttling and diagnosis rather than truth and fiction. Two specific
traps when reading any number in this suite:

- **Playwright reports one device class.** The tablet profile spreads `devices['Desktop Chrome']`
  with `isMobile: false` (§4), so anything that buckets devices by that flag - which includes
  Lighthouse's own `formFactor` decision above - files a tablet under desktop. That is how a real
  0.317 tablet CLS disappears into a 0.066 desktop median. Read the per-profile numbers here rather
  than any aggregate.
- **Cross-origin resource timings are missing, not broken.** A third-party asset (the Inter
  webfont from `fonts.gstatic.com`, for one) reports full timing only if its server sends
  `Timing-Allow-Origin`. Google's font CDN does not, so "resource timings unavailable" in a
  waterfall describes the vendor's header, not a defect in this app - and no local tool can fix it.

---

## 9. Problems found while implementing this

Reported honestly, each with what was done about it.

1. **The API is throttled at 60 requests/minute per IP.** `backend/bootstrap/app.php` calls
   `throttleApi()`, and the `api` limiter in `AppServiceProvider` is
   `Limit::perMinute(60)->by($user?->id ?: $ip)`. Every browser context in a run shares one IP,
   and a storefront page costs five requests before you touch it. Two tests failed with
   Laravel's "Too Many Attempts." rendered inside the app's error card before this was traced.
   The suite now *paces* itself (`helpers/throttle.ts`): each worker keeps a running count of
   the API responses it has seen, waits for headroom **before** a journey starts as well as
   after it, recognises the notice, waits exactly one window and reloads, and reports
   `rate-limited` / `api-requests` / `paced` annotations. Waiting is honest here because a
   rejected request does not extend the window - `RateLimiter::hit()` goes through `increment`,
   which keeps the original TTL. The pre-test reservation was added after a 33-test preview run
   still managed to overflow the shared window on its last few tests: counting only the
   previous test's spend is not enough when every context shares one IP.
   **The one gap pacing cannot close** is between runs rather than inside one: the counter lives in the
   worker and dies with it, so a second run started the moment the first finishes can still land in the
   same rolling minute. That is exactly what happened to a tablet search test of §10's dev run - a 429 on
   the category tile, which passed in 8.2 s when the file was re-run 75 s later. Leave a minute between
   runs; nothing in the suite can see what the previous process spent.
   **Not done on purpose:** raising the limit in `AppServiceProvider` for the suite's comfort.
   If you want a faster run, the one-line change is
   `Limit::perMinute((int) env('API_THROTTLE_PER_MINUTE', 60))` plus
   `$env:BSTORE_API_BUDGET`; the test side already supports it, and the brief said not to
   rewrite application functionality to accommodate the test framework.
2. **The grid is stale-while-revalidate.** `src/hooks/use-async.ts` keeps the previous response
   on screen while the next one is in flight (`data: result?.data ?? null`). So "`article`
   exists" has never meant "these cards match `?search=`". The first version of journey 02
   passed against a grid that still showed the unfiltered catalog. Every helper that changes the
   query now brackets the action with `page.waitForResponse` on the request that carries the new
   params (`expectProductsQuery`), asserts that response is `ok`, and then checks the on-screen
   count against the response's own `meta.total` (`expectSummaryTotal`).
3. **A search drops the active sort.** `site-header.tsx:109` navigates to
   `/products?search=…` with nothing else, and Clear goes to `/products`. That is the app's
   contract, not a test bug, so journey 02 asserts it; the sort step now runs against a
   category grid, where the sort pills merge into the existing params.
4. **INP is often unmeasurable locally, and the cause was a setting, not a limit.** Chromium's Event
   Timing delivers an interaction only when its duration reaches the observer's `durationThreshold`;
   the spec clamps that option to a 16 ms minimum and quantises `duration` to 8 ms. This collector asked
   for 40 on the belief that nothing below it is delivered - it is, and that is how a 32 ms theme-toggle
   click on production `/about-us` disappeared from an otherwise complete column - so it now asks for 16
   and stores the floor it used in every snapshot (`inpFloor`). A warm local build is still fast, so
   `interactions === 0` means "nothing slow enough to report", the opposite of a failure, and the census
   says which floor a row was collected at instead of printing `n/a`. The Web Vitals test asserts
   consistency instead (zero interactions implies null INP; any counted interaction implies a non-null
   value) and reports the case. This is why the interactive number in this suite is Lighthouse's Total
   Blocking Time under a 4x CPU slowdown: a lab metric that estimates what a real device would do, rather
   than a field metric this machine cannot produce.
5. **The phone drawer is not clickable where you would expect.** Its only close affordance is a
   full-screen backdrop (`aria-label="Close menu"`) whose geometric centre sits under the
   slide-in panel, so a default click is intercepted forever. It is also a *substring* trap:
   `getByRole('button', { name: 'Menu' })` resolves to both the backdrop and the Menu tab. The
   helper now taps the exposed strip beside the drawer and every drawer selector is `exact`.
6. **A refused autocomplete call leaves nothing on screen.** `/api/v1/products/suggest` shares
   the same limiter, and `site-header.tsx` simply keeps an empty list when it fails - no error
   text, no card, nothing for the DOM to reveal. So a 429 there surfaced as
   "`getByRole('listbox')` not found" with no clue as to why. `typeAndAwaitSuggestions` now
   waits for the *response* (not the overlay), and on a 429 waits one window and types again.
   The same reasoning moved "did the listing actually open?" into `openFirstCardFromGrid`:
   `product-detail-page.tsx` renders a paragraph and a "Back to the product list" link instead
   of an `h1` when its fetch fails, so a heading assertion alone cannot tell a broken link from
   a throttled request.
7. **One real Core Web Vitals regression: the product page drops the footer ~660 px in a single
   paint.** Measured on the production build, CLS is ~**0.067 at 1920x1080** (good) and
   **0.20-0.33 at 820x1180** - the second one is over the 0.25 "poor" line. It shows up on every
   test that opens a listing. `/contacts` on its own measures 0.001-0.003 and the home page 0, so
   a high number on an enquiry test is inherited, not earned (see §8's note on per-document
   accumulation).

   `helpers/vitals.ts` records the moving node, and it is always `footer.relative.mt-16`. A
   scratch instrument (written into git-ignored `test-results/`, which the next Playwright run
   wipes - so the table below is the record) settled the cause by blocking one suspect per run
   while reading `main`'s height at each shift:

   | tablet 820x1180, cold `/products/instant-cam` | CLS | what the shift looks like |
   | --- | --- | --- |
   | baseline | 0.326 | one `+0.316`, main 474 -> 1134 px in a single frame |
   | `/api/v1/site` aborted | 0.317 | unchanged - the brand swap contributes `+0.0003` |
   | Google Fonts aborted | 0.202 | the same growth, painted as `+0.098` then `+0.097` |
   | all images aborted | 0.202 | the same growth, split into two steps |

   That rules out three explanations, two of which I had written down *before* measuring: the
   `use-site-name` fallback swap (`"Marketplace"` -> `"BStore"`) is worth 0.0003, the Inter
   `display=swap` reflow about 0.004, and images nothing at all - the single 660 px jump happens
   while all five recommendation images are still pending. What remains is `main` growing from
   474 px to 1134 px as `/products/{slug}` and `/products/{slug}/recommendations` resolve, because
   `product-detail-page.tsx:305` renders the "Similar recommendations" block only once the array
   is non-empty. It reserves no space, so everything under it falls when the data arrives.

   The two-step variants are not separate bugs: CLS is impact-area x distance, so one 660 px move
   costs roughly twice what the same move costs painted in two steps. That batching also explains
   why the figure drifts between runs (0.196-0.33) depending on whether both responses land in the
   same frame. Mobile measures 0.066 for the same reason - the narrower layout grows less.

   The fix is layout, not logic: reserve the block with a skeleton that has the same
   `grid-cols-2 md:grid-cols-4` rows and aspect boxes, or render the heading and placeholders
   before the data lands. One component, deliberately **not** changed here, because the brief said
   not to rewrite application functionality to accommodate the tests. Reproduce with:
   ```powershell
   npm run test:browser:preview   # then read test-results\vitals\tablet-chromium--reads-a-listing-*.json
   ```
8. **No gallery, and no cart mutation on cards.** See §1. Where the brief assumed
   interactions the app does not ship, journey 3 tests what is really there rather than
   adding features to satisfy a script.
9. **Lighthouse v13 is not the API - or the report shape - most tutorials show.** Four type errors
   came from writing it the v10/v11 way: `mode` is no longer a valid flag (it lived in `Flags`, not
   in what `lighthouse()` accepts here); the result property is `report`, not `reports`; because
   `output` is an array, `report` comes back as one entry *per format in that order* - so with
   `output: ['json', 'html']`, `report[1]` is the HTML a human opens; and `chrome.kill()` returns
   `void`, so `chrome.kill().catch(...)` is a type error rather than a safety net. Two of these fail
   silently: read `result.reports` and you write `undefined` to disk instead of the report, and check
   nothing for `kill()` and a leaked Chrome holds the debug port so the next audit hangs. The helper
   now takes its types from the function's own signature
   (`Parameters<typeof lighthouse>[1]`, `Awaited<ReturnType<typeof lighthouse>>`) instead of naming
   lighthouse's type paths, so a minor version that reshuffles them surfaces as a type error rather
   than as a wrong answer.

   The one that mattered more was silent and semantic. Selecting the audits that "lost points" by
   `weight > 0` is the obvious rule, and in v13 it returns **only the metrics**: `default-config.js`
   weights FCP 10, LCP 25, TBT 30, CLS 25 and SI 10, and gives every insight, diagnostic and
   opportunity `weight: 0`. A weight-based finding list therefore echoes the score back and names no
   fix, on any site, ever - the exact opposite of the reason for running the audit. `audit.ts` now
   excludes the five metric ids instead and keeps whatever else lost points, so insights surface.
   Verified against `lighthouse@13.6.0` and `chrome-launcher@1.2.3`. The general lesson is the one
   worth keeping: **read the vendor's own config before trusting a rule that looks canonical.**

   The fifth trap was a race rather than an API. `launch()` resolves when Chrome has *printed* its
   debug port, not when the DevTools endpoint behind it answers, so Lighthouse's first
   `/json/version` fetch can die with `Failed to fetch browser webSocket URL ... fetch failed`. On
   one run that cost the desktop profile all four routes - and reported nothing at all, because the
   helper wrote its annotations only after the last route finished, so the throw took the three
   completed ones with it. `audit.ts` now polls the endpoint until it answers and hands each route
   to the caller as it completes. The general shape is worth keeping too: **a test that fails loudly
   while reporting nothing has failed twice**, and the reporting half is the one you will wish you
   had built when the run is red at 1 a.m.
10. **`vite.config.ts` sets `strictPort`** for both `server` and `preview`. Without it a busy
   `:5173` silently moves the dev server and the run measures a port nobody built.
11. **Two `nav[aria-label="Product categories"]` elements exist** - the header one is
   `hidden sm:block`, and the footer renders the same label. An unscoped role query is
   ambiguous on desktop; `nav.ts` scopes to `header`.
12. **A test that is skipped by default is a test that has never run.** The claim was written down,
    looked plausible, and passed nothing: an assertion read a value that stopped existing once the
    thing under test finished booting, and because the test was `test.skip`ped in every run to date,
    nothing had ever executed it to find out. The general lesson survives the tooling change and
    applies directly to the suite as it now stands: the Lighthouse audit is skipped on every
    functional run, so `npm run test:browser:preview` being green says nothing at all about
    performance. Before you report an audit result, confirm the reports exist (§7's "Verifying it is
    really wired") and that the test is listed as passed rather than skipped.
13. **The census cannot live in `test-results/`, because Playwright empties that directory before
    every run.** The first full `npm run survey:all -- --all` wrote its 147 rows, 147 Lighthouse
    reports and the dashboard under `test-results/survey/`, which is where test output normally goes.
    Running the untouched 4-route gate immediately afterwards - to confirm the shared `audit.ts`
    change had not disturbed it - erased every byte of it. The wipe is `outputDir` behaviour: it is
    silent, it happens before the first test, and it does not care that the folder held forty minutes
    of measurement rather than traces. The survey therefore owns `survey-results/` (git-ignored), and
    the general rule is worth keeping: anything expensive that a later test run must not eat belongs
    outside the test runner's own output directory.
14. **Event Timing is not a list of interactions, and its `target` is usually gone.** Both halves of the
    INP attribution came out of one probe that dumped every `event` entry of a real homepage journey -
    106 entries, each with its `interactionId`, `target` and the three INP parts.

    *Which entries are interactions.* The journey's worst "interaction" was a **176 ms `pointerover`** -
    the mouse crossing the page on the way down - and the row read
    `INP 176ms (pointerover on an unknown node)`, which is a number shaped like INP that no shopper ever
    experienced. Filtering by event name would have been a guess; Chromium ships the answer. Every real
    user interaction gets an `interactionId`, shared by its `pointerdown`, `pointerup` and `click`, and
    hover and move events have none - across the probe's 106 entries, not one of the `pointerenter`,
    `pointerleave`, `pointerover`, `mouseover`, `pointerout` or `mouseout` entries carried an id, and only
    `pointerdown`/`pointerup`/`click` did (all three with `7506`). The collector now skips entries with no
    id, counts distinct ids for `interactions`, and breaks the three-way duration tie towards `click`,
    because a developer reads "click" as the interaction and `pointerup` as an event.

    *Which element.* The same probe reported `target: null` on all three entries of the click that set
    INP: Event Timing holds a weak reference, and the storefront's React re-renders the node the press
    landed on before the entry is delivered. Saying `an unknown node` on a row that exists to be acted
    on is not good enough, so `installVitalCollector` records the element itself from a capture-phase
    listener (`vitals.targets`), and `attributeInp` back-fills the worst event from the nearest press
    within 250 ms - which works because `event.timeStamp` and `entry.startTime` are both measured from
    the same time origin. The same run now reads `INP 160ms (click on svg.lucide.lucide-moon)`. Layout
    shifts do carry their nodes, but their `previousRect`/`currentRect` serialise to `null` out of
    `evaluate`, so the distance moved is read from the rect that is present and `delta` stays null when
    it is not, rather than being invented.
15. **Chrome's `Tracing.start` is worth reading the protocol for, because three plausible things about
    it are false.** Probed against Playwright's bundled Chromium 159 with six category sets on the same
    journey:

    - **`categories` and `traceConfig` cannot both be sent.** Chrome answers
      "Either trace config (preferred), or categories+options should be specified, but not both.", so the
      `traceConfig.includedCategories` form and the `categories` string are mutually exclusive routes to
      the same setting, not a setting and a refinement of it.
    - **No `Sample` events, so no JS call stacks.** `disabled-by-default-devtools.timeline.stack` alone,
      and `disabled-by-default-v8.cpu_profiler` with and without it, emitted no `Sample`, `CpuProfile`,
      `ProfilerStart` or `v8Profile` events; `traceConfig.enableSampling: true` produced none either. The
      sampling profiler is not reachable this way, which is why the function names in the dashboard come
      from Long Animation Frames and the trace is there for the shape of the timeline instead.
    - **`disabled-by-default-devtools.timeline` is not optional bulk.** Drop it and the trace stops
      containing `TracingStartedInBrowser` and `RunTask`: the file is valid JSON, `dataLossOccurred` is
      false, and DevTools opens on an empty timeline because it has no process tree to hang the tasks on.
      Four of the six sets tried were like that, and only checking for those two event names in the
      written file found it.

    What did work and is easy to miss: `streamCompression: 'gzip'` is honoured on `Tracing.start` (5.5 MB
    of JSON arrives as 357 KB, and `tracingComplete` echoes `streamCompression: "gzip"`), the chunks still
    arrive `base64Encoded: true` so they must be decoded as base64 before the gzip magic is looked for,
    and the stream has to be drained even when the file is unwanted - Chrome holds it open until it is
    read, so a discarded trace is still read and counted, just not written.

---

## 10. Current state

Chromium, one worker, 45 published products. Every run below was executed against this working tree.
The production-build row is the most recent of them: it re-ran after the last edit to `vitals.ts` (a CLS
mark's label, which moves no metric and no assertion), while the dev and audit rows are one step older.

| Run | Result | Wall clock |
| --- | --- | --- |
| production build (`npm run test:browser:preview`) | 27 passed, 3 skipped, 0 failed | 6.9 min |
| dev (`npm run test:browser`) | 26 passed, 1 failed, 3 skipped - then that test re-run green | 6.8 min + 14 s |
| audit (`npm run test:browser:audit`) | 5 passed, 1 flaky, 0 failed | 4.3 min |

Both imperfect lines are the shared API throttle rather than the app, and both are worth stating
plainly. The dev run's tablet search test failed with *"the 'Fragrance' tile reached the API, which
answered 429"* because it started inside the rolling minute the production run had just spent - the
counter in `helpers/throttle.ts` is per process, so a run cannot see the spend of the run before it.
Re-running that file 75 s later took 14.1 s and passed both tests. The audit run's tablet Lighthouse
test breached its LCP ratchet on the first attempt and cleared it on the retry §7 describes, which is
what `1 flaky` means: green at the end, with the breach recorded. Practical rule - when two runs go
back to back, leave a minute between them.

Nine passed and one skipped per profile on both functional targets. The skip is the Lighthouse
test, which `lighthouseAudits()` holds off unless the audit config turns it on (§9 item 12: a green
functional run says nothing about performance). The audit run is green, and green on the ratchet §7
explains rather than on Google's numbers: every mobile and tablet route still breaches the published
threshold, and the run now prints that distance instead of failing on it.

Those minutes are less test time than API courtesy: several tests spend 50-60 s inside
`waitForApiHeadroom` (§9 item 1), which is the suite respecting the limiter rather than tripping
it. `BSTORE_WORKERS=2` cuts the wall clock roughly in half if you are willing to raise the backend
limit.

### Lab numbers, on the production build

One run, every route, all three profiles. Each cell is the performance score, then LCP ms / CLS /
TBT ms; **bold** breaches Google's published "good" (LCP 2500 ms, CLS 0.1, TBT 200 ms) - the desktop
column is asserted against those numbers, the other two are measured against them and held by the
ratchet. No cell breaches what is actually asserted, so the run passes. `formFactor` is `desktop` for
the first column and `mobile` for the other two, so the last two share the 150 ms / 1638.4 kbps /
4x CPU preset.

| Route | desktop 1920x1080 @1x | mobile 390x844 @3x | tablet 820x1180 @2x |
| --- | --- | --- | --- |
| `/` | 96 - 1049 / 0.003 / 10 | 91 - **2970** / 0 / 140 | 82 - **3917** / 0.001 / **210** |
| `/products` | 98 - 1108 / 0.003 / 7 | 80 - **4768** / 0 / 191 | 79 - **4905** / 0 / 189 |
| `/products/instant-cam` | 98 - 906 / 0.067 / 9 | 88 - **3790** / 0 / 80 | 77 - **3858** / **0.196** / 128 |
| `/contacts` | 100 - 658 / 0.003 / 0 | 94 - **2510** / 0 / 199 | 90 - **2865** / 0 / **239** |

Eleven published thresholds are breached: LCP on all eight mobile and tablet routes, TBT on tablet
`/` and `/contacts`, CLS on the tablet product page. None of them fails the run - that is the ratchet
working as §7 describes it, and the `budget (ratchet)` annotation prints the twelve figures it is
holding instead of the published ones so the gap survives a passing run. Accessibility is 93 on `/`
and 96 elsewhere, best practices 100 everywhere, and those are reported and never asserted (§7).

What that table does and does not mean:

- **The mobile gap is the whole point of the exercise.** In the same run, on the same build, the
  unthrottled collector recorded LCP 980-2152 ms across the six tests and rated every one of them
  good; Lighthouse's throttled pass on the same URLs reports 2510-4905 ms. Desktop clears every
  published gate with 1.2-1.9 s to spare. It is the simulated 4x CPU and 1638 kbps - a mid-range
  phone on cellular - that puts the storefront over the line, which is precisely the case a laptop
  browser hides.
- **The cause is named, not guessed.** Every mobile and tablet row lists Render-blocking requests
  worth 1067-1215 ms, and the three routes that carry catalog imagery also name image delivery
  (171-638 KB) and cache lifetimes (240-861 KB) - `/contacts` has neither, and predictably is the
  closest to the published line. The entry chunk is 364.40 kB / 114.73 kB gzip (`npm run build`
  output), and it is what has to cross that simulated network before the first paint.
- **The tablet CLS is the same defect §9 item 7 traced**, independently: Lighthouse's own
  `Layout shift culprits` insight fires on that one route and nowhere else, at exactly 0.196.
- **Four routes is a sample of one, and `npm run survey:all -- --all` says how wide the sample is.**
  The census over all 49 sitemap pages (§7) found that 0.196-class shift on 44 of 49 tablet rows in the
  latest run (Lighthouse's own `Layout shift culprits` insight; lab CLS at exactly 0.196 on 22 of them)
  rather than one, named the moving element as the site footer and the cause as content arriving with no
  reserved height, and put mobile and tablet LCP over the
  published line on 48-49 of 49 pages. Nothing in that contradicts the table above; it turns a spot check
  into a distribution, which is what the table always claimed to be.
- **Numbers move between runs; verdicts mostly do not.** Five full runs of this build gave mobile
  `/` LCP of 3994, 3357, 3427, 2923 and 2970 ms and tablet `/` of 4554, 3393, 3601, 3979 and 3917 -
  so read the LCP column as a band a few hundred ms wide, not as a figure to diff. Tablet product CLS
  never moved: 0.196 in all five, because layout shift is deterministic here. TBT is the unstable one
  - mobile `/products` measured 136, 126, 242, 159 and 191 ms, tablet `/contacts` 362, 339, 199, 218
  and 239 - both straddling the published 200 ms without ever agreeing on which side of it the app
  sits. **Treat TBT as the flakiest number in the suite**, and note that this is the measurement the
  ratchet was widened for: a ceiling 5% above one sample would have fired red on an unchanged app.
  It is also why the Lighthouse describe alone gets one retry (§7).
- One earlier run lost desktop entirely to `Failed to fetch browser webSocket URL ... fetch failed`:
  `chrome-launcher` resolves once Chrome has printed its port, not once that port answers, and the
  first launch on Windows can win the race only half-warmed. `audit.ts` now polls `/json/version`
  before the first navigation and annotates each route as it finishes, so no future failure can
  discard the routes already measured (§9 item 9).

Measured Web Vitals on the production build, range across the executed tests of each profile - the
6.9-minute run above, so these are the numbers taken under the `interactionId` definition of an
interaction (§9 item 14):

| Profile | LCP | INP | FCP | TTFB | worst CLS |
| --- | --- | --- | --- | --- | --- |
| desktop 1920x1080 | 444-1264 ms | 56-192 ms (none in 3 tests) | 108-1024 ms | 6-10 ms | 0.067 (good) |
| mobile 390x844 | 668-1940 ms | 40-136 ms (none in 4 tests) | 72-800 ms | 5-17 ms | 0.066 (good) |
| tablet 820x1180 | 384-1576 ms | 64-152 ms (none in 3 tests) | 96-824 ms | 5-7 ms | **0.196 (over 0.1)** |

"none" means the test recorded no qualifying interaction at all, so INP is `n/a` for it and §9 item 4's
`durationThreshold` is the reason - those runs collected at 40 ms, and the collector now asks for 16, so a
row that still records nothing states its floor instead of going quiet. That is more `n/a` cells than the
old definition produced, deliberately: the entries behind them were `pointerover` and hover events with no
`interactionId`, which are not interactions a shopper experienced. Where a test does have an INP, `interactions`
in its JSON runs from 1 to 7, and `worstEvent` names the action behind the number - `keydown` on
`input.min-w-0.flex-1 "Search products"`, delay 0 / processing 0 / presentation 151 ms, was the tablet
search test of the run before this one.

Everything is inside the published budgets except tablet CLS, which is §9 item 7: three tablet tests
cross 0.1 in this run - `reads a listing…`, `client-side validation…` and `adding to the cart…`, all
three carrying 0.1959 because they all end on a product page, and the per-document accumulation §8
notes means the enquiry test inherits the shift rather than earning it. None crossed 0.25 this time;
the run before it measured the same defect at **0.317**. That spread is the defect, not the instrument:
whether the two 0.098-class halves land in one frame or two depends on which response arrives first
(§9 item 7). Desktop and mobile stayed under 0.1 on every test in both runs. Read the two tables
beside each other: this one is unthrottled and green, the lab one is throttled and every mobile-class
route is over the published line, and both are true of the same build on the same machine.

Open items, in order of what unblocks what:

1. **Operate the ratchet; do not negotiate with it.** The decision §7 documents is taken - per-route
   ceilings seeded from the table above, published numbers printed beside them - so `npm run
   test:browser:audit` is green today and still says how far the app is from "good". What keeps that
   honest is maintenance, not the seed values: a `RATCHET` figure moves down and only when the route
   carrying it measurably improves, which means the fix to the entry payload, the render-blocking
   requests and the image weights the insights name is what earns the tightening. When a route's worst
   observed run drops below its ceiling by the same ~10% margin the ceiling was set with, lower it in
   the commit that made the improvement. A ceiling raised in a test-only commit, with no regression to
   point at, is the suite starting to lie - and the diff should be loud enough that it is reviewed as
   one.
2. Decide whether to fix the tablet CLS (§9 item 7). It is a height reservation in one component,
   worth the difference between 0.317 and 0.20 on the worst number this suite can see, and it is also
   the only reason the product page's CLS ratchet has to sit at 0.2 instead of the published 0.1.
   The census names the component the four-route gate could only count: the moving element is
   `footer.relative.mt-16` (the "Secure checkout / Encrypted payment" block) in 45 of 49 tablet
   journeys, arriving as two shifts of 0.0983 and 0.0974 - which is exactly where 0.196 comes from,
   identically, on every affected route. The same block is the top mover on 45 of 49 desktop journeys
   too, at roughly half the distance, which is why the desktop column stays under 0.1 in both passes:
   at 1920 px the footer's late height simply moves less. Left undone on purpose, and best done as its
   own change rather than inside test work.
3. If you want the unthrottled numbers to mean something beyond this machine, the gap is field data
   (§7's "What this gives up, and how to get it back"). Nothing in this suite closes it, and no
   further local tool will.
4. Optional: decide whether the backend throttle should become configurable
   (`API_THROTTLE_PER_MINUTE`) if you want multi-worker runs to be more than a courtesy to
   `php artisan serve`.
5. **`pages.source = 'sitemap'` reads a flat `<urlset>` only.** `readLocs()` in
   `tests/browser/helpers/sitemap.ts` matches `<loc>` and nothing else, which is correct for a urlset and
   wrong for a **sitemap index**: the index's own `<loc>` entries point at child sitemap *documents*, so
   they are counted as pages, classified by `fallbackType`, and never followed - the pages inside them are
   silently missing from the census. BRealState emits a flat urlset, so the second site did not expose it.
   WordPress and most SEO plugins emit `sitemap_index.xml` by default, so a third site is likely to.
   The fix is small and contained: detect `<sitemapindex>` in the fetched document, pull each child's
   `<loc>`, fetch those, and merge - with the child URLs themselves excluded from the page list.
   Deliberately left undone while the second site was being measured, because it changes a number nobody
   has compared yet.

