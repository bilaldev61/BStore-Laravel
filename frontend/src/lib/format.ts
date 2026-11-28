export const formatNumber = (value: number) => value.toLocaleString('en-US')

/**
 * Amounts are stored as plain currency units, so no division is needed here.
 * The storefront renders US dollars; change CURRENCY here if that ever moves.
 */
const CURRENCY = 'USD'

/** Whole-dollar prices drop the trailing ".00"; anything with cents keeps two digits. */
const wholeFormatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: CURRENCY,
  minimumFractionDigits: 0,
  maximumFractionDigits: 0,
})

const centsFormatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: CURRENCY,
})

export function formatPrice(value: number | null | undefined) {
  if (value === null || value === undefined) return null
  // Two formatters rather than a single maximumFractionDigits: 2, because that alone
  // renders 19.5 as "$19.5" and a lone decimal reads like a rounding mistake. An amount
  // is either whole, or it shows real cents.
  return Number.isInteger(value) ? wholeFormatter.format(value) : centsFormatter.format(value)
}

export function formatPercent(part: number, whole: number) {
  if (whole <= 0 || part >= whole) return null
  return `${formatNumber(Math.round(((whole - part) / whole) * 100))}%`
}

/** Locale tag used for every date/time formatting across the app. */
export const LOCALE = 'en-US'

export const formatDate = (value: string) => new Date(value).toLocaleDateString(LOCALE)

export const formatDateTime = (value: string) => new Date(value).toLocaleString(LOCALE)
