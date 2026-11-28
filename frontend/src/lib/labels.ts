/**
 * Display labels for status and role values.
 *
 * The storefront is buyer-only, so these are purely presentational helpers for
 * the account order list and detail views.
 */
const SUB_ORDER_STATUS_LABELS: Record<string, string> = {
  pending: 'Pending',
  confirmed: 'Confirmed',
  processing: 'Processing',
  shipped: 'Shipped',
  delivered: 'Delivered',
  cancelled: 'Cancelled',
  refunded: 'Refunded',
}

export const subOrderStatusLabel = (status: string) =>
  SUB_ORDER_STATUS_LABELS[status] ?? status

// Badge colour per status, mapped to the .badge-* utilities in index.css.
const SUB_ORDER_STATUS_BADGES: Record<string, string> = {
  pending: 'badge-neutral',
  confirmed: 'badge-brand',
  processing: 'badge-info',
  shipped: 'badge-info',
  delivered: 'badge-success',
  cancelled: 'badge-danger',
  refunded: 'badge-warning',
}

export const subOrderStatusBadge = (status: string) =>
  SUB_ORDER_STATUS_BADGES[status] ?? 'badge-neutral'

const ROLE_LABELS: Record<string, string> = {
  customer: 'Customer',
  staff: 'Operations staff',
  admin: 'Administrator',
}

export const roleLabel = (role: string) => ROLE_LABELS[role] ?? role
