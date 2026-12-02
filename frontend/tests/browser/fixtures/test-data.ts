/**
 * Values a journey types into a form, plus the copy a journey asserts against.
 *
 * Nothing here is real customer data. The email domain is example.com, which RFC 2606
 * reserves for documentation and which no mail system can deliver to - so an accidental
 * submit cannot reach a person even if the local mailer were pointed at a real host.
 */

/** Mirrors the validation branches in src/features/site/contact-form.tsx. */
export const CONTACT_COPY = {
  missingNameOrEmail: 'Please add your name and a valid email address.',
  missingSubject: 'Please choose a subject.',
  shortMessage: 'Your message should be at least 10 characters.',
  success: 'Thanks — your message has been received',
  /** lib/api/client.ts turns a failed fetch into ApiError('Could not reach the server.'). */
  blocked: 'Could not reach the server.',
  send: 'Send message',
  sending: 'Sending…',
} as const

const RUN_TAG = `${Date.now().toString(36)}${Math.floor(Math.random() * 1e4).toString(36)}`

/** One synthetic enquiry per test run, so a staging inbox shows the run that made it. */
export const syntheticEnquiry = {
  name: `Playwright Visitor ${RUN_TAG}`,
  email: `playwright+${RUN_TAG}@example.com`,
  phone: '+1 555 0100',
  message: `Automated browser journey ${RUN_TAG}. No action needed - this is a synthetic visit.`,
} as const

/**
 * The storefront renders prices through Intl.NumberFormat('en-US', USD), so whole
 * amounts come out as "$1,299" and amounts with cents as "$19.50".
 */
export const PRICE_PATTERN = /\$\s?[\d,]+(?:\.\d{2})?/

export const SEARCH_MIN_TERM = 2

/** Turns a discovered product name into a term the API is guaranteed to match. */
export function termFromName(name: string): string {
  const word = name
    .split(/[^A-Za-z0-9]+/)
    .map((piece) => piece.trim())
    .find((piece) => piece.length >= SEARCH_MIN_TERM)
  return word ?? name.slice(0, SEARCH_MIN_TERM).trim()
}
