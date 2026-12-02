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
    helpers/vitals.ts               local LCP/INP/CLS/FCP/TTFB collector (advisory)
    helpers/audit.ts                Lighthouse as a library, driven by Playwright's Chromium
    helpers/throttle.ts             the backend's 60 requests/minute, handled not fought
    journeys/01-homepage.spec.ts    Visitor 1
    journeys/02-search.spec.ts      Visitor 2
    journeys/03-product-detail.spec.ts  Visitor 3
    journeys/04-enquiry.spec.ts     Visitor 4
    journeys/05-performance.spec.ts Web Vitals per profile + the Lighthouse audit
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

**Workers default to 1** because of the backend, not Playwright: `php artisan serve` is the
single-threaded built-in web server, so two contexts each asking for categories, banners,
products and recommendations on first paint queue behind one another until a fetch is
abandoned and the storefront shows its "Could not reach the server" card. `fullyParallel` is
on, so `BSTORE_WORKERS=2` spreads by test rather than by file and still finishes in one pass.

Writes and enquiry submissions are refused on a remote host **even when explicitly requested**,
so a run cannot add rows to a database someone else is measuring. The gate is
`checkSafetyGuards()` in `global-setup.ts`, which aborts the whole run before a browser opens.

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
- **INP is effectively unmeasurable here** - Chromium's Event Timing only reports an interaction
  whose processing duration reaches its 40 ms threshold, which cannot be lowered, so a fast local
  app records zero interactions (§9 item 4). Lighthouse covers that ground as TBT under a 4x CPU
  slowdown instead.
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
   metrics plus the elements behind the layout shifts (`clsShifts`), the target and the base URL, so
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
4. **INP is often unmeasurable locally.** Chromium's Event Timing does not report an interaction
   whose processing duration is under its 40 ms `durationThreshold`, and that threshold cannot
   be lowered. A theme toggle on a warm dev build is normally faster than that, so
   `interactions === 0` means "nothing was slow" - the opposite of a failure. The Web Vitals test
   asserts consistency instead (zero interactions implies null INP; any counted interaction implies a
   non-null value) and reports the case. This is why the interactive number in this suite is
   Lighthouse's Total Blocking Time under a 4x CPU slowdown: a lab metric that estimates what a real
   device would do, rather than a field metric this machine cannot produce.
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

---

## 10. Current state

Chromium, one worker, 45 published products. Two functional runs and the last of five audit runs,
all against this working tree:

| Run | Result | Wall clock |
| --- | --- | --- |
| dev (`npm run test:browser`) | 27 passed, 3 skipped, 0 failed | 7.4 min |
| production build (`npm run test:browser:preview`) | 27 passed, 3 skipped, 0 failed | 6.7 min |
| audit (`npm run test:browser:audit`) | 6 passed, 0 failed | 3.4 min |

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

Measured Web Vitals on the production build, range across the executed tests of each profile -
unchanged from the last full functional run, since nothing in `src/` moved:

| Profile | LCP | INP | FCP | TTFB | worst CLS |
| --- | --- | --- | --- | --- | --- |
| desktop 1920x1080 | 332-1000 ms | 64-160 ms | 88-772 ms | 5-10 ms | 0.067 (good) |
| mobile 390x844 | 464-1616 ms | 48-104 ms | 80-732 ms | 5-11 ms | 0.066 (good) |
| tablet 820x1180 | 292-1724 ms | 64-120 ms | 72-752 ms | 4-32 ms | **0.317 (poor)** |

Everything is inside the published budgets except tablet CLS, which is §9 item 7: two of the
executed tablet tests cross 0.25 on a cold product page, and four cross 0.1. Read the two tables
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
   Left undone on purpose, and best done as its own change rather than inside test work.
3. If you want the unthrottled numbers to mean something beyond this machine, the gap is field data
   (§7's "What this gives up, and how to get it back"). Nothing in this suite closes it, and no
   further local tool will.
4. Optional: decide whether the backend throttle should become configurable
   (`API_THROTTLE_PER_MINUTE`) if you want multi-worker runs to be more than a courtesy to
   `php artisan serve`.

