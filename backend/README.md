# BStore — Backend

The Laravel 13 REST API and server-rendered admin panel for the
[BStore marketplace](../README.md).

## Requirements

- PHP 8.3+ (the project is developed on 8.5)
- Composer
- SQLite (default) or MySQL 8.0+ / MariaDB 10.6+

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # if the file is missing
php artisan migrate --seed
php artisan storage:link            # only needed for uploads made before media moved into public/
```

`storage:link` exposes `storage/app/public` at the `/storage` URL. Panel uploads no longer go
there, so the link only matters for rows written before that change; skip it on a fresh clone
and nothing looks broken. It is a one-time step per checkout; re-running it is harmful
only when a stale link from an old checkout is already in the way, in which case Laravel
still reports success and the link has to be deleted first.

## Where media lives

The product photography is committed under `public/products/`, so a fresh clone renders a
populated storefront with no download. `public/brands/` and `public/categories/` start out
empty apart from their `.gitkeep`; the panel writes into them, and whatever you upload there
is part of the repository too. Either way there are two roots and the stored path shape picks
one:

| Content | Folder on disk | Path in the database | Travels with git |
| --- | --- | --- | --- |
| Product photos, seeded or uploaded | `public/products/` | `/products/a7-iv.webp` | yes, all of them |
| Brand logos, uploaded in `/admin/brands` | `public/brands/` | `/brands/sony.webp` | yes, once uploaded |
| Category tiles, uploaded in `/admin/categories` | `public/categories/` | `/categories/cameras.webp` | yes, once uploaded |
| Uploads made before media moved | `storage/app/public/` | `products/xyz889.png` | no, gitignored |

A leading slash means "serve from `public/`", which is tracked. Anything else is treated as
a public-disk key and served through the `/storage` link.

Every panel upload now lands in tracked space.

- `AdminWebBrandController` saves `public/brands/<slug>.<extension>` and keeps the file as
  uploaded, so a transparent PNG logo stays a PNG.
- `AdminWebCategoryController` saves `public/categories/<slug>.webp`.
- `AdminWebProductController` saves `public/products/<slug>.webp`. And because a listing
  waiting for its picture is the exact case you are working in, an upload fills the seeded
  path it was meant for (`/products/a7-iv.webp`) instead of inventing a new one, so the
  database row needs no changes for a clone to find the file. Extra photos after the first
  become `<slug>-2.webp`, and a file that already exists is never overwritten.

Category tiles and product photos go through `App\Support\CommittedImage`, which re-encodes
the upload as WebP (alpha kept, longest side capped at 1400px) so the repository does not fill
up with the multi-megabyte PNGs a phone camera produces.

The seeders link a brand logo or a category tile only when its file is actually present
(`SeedsDemoLogos`, `SeedsDemoImages`), so a clone with no artwork shows the placeholder tile
rather than a broken image, and once you commit the artwork a re-seed relights it. Deleting a
brand, a category tile or a *product* photo in the panel removes its file as well, so unticking
a tile does not leave orphaned bytes in the repository. One guard stays: the file survives while
a second listing still points at the same path, because removing it would blank that tile.

The storefront keeps no copy of this artwork. `imagePath()` in
`frontend/src/features/products/images.ts` builds the banner, category-tile and fallback URLs
from the API origin, so `backend/public/products/` is the only place a picture exists.

One limit worth knowing: `database/database.sqlite` is gitignored, so a clone rebuilds rows
from the seeders. Uploaded artwork therefore shows up for anyone who clones the project as
long as it fills a path the seeders already reference, which is the case for product photos
and category tiles. Products or variants *you* created in the panel exist only in your
database, and no file layout can change that.

## Demo data

`--seed` builds the single `BStore` store, the catalogue, and about 90 days of order history
(`DemoOrderSeeder`) so `/admin/dashboard` renders real charts. It only runs in `local`/`testing`,
exits early when any order already exists, and is safe to re-run. Drop the
`$this->call(DemoOrderSeeder::class);` line at the end of `DatabaseSeeder` to start with an
empty store.

## Running the server

Use the bundled helper script rather than plain `php artisan serve` — it
applies the project-local `PHP_INI_SCAN_DIR` override so product-image
uploads have a writable temp directory (the active `php.ini` on the
developer's Windows host has `upload_tmp_dir` empty):

```powershell
.\serve.ps1                 # binds 127.0.0.1:8000
.\serve.ps1 --port=8080     # extra args forward to `artisan serve`
```

The script writes `.php-ini/dev-overrides.ini` on every start (generated, not committed,
because it can only hold absolute paths) and refuses to launch when something is already
listening on the target port. That guard matters more than it looks: on Windows two `php -S`
processes can hold the same port at once, and whichever one answers keeps serving with the
configuration it started with, so a fix to the `.ini` appears to do nothing until every
listener is stopped. `ini` values are read once, at process start.

Besides `upload_tmp_dir`, the generated `.ini` switches `display_errors` off and sends PHP's
own diagnostics to `storage/logs/php-error.log`. Anything PHP reports before Laravel boots
would otherwise be echoed ahead of the first `header()` call, which silently drops both the
redirect and the session cookie carrying the flash message: the save succeeds and the browser
just sits on the POST URL showing the notice. Laravel switches `display_errors` off itself a
moment later and drives its error pages from `APP_DEBUG`, so nothing useful is hidden.

On Linux/macOS use the equivalent, after writing the same settings into
`.php-ini/dev-overrides.ini` (there is no generator for it on those platforms):

```bash
PHP_INI_SCAN_DIR="$(pwd)/.php-ini" php artisan serve
```

## Scheduler

The `inventory:release-expired` command runs every minute to release stock
reservations that were never converted into orders. Start it locally with:

```bash
php artisan schedule:work
```

## Testing

```bash
composer test            # or: php artisan test
./vendor/bin/pint        # code formatting
```

Feature tests live under `tests/Feature` and cover authentication, catalog,
cart, addresses, orders, payments, inventory, the seller store workspace
(including the pending lock and the refusal of self-service opening), staff
delegation, admin operations and the database schema. `tests/Unit/SlugTest.php` covers the
slug helper directly.

## Layout

- `app/Http/Controllers/Api/{Admin,Vendor}/` — JSON API endpoints (`/api/v1/*`)
- `app/Http/Controllers/Admin/Web/` — Blade admin panel (`/admin/*`)
- `app/Services/` — Cart, Order, Payment, Inventory, ProductSearch, ...
- `app/Models/` — Eloquent models
- `app/Enums/` — Typed enums for roles, statuses
- `app/Contracts/PaymentGateway.php` — pluggable payment gateway interface
- `app/Services/Gateways/SandboxGateway.php` — always-succeeds dev gateway
- `routes/api.php` — public/vendor/admin API routes
- `routes/admin.php` — Blade admin panel routes
- `database/migrations/` — schema history (source of truth)
- `database/schema/bstore_mysql.sql` — **stale reference snapshot**; it predates 11 later
  migrations and covers only part of the schema. Build MySQL from migrations instead:
  `php artisan migrate --seed`

## Single-store operation

One store, owned by the administrator account the seeder creates. An account cannot register
a store of its own: there is no `POST /api/v1/vendors/me`, no `sellers_enabled` setting and no
panel screen for it, so the marketplace cannot be turned into a multi-seller topology by
configuration alone.

- `POST /api/v1/auth/register` accepts no `role` other than `customer`, so registration only
  ever creates a buyer.
- The seller layer underneath (`app/Http/Controllers/Api/Vendor/`, `VendorStoreService`,
  `VendorStaffRole`) is what operates that one store and stays intact: prices and stock live
  in `vendor_inventories`, and an order splits into sub-orders carrying commission.
- A `pending` store is locked out of every seller route except `GET /vendors/me`, so a row
  that was never approved cannot list or sell.
- The React storefront is buyer-only, and the Blade panel resolves the platform store through
  `Admin\Web\Concerns\ResolvesOperationsStore`.

Offering independent sellers again means re-adding the opening endpoint, its request rule and
an approval screen; the storage model already supports it.

## Security notes

- The current gateway is a **sandbox**. In production it throws
  `RuntimeException`; a real `PaymentGateway` implementation must be bound.
- Login and register routes are rate-limited separately from the general
  `api` limiter.
- Authorization and validation always run on the backend; the React SPA is
  UX only.

## License

Released under the [MIT License](../LICENSE). Copyright © 2026 Bilal Raza.
