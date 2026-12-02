# BStore — Frontend

The React 19 storefront, buyer account and admin-panel launcher
for the [BStore marketplace](../README.md). Talks to the Laravel API at
`/api/v1` on the backend origin.

## Requirements

- Node.js 22.8+ (for the built-in test runner)
- npm (the project uses `package-lock.json`)

## Setup

```bash
npm install
cp .env.example .env      # set VITE_API_BASE_URL to the API origin + /api/v1
npm run dev               # http://localhost:5173
```

## Scripts

| Command | Purpose |
| --- | --- |
| `npm run dev` | Vite dev server |
| `npm run build` | `tsc -b && vite build` — production bundle in `dist/` |
| `npm run preview` | Serve the built bundle locally |
| `npm run test` | Node built-in test runner over `tests/*.test.mjs` |
| `npm run test:browser` | Playwright journeys on Chromium, all three device profiles (see below) |
| `npm run test:browser:desktop` | same suite, `desktop-chromium` (1920x1080) |
| `npm run test:browser:mobile` | same suite, `mobile-chromium` (390x844, touch) |
| `npm run test:browser:tablet` | same suite, `tablet-chromium` (820x1180, touch) |
| `npm run test:browser:preview` | same journeys against `npm run build && npm run preview` — the run whose Web Vitals resemble a real device |
| `npm run test:browser:audit` | that build, audited by Lighthouse per route (slow, opt-in) |
| `npm run test:browser:types` | `tsc -p tests/browser/tsconfig.json` — checks the suite without a browser |
| `npm run test:browser:report` | open the last HTML report |
| `npm run test:browser:install` | `playwright install chromium` (one-time) |
| `npm run lint` | ESLint 9 with the React Hooks rules |

## Browser tests and performance audits

The Playwright suite lives in `tests/browser/` (its own `devices/`, `fixtures/`, `helpers/`
and `journeys/`), driven by `playwright.config.ts` for the dev server,
`playwright.preview.config.ts` for a production build and `playwright.audit.config.ts` for the
Lighthouse pass. It needs the Laravel backend already
running (`cd ..\backend; .\serve.ps1`) and refuses to run against a host it cannot confirm is
not production.

Performance is measured twice, locally, and nothing is uploaded: the suite collects LCP / INP /
CLS / FCP / TTFB from the journey that actually ran (unthrottled, on this machine), and
Lighthouse audits the same routes under simulated slow-mobile network and 4x CPU throttling to
say *why* a number is what it is and what the fix would be worth. No token, no account, no
vendor script reaches a visitor — `vite.config.ts` ships the storefront clean.
Full instructions, the switch list and the findings:
[`../docs/browser-testing.md`](../docs/browser-testing.md).

## Layout

The codebase is feature-first. Each feature folder owns its routes,
contexts and API helpers:

```text
src/
├── app/                    # router, providers, bootstrap
├── components/ui/          # reusable primitives (Modal, Drawer, ...)
├── components/layout/      # header, footer, side nav, mobile nav
├── features/
│   ├── account/            # /account, /account/orders, /account/addresses
│   ├── admin/              # admin launcher + shallow screens
│   ├── auth/               # login, register, session context
│   ├── cart/               # cart page, cart context
│   ├── categories/         # category browsing + breadcrumb utilities
│   ├── home/               # landing page + banners
│   ├── orders/             # order detail, checkout
│   ├── payments/           # payment + verification flows
│   ├── products/           # catalog, product detail, sample fallback
│   └── site/               # about, contact
├── hooks/
├── layouts/
├── lib/
│   ├── api/                # shared HTTP client, request queue
│   └── admin-panel.ts      # deep link into the Blade admin panel
└── types/
```

## Notes

- The **admin panel** itself is a Blade server-rendered app served by the
  Laravel backend at `/admin`. The frontend just links to it
  (`VITE_ADMIN_PANEL_URL`).
- Money is rendered by `src/lib/format.ts`, which formats plain amounts as US
  dollars (`USD`). The backend stores the code configured under
  **Settings → Currency** in the panel on each order.
- Product sample data under `src/features/products/sample.ts` is used only
  when the API is unreachable so layout stays reviewable offline.

## License

Released under the [MIT License](../LICENSE). Copyright © 2026 Bilal Raza.
