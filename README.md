<div align="center">

# 🛒 BStore

**A modern single-store commerce platform; React 19 storefront and Laravel 13 admin panel, fully connected through a REST API.**

![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178C6?logo=typescript&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3+-777BB4?logo=php&logoColor=white)
![Sanctum](https://img.shields.io/badge/Auth-Sanctum-FF2D20)
![Tests](https://img.shields.io/badge/PHPUnit-12-3C9CD7)
![License](https://img.shields.io/badge/License-MIT-green)

Maintained by **Bilal Raza**.

</div>

---

## ✨ Introduction

BStore is a **single-store** commerce platform: one platform-owned shop is run from the Laravel admin panel, while customers browse, order and pay on the React storefront. Orders are still modelled as **sub-orders with commission accounting**, and stock is controlled through an **automatic reserve-and-release** system.

The seller layer underneath it — store ownership, staff delegation and product moderation — is what operates that one shop, and it is complete and tested in the REST API. An account cannot register a store of its own: there is no self-service opening endpoint and no switch for it, so a marketplace with independent sellers is a deliberate code change rather than a setting.

## 🚀 Features

| Area | Capabilities |
| --- | --- |
| 🛍️ **Storefront** | Buyer-only: product catalog with filters and search, categories and brands, product detail page, cart, checkout and order tracking |
| 🧺 **Cart** | Guest cart without login, add items, edit quantity, remove lines |
| 📦 **Orders & Payments** | Checkout, order placement, two-step payment (create attempt + verify), order status history |
| 👤 **User Panel** `/account` | Profile, my orders, address book, change password |
| 🏪 **Seller API** `/api/v1/vendors/me` | Store opening, catalogue, warehouse inventory, sub-order transitions, staff delegation — **API only, no shipped UI, off by default** |
| 🛡️ **Admin Panel** `/admin` | Dashboard with revenue chart, products, inventory, orders, customers, categories, brands, reviews, returns, delivery partners and settings |
| 🔐 **Security** | Sanctum tokens, admin-role middleware, rate limiting, resource ownership checks |
| 📉 **Inventory** | Stock reservation at checkout and scheduled release of expired reservations (every minute) |

## 🧱 Architecture

```mermaid
flowchart LR
    subgraph FE["Frontend — React + Vite"]
        UI[Pages / Features] --> CL[API Client]
    end
    subgraph BE["Backend — Laravel 13"]
        RT["routes/api.php (/api/v1)"] --> MW["Sanctum · admin · throttle"]
        MW --> CT[Controllers]
        CT --> RQ[Form Requests]
        CT --> SV[Services]
        SV --> MD[(Eloquent Models)]
        CT --> RS[API Resources]
    end
    CL -- "JSON + Bearer Token" --> RT
    MD --> DB[(SQLite / MySQL)]
    SV --> GW["PaymentGateway (Sandbox)"]
```

### Order lifecycle

```mermaid
sequenceDiagram
    participant U as Buyer
    participant API as Laravel API
    participant INV as InventoryService
    participant PAY as PaymentGateway
    U->>API: POST /orders
    API->>INV: Reserve stock
    API-->>U: Order + sub-orders (pending)
    U->>API: POST /orders/{id}/pay
    API->>PAY: Create payment attempt
    U->>API: POST /payments/{id}/verify
    API-->>U: Payment paid, order confirmed
```

## 🛠️ Technology Stack

**Frontend**
- React 19, TypeScript 5.9, Vite 7, React Router 7
- Tailwind CSS 4, Motion (animations), Lucide (icons)
- ESLint 9 with the React Hooks rules enabled

**Backend**
- PHP 8.3+, Laravel 13, Laravel Sanctum
- Layered architecture: Controller ← FormRequest ← Service ← Model ← Resource
- Typed enums for roles, order status, payment, product and vendor status
- SQLite by default (swappable with MySQL; the schema snapshot lives in `backend/database/schema/bstore_mysql.sql`)
- Feature tests written with PHPUnit 12

## 📁 Project Structure

```text
bstore/
├── backend/                    # Laravel API
│   ├── app/
│   │   ├── Console/Commands/   # inventory:release-expired
│   │   ├── Contracts/          # PaymentGateway
│   │   ├── Enums/              # UserRole, OrderStatus, ...
│   │   ├── Http/
│   │   │   ├── Controllers/Api/{Admin,Vendor}/
│   │   │   ├── Middleware/     # EnsureUserIsAdmin
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Models/
│   │   └── Services/           # Cart, Order, Payment, Inventory, ...
│   ├── database/               # migrations, factories, seeders
│   ├── routes/api.php
│   └── tests/Feature/
├── frontend/
│   ├── src/
│   │   ├── app/  layouts/  components/ui/  hooks/  types/
│   │   ├── lib/api/            # shared HTTP client
│   │   └── features/           # account, admin, auth, cart, home,
│   │                           # orders, payments, products, vendor
│   └── tests/browser/          # Playwright journeys, device profiles, helpers
└── docs/
    ├── api.md                  # API contract
    ├── browser-testing.md      # Playwright journeys + Lighthouse audits
    └── erd.md                  # database diagram
```

Every frontend feature (`features/*`) keeps its own pages, contexts and API helpers inside a single folder.

## ⚡ Quick Start

### Prerequisites

- PHP 8.3+ and Composer
- Node.js and npm

### 1. Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # if the file is missing
php artisan migrate --seed
php artisan storage:link            # only for uploads made before media moved into public/
php artisan serve                   # http://localhost:8000
```

The demo product photography is committed under `backend/public/products/`, so `--seed` gives
you a populated storefront with no extra download. Uploads made in the panel land in that same
tracked place: brand logos in `backend/public/brands/`, product photos in
`backend/public/products/` and category tiles in `backend/public/categories/`, so artwork you
add in `/admin` ships with the repository instead of vanishing on a fresh clone. Product and
category images are normalised to WebP on the way in. `storage:link` is only needed for rows
written before that change. The frontend keeps no duplicate of any of it: `frontend/public/`
ships no product images, and the demo banner and category-tile URLs are built against the API
origin. See
[backend/README.md](backend/README.md#where-media-lives).

### 2. Frontend

```bash
cd frontend
npm install
cp .env.example .env                # VITE_API_BASE_URL=http://localhost:8000/api/v1
npm run dev                         # http://localhost:5173
```

### 3. Scheduler (recommended)

To automatically release expired inventory reservations:

```bash
cd backend
php artisan schedule:work
```

### Sample Accounts (Seeder)

| Role | Email | Password | Notes |
| --- | --- | --- | --- |
| Admin | `admin@example.com` | `password` | Owns the single `BStore` store and reaches `/admin` |
| Operations staff | `staff@example.com` | `password` | Reaches Products, Inventory and Orders in `/admin` only |
| Buyer | `test@example.com` | `password` | Storefront account, no store and no panel access |

> ⚠️ These accounts are for local development only and must never be seeded into production. The seeders refuse to run outside the `local` and `testing` environments.

**Demo order history.** `--seed` also backfills roughly 90 days of past orders — payments,
sub-orders, status history, reviews, a few pending refunds and cancellation requests — so the
admin dashboard opens on a populated store instead of empty charts. `DemoOrderSeeder` runs last
and skips itself if any order already exists, so it never overwrites data you created by hand,
and running it twice does not duplicate the history. For an empty store instead, delete the
`$this->call(DemoOrderSeeder::class);` line at the end of `backend/database/seeders/DatabaseSeeder.php`
before seeding.

## ⚙️ Environment Variables

| File | Variable | Description |
| --- | --- | --- |
| `backend/.env` | `APP_URL` | Backend URL (default `http://localhost:8000`) |
| `backend/.env` | `FRONTEND_URLS` | Allowed CORS origins, comma-separated |
| `backend/.env` | `DB_CONNECTION` | `sqlite` (default) or `mysql` |
| `frontend/.env` | `VITE_API_BASE_URL` | API base URL, includes `/api/v1` |

Never place secrets in `VITE_*` variables, and never commit `.env` files to the repository.

Prices are stored as plain currency units. The code, symbol and decimal count come from **Settings → Currency** in the admin panel and default to US dollars (`USD`, `$`); the storefront formats amounts the same way.

## 🔌 API

Base path: `/api/v1` — authenticated with the `Authorization: Bearer <token>` header.

| Group | Routes | Access |
| --- | --- | --- |
| Auth | `auth/register` · `auth/login` · `auth/me` · `auth/profile` · `auth/password` · `auth/logout` | Public / token |
| Catalog | `categories` · `products` (by slug) | Public |
| Cart | `cart` · `cart/items` | Public |
| Addresses | `addresses` | Token |
| Orders & Payments | `orders` · `orders/{id}/pay` · `payments/{id}/verify` | Token + owner |
| Vendor | `vendors/me` · `products` · `inventory` · `orders` | Token + approved store (no UI drives these) |
| Admin | `admin/dashboard` · `vendors` · `products` · `orders` · `users` · `categories` · `brands` | Token + `admin` role |

Response shape: success payloads under `data`, pagination through `links` and `meta`, errors under `message`, and validation failures return HTTP `422` with details in `errors`.

📖 Full parameter, filter and example reference: [`docs/api.md`](docs/api.md) — database design: [`docs/erd.md`](docs/erd.md)

## 👥 Roles and Panels

Roles and stores are separate concepts: the **role** (`customer` / `vendor` / `staff` / `admin`) sets the access level, and **owning a store row** is what makes an account a seller. Self-registration creates a `customer` and accepts no other role. The seeder gives the `admin` account the one store row, and that account keeps the `admin` role while owning it.

- **Storefront:** buyer-only. It exposes browsing, cart, checkout and order tracking. The account menu links to the admin panel for `admin` accounts and offers nothing else — there is no "become a vendor" entry point in the shipped UI.
- **Running the store:** the Blade admin panel is reachable only by `admin` and `staff` accounts (`User::hasPanelAccess()`), and its product and inventory screens act on **one platform-owned store** — the signed-in admin's own store row, falling back to the first store in the database.
- **Seller API:** `GET` and `PUT /api/v1/vendors/me` plus the product, inventory, order, analytics and staff routes underneath them operate the store the signed-in account owns. Nothing creates a store: the row comes from `php artisan migrate --seed`, and `POST /api/v1/vendors/me` answers `405` because the route is not registered.
- **Store approval:** `pending` locks the seller workspace. A pending store can read `GET /api/v1/vendors/me` (that drives the onboarding screen) and nothing else — no listings, no inventory, no order transitions. Admin approval unlocks it. Separately, `scopePublished()` controls **storefront visibility**: a product appears only once both it and its store are `approved`.
- **Product moderation:** new vendor listings are always forced to `pending` regardless of the payload, and the update endpoint accepts no `status` field, so a seller can never publish their own catalogue.

## 🧪 Testing and Code Quality

```bash
# Backend
cd backend
composer test            # or: php artisan test
./vendor/bin/pint        # code formatting

# Frontend
cd frontend
npm run test            # Node.js 22.8+
npm run lint
npm run build            # tsc -b && vite build

# Browser journeys, still in frontend/ (Chromium). The backend must already be running:
# cd ../backend && ./serve.ps1, then come back here.
npm run test:browser:install   # once
npm run test:browser:desktop   # 1920x1080; also :mobile (390x844) and :tablet (820x1180)
npm run test:browser:preview   # the same journeys on a production build
npm run test:browser:audit     # that build, audited by Lighthouse (slow, opt-in)
```

Feature tests cover authentication, catalog, cart, addresses, orders, payments, inventory, vendors (the single-store workspace, its `pending` lock, staff delegation and the refusal of self-service opening), the admin panel and the database schema.

The Playwright suite drives four shopper journeys across three device profiles and collects Core Web Vitals from the build it just ran; Lighthouse then audits the same routes under simulated mobile network and CPU conditions. Nothing is uploaded and no account is needed: [`docs/browser-testing.md`](docs/browser-testing.md).

## 🔒 Security Notes

- 🧪 **The current payment gateway is a sandbox** (`SandboxGateway`): it is only bound in the `local` and `testing` environments, it always succeeds and it **moves no money**. For a real deployment, swap it with a new implementation of `App\Contracts\PaymentGateway`.
- Authorization and validation always run on the backend; the frontend only shapes the user experience.
- Login and register routes are rate-limited, and reaching another user's order or payment returns `404`.
- Before deploying: set `APP_DEBUG=false`, point `FRONTEND_URLS` at the real domain, and drop the development seed accounts.

## 🗺️ Roadmap

The data models below already exist in the database, but their APIs and UIs are not implemented yet:

- [ ] Connect a real payment gateway
- [ ] Refunds and returns
- [ ] Vendor payouts
- [ ] Product reviews and ratings
- [ ] Discount coupons and shipping methods
- [x] Regression tests for the API client and the frontend request queue
- [x] Playwright browser journeys (desktop / mobile / tablet) with a Lighthouse audit of the production build
- [ ] CI for the browser suite

## 🤝 Contributing

1. Fork the repository and create a new branch.
2. Ship changes together with tests, and run `composer test` and `npm run lint`.
3. Open a Pull Request with a clear description.

## 👤 Author

**Bilal Raza** — improving this open-source single-store commerce platform.

## 📄 License

Released under the [MIT License](LICENSE). Copyright © 2026 Bilal Raza.

---

<div align="center">

Built with ❤️ for a fast, secure and extensible marketplace.

</div>
