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
| `npm run lint` | ESLint 9 with the React Hooks rules |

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
