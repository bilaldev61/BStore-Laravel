# API Contract

Catalog, cart, address, order, seller (vendor) and payment endpoints are implemented.

> The application runs **one platform-owned store**: an account cannot open a store of its own
> (see *No self-service store opening* below). The seller endpoints below are complete and
> tested, and they operate that store — the React storefront is buyer-only, so the admin panel
> and the token API are the only ways in.

## Base Path

`/api/v1`

Development example URL: `http://localhost:8000/api/v1`

## Core Resources

| Capability | Route | Status |
| --- | --- | --- |
| Register | `POST /auth/register` | Implemented |
| Login | `POST /auth/login` | Implemented |
| Current user | `GET /auth/me` | Implemented (token required) |
| Logout | `POST /auth/logout` | Implemented (token required) |
| Categories | `GET /categories` | Implemented |
| Category | `GET /categories/{slug}` | Implemented |
| Products | `GET /products` | Implemented |
| Product | `GET /products/{slug}` | Implemented |
| Search autocomplete | `GET /products/suggest?q=` | Implemented (60-second cache) |
| Best-selling products | `GET /products/popular` | Implemented (10-minute cache) |
| Recommended products | `GET /products/{slug}/recommendations` | Implemented (10-minute cache) |
| Cart | `GET /cart` | Implemented (public) |
| Add to cart | `POST /cart/items` | Implemented (public) |
| Change quantity | `PATCH /cart/items/{id}` | Implemented (public) |
| Remove from cart | `DELETE /cart/items/{id}` | Implemented (public) |
| Addresses | `/addresses` | Implemented (token required) |
| Place order | `POST /orders` | Implemented (token required) |
| My orders | `GET /orders` | Implemented (token required) |
| Order detail | `GET /orders/{id}` | Implemented (token required) |
| Pay order | `POST /orders/{id}/pay` | Implemented (token + order owner) |
| Verify payment | `POST /payments/{id}/verify` | Implemented (token + payment owner) |
| Vendor profile | `GET\|PUT /vendors/me` | Implemented (vendor token) |
| Vendor products | `GET\|POST /vendors/me/products` | Implemented (vendor token) |
| Edit / delete product | `PUT\|DELETE /vendors/me/products/{id}` | Implemented (vendor token) |
| Vendor inventory | `GET /vendors/me/inventory` | Implemented (vendor token) |
| Edit inventory | `PUT /vendors/me/inventory/{id}` | Implemented (vendor token) |
| Vendor orders | `GET /vendors/me/orders` | Implemented (vendor token) |
| Change sub-order status | `PATCH /vendors/me/orders/{id}/status` | Implemented (vendor token) |
| Vendor sales report | `GET /vendors/me/analytics?days=7\|30\|90` | Implemented (sales, commission, payouts, top sellers, low stock) |
| Orders CSV export | `GET /vendors/me/orders-export` | Implemented (vendor token) |

## Authentication

Authentication is implemented with Sanctum using bearer tokens.

- `POST /auth/register` accepts `name`, `email`, `password`, `password_confirmation`,
  `phone` (optional), `device_name` (optional) and `role` (optional, and only ever
  `customer`), and creates the user with the default `customer` role. The `201` response
  contains `user`, `token` and `token_type`. Neither the `admin` nor the `vendor` role can be
  selected from this route.
- `POST /auth/login` issues a new token using `email`, `password` and `device_name`
  (optional). Wrong credentials or a disabled user (`is_active = false`) return `422`.
- Routes protected by the `auth:sanctum` middleware return `401` without a valid token.
- The client sends the token in the `Authorization: Bearer <token>` header.
- `POST /auth/logout` only revokes the current token; other sessions of the same user
  remain valid.
- The `register` and `login` routes are throttled separately from the `api` limiter at a
  ceiling of 10 requests per minute.
- `GET /auth/me` returns the current account. The `user` payload always contains a `store`
  key: an object `{id, store_name, slug, status}` when the account owns a store (or reaches
  one through a staff membership), or `null` otherwise. The shipped storefront does not use
  this value to offer seller entry points. This key is also present in the `register`, `login`
  and `PUT /auth/profile` responses.
- `PUT /auth/profile` only accepts `name` and `phone`; **the account email cannot be
  changed** and sending it is ignored. The response is the updated `user` under `data`.
- `PUT /auth/password` accepts `current_password`, `password` and `password_confirmation`,
  updates the password and **revokes every other token** of the same user. Only the token
  that made the request stays valid, so the user is not logged out on the current device.
  A wrong current password returns `422`.

## Product Listing Parameters

| Parameter | Type | Description |
| --- | --- | --- |
| `category` | slug | Includes every child category |
| `brand` | slug | Brand filter |
| `vendor` | slug | Only products where this vendor has active inventory |
| `search` | string | Prefix search across name, brand, category and description (case- and punctuation-insensitive, relevance-based ranking) |
| `min_price` / `max_price` | integer | Effective price range (`sale_price` or `price`) |
| `attrs[slug][]` | string | Attribute values; only active variants |
| `sort` | enum | `newest` \| `price_asc` \| `price_desc` \| `name` |
| `per_page` | integer | Default 15, maximum 100 |

Invalid parameters return status `422` with per-field details under `errors`. Inactive
products are hidden from the listing and return `404` on the detail route.

## Cart

The cart behaves identically for guest and signed-in users and always answers with `200`
(even when a cart has just been created or a line has just been added).

- Guest clients must send the `X-Cart-Session` header on every cart request with a
  16-to-64-character string of Latin letters, digits, `.`, `_` or `-`; otherwise the
  response is `422`.
- If a valid bearer token is also sent, the cart is bound to the user and the session
  header is ignored.
- On login or register, guest cart lines are merged into the user's cart and their
  quantities are capped to available stock.
- Each cart line points to an inventory row (`vendor_inventory_id`) rather than the
  product itself; the unit price is snapshotted (`unit_price`) when the line is added.

Body of `POST /cart/items`:

| Field | Type | Description |
| --- | --- | --- |
| `vendor_inventory_id` | integer | Vendor inventory row id |
| `quantity` | integer | Default 1, allowed range 1 to 100 |

`PATCH /cart/items/{id}` only accepts `quantity`, and `DELETE /cart/items/{id}` removes
the line. An id that does not belong to the caller's cart returns `404`. The cart
response includes `items`, `items_count`, `total_quantity`, `subtotal`, `currency` and
`expires_at`; guest carts live for 7 days.

## Addresses

All routes below require `auth:sanctum` and only return the caller's own addresses.

- `GET /addresses` returns the list with the default address first.
- `POST /addresses` creates a new address and returns `201`.
- `PUT /addresses/{id}` updates an existing address.
- `DELETE /addresses/{id}` removes an address and returns `204`.

Required fields: `province`, `city`, `address_line`, `recipient_name`, `recipient_phone`.
Optional fields: `title`, `postal_code`, `is_default`, `latitude`, `longitude`.
Saving an address with `is_default = true` clears the default flag on that user's other
addresses.

## Orders

- `POST /orders` builds the order from the cart server-side. The body only accepts
  `address_id` or an `address` object with the same fields as an address; the item list
  is never read from the client.
- Orders are grouped by vendor into `sub_orders`, and inventory is reserved and
  decremented in the same step.
- After a successful checkout the cart is emptied, `inventory_logs` rows are written and
  the response is `201` with an `ORD-...` number and `SUB-...` sub-orders.
- Out-of-stock items, an empty cart or an address owned by another user return `422` and
  no changes are committed.
- `GET /orders` returns a paginated list of the caller's orders with `items_count`.
- `GET /orders/{id}` returns the full detail including `sub_orders`, vendor names, items
  and the address snapshot. Another user's order returns `404`.

## Seller (Vendor) Endpoints

Every `vendors/me/*` route requires `auth:sanctum`. On top of a valid token the store is
resolved for the account — owned directly, or reached through a staff membership — and the
caller's staff role must carry the capability that endpoint needs. When no store resolves the
response is `403` "No seller store is registered for this account."; when the store is
`suspended` or `rejected` it is `403` "Your store is not active."; when it is still `pending`
it is `403` "Your store is awaiting approval before it can sell.". Only `GET /vendors/me` stays
open to a pending store, so its owner can see what is being held up. An id belonging to
another store returns `404`.

- `GET /vendors/me` returns the store profile with `commission_rate`, status, contact
  information and summary counts of products and orders, plus the caller's staff `role`,
  `is_owner` and that role's `permissions`, which decide what the Seller Center renders.
  An account with no store gets `data: null` instead of an error.
- `PUT /vendors/me` renames the store. `store_name` (required, up to 255 characters) is the
  only writable field, and it needs the `store_manage` capability, so a `pending` store
  cannot use it.

  Note about roles: **being a seller is not a separate account type**. `role` is the account's
  access level, and having a row in `vendors` is what makes it a seller. The platform store is
  owned by an `admin`, who keeps that role and so sells without losing panel access. Access to
  the seller endpoints is checked against the store row and the caller's staff capability, not
  `role`.

  Approval is also what makes the store's already-`approved` products visible in the public
  catalog, so a `pending` store lists nothing to buyers.

  **No self-service store opening.** The marketplace runs a single store, created by
  `DatabaseSeeder` and owned by an `admin`. There is no `POST /vendors/me`: the method reaches
  the URI and the router answers `405`, and `POST /auth/register` accepts no `role` other than
  `customer`. Every other seller endpoint keeps working against the store the administrator
  owns, which is how that store is operated.
- `GET /vendors/me/products` paginates the products that belong to this store.
- `POST /vendors/me/products` creates a new product and returns `201`. The product, its
  variants and each variant's inventory row are created inside a single transaction.
- `PUT /vendors/me/products/{id}` updates a product and `DELETE /vendors/me/products/{id}`
  removes it.
- `GET /vendors/me/inventory` lists inventory rows and `PUT /vendors/me/inventory/{id}`
  edits them. The id on this route is the inventory row id (`vendor_inventories.id`),
  not the product id.
- `GET /vendors/me/orders` paginates the store's sub-orders (default 15 per page) and
  accepts the optional `status` filter.
- `PATCH /vendors/me/orders/{id}/status` changes a sub-order status. The id on this route
  is the sub-order id.

Body of `POST /vendors/me/products`:

| Field | Required | Description |
| --- | --- | --- |
| `category_id` | yes | Must exist in `categories` |
| `name` | yes | Up to 255 characters |
| `variants` | yes | Array with at least one entry |
| `variants.*.price` | yes | Number greater than or equal to zero |
| `variants.*.quantity` | no | Initial stock for that variant |
| `brand_id` | no | Brand id |
| `description` | no | Description text |
| `is_active` | no | Whether the product is active |
| `meta_title` | no | Up to 255 characters |
| `meta_description` | no | Up to 500 characters |
| `variants.*.sku` | no | Up to 64 characters and unique |
| `variants.*.barcode` | no | Unique |
| `variants.*.sale_price` | no | Must be less than or equal to `price` |
| `variants.*.weight_grams` | no | Weight in grams |
| `variants.*.warranty_id` | no | Warranty id |
| `variants.*.lead_time_days` | no | Up to 365 days |
| `variants.*.is_available` | no | Whether the variant is sellable |

- The product status is always written as `pending` server-side, even if the client sends
  a different value. Product approval is only performed by the admin; a vendor cannot set
  it to `approved`.
- In `PUT /vendors/me/products/{id}` every field is optional, but if `variants` is sent
  then `variants.*.id` becomes required. Warehouse stock only changes when the same
  variant body includes `price`.
- In `PUT /vendors/me/inventory/{id}`, the fields `price`, `sale_price`, `quantity`,
  `is_available`, `lead_time_days` and `warranty_id` are all optional. `quantity` is
  interpreted as "total stock" and the service realigns it against `reserved_quantity`;
  sending the sellable quantity instead of the total quantity will silently shrink the
  warehouse over time. A `sale_price` greater than `price` is quietly set to `null`, and
  `lock_version` is incremented on every save.
- In `PATCH /vendors/me/orders/{id}/status`, only `confirmed`, `processing`, `shipped` and
  `delivered` are allowed, and a vendor may not cancel or refund an order; an invalid
  value returns `422` with "This status is not permitted for a vendor.". The optional
  `note` field (up to 1,000 characters) is recorded in the history.
- Each sub-order response includes `sub_order_number`, `subtotal_price`, `shipping_fee`,
  `commission_rate`, `commission_amount` and `vendor_net_amount`. `commission_rate` is a
  percentage (for example `10` means 10%).

## Admin Panel

Every `admin/*` route lives inside the `auth:sanctum` group and additionally runs the
`admin` middleware. A user whose role is not `admin` receives `403` even with a valid
token. Page size is set through the optional `per_page` parameter (default 20, maximum 100).

- `GET /admin/dashboard` returns the entire overview in a single request: `cards`,
  `revenue_trend`, `order_status_breakdown`, `top_vendors`, `recent_orders` and
  `pending_queues`.
- `GET /admin/vendors` paginates stores and accepts `status` and `search` (store name or
  address) filters. `PUT /admin/vendors/{id}` edits `store_name`, `commission_rate`
  (0 to 100) and `status`.
- `PATCH /admin/vendors/{id}/status` sets the store status via `status`; on approval,
  `approved_at` is also written.
- `GET /admin/products` returns the catalog filtered by `status`, `vendor`, `category` and
  `search`. `PATCH /admin/products/{id}/status` approves or rejects a product via `status`;
  `is_active` is aligned automatically (approval implies `true`). `PUT /admin/products/{id}`
  edits `name`, `description`, `category_id`, `brand_id`, `is_active`, `meta_title` and
  `meta_description`.
- `GET /admin/orders` paginates orders filtered by `status`, `payment_status` and `search`
  (order number). `PATCH /admin/orders/{id}/status` is the only cancel/return path: the
  new status is applied to the parent order and every sub-order underneath it, and one row
  is written to `order_status_histories` per sub-order with an optional `note`.
- `GET /admin/users` returns users filtered by `role`, `is_active` and `search` (name,
  email or phone). `PUT /admin/users/{id}` edits `name`, `phone`, `role` and `is_active`,
  and never touches the password.
- `GET /admin/categories` returns categories with `withCount('products')` and accepts
  `parent_id` and `search` filters. `POST`, `PUT` and `DELETE` on the same path create,
  edit and delete categories. If `slug` is not sent, it is derived from the name.
- `GET /admin/brands` returns brands with product counts, and `POST`, `PUT` and `DELETE`
  follow the same pattern for brands. `search` filters by brand name.

Calculation and safety notes:

- Dashboard revenue only counts orders whose `payment_status` is `paid` or
  `partially_refunded`; `pending` and `failed` payments are excluded from the numbers.
  The revenue trend defaults to the last 14 days, and zero-order days are still present
  in the array with a value of zero.
- `top_vendors` is built from sub-orders whose status is neither `cancelled` nor `refunded`.
- Deleting a user is blocked with `422` by two guards: "You cannot delete your own account."
  and "The last administrator of the system cannot be deleted.".
- Deleting a category that still has products or subcategories returns `422` with
  "This category has products or subcategories and cannot be deleted.", and deleting a
  brand that has products returns "This brand has products and cannot be deleted.".
- Creating and editing categories and brands surface validation errors with English
  messages; for example "Brand name is required.", "This brand slug is already in use."
  and "A category cannot be its own parent.".

## Payments

Payments run in two steps: create a payment attempt, then verify it. Both routes check
ownership and reaching another user's order or payment returns `404`.

- `POST /orders/{id}/pay` creates a new payment attempt and returns `201` with `data`
  (the payment object) and `redirect_url`. If a `pending` payment already exists for the
  same order, it is first marked `failed` and the old row is kept for auditing.
- `POST /payments/{id}/verify` confirms the payment. On success the payment becomes `paid`
  with `paid_at`, the order's `payment_status` becomes `paid`, the order and its `pending`
  sub-orders move to `confirmed`, and a "Payment succeeded" entry is written to
  `order_status_histories`.
- An order that has already been paid is rejected with `422` and "This order has already
  been paid.", and a cancelled or refunded order returns "This order cannot be paid.".
- Verifying a payment a second time returns `422` with "This payment has already been
  resolved.".

The payment response (`PaymentResource`) includes `id`, `order_id`, `gateway_name`,
`reference_id`, `transaction_id`, `amount`, `status`, `paid_at` and `created_at`.

The current payment gateway is a **sandbox**: in `local` and `testing` a test gateway is
bound, and in every other environment running a payment throws `RuntimeException`. This
gateway always succeeds, its `redirect_url` is `null` (settlement happens inside the same
request), its reference id starts with `SBX-` and **it moves no money**. To plug in a real
gateway, replace `SandboxGateway` with a new implementation.

## Responses

- Success response: primary data under the `data` key.
- Paginated list: `data` alongside `links` and `meta`.
- Error: description under `message`.
- Validation error: HTTP `422` and per-field details under `errors`.
- Empty response: HTTP `204`, no body.

## Transport and Access

- The frontend client sends the `Accept: application/json` header.
- The allowed frontend origin is declared in the backend CORS configuration.
- The `api` middleware group is active and the `api` rate limiter is set to 60 requests
  per minute.
- Sanctum token authentication is enabled. If cookie mode is chosen later for the SPA,
  `statefulApi()` must be enabled in `bootstrap/app.php` and the credentials, CSRF and
  domain settings coordinated on both sides.
- Authorization and validation always run on the backend.
