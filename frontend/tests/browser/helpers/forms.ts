import { expect, type Locator, type Page } from '@playwright/test'
import { CONTACT_COPY } from '../fixtures/test-data'

/**
 * Contact-form interactions and the write gate around it.
 *
 * The storefront has exactly one public enquiry form (src/features/site/contact-form.tsx)
 * and its validation runs client-side before any request is made, so the three failure
 * branches can be exercised with the backend never receiving a POST.
 *
 * When a real submit is not explicitly allowed, the request is intercepted and aborted.
 * Aborting is deliberate: it proves the form was valid enough to build a request, keeps
 * the payload observable for assertions, and leaves no ContactMessage row behind.
 */

/** The header's search form carries role="search" and sits outside <main>, so this is unique. */
export const enquiryForm = (page: Page): Locator => page.locator('main form')

export const sendButton = (page: Page) => enquiryForm(page).getByRole('button', { name: CONTACT_COPY.send })
export const honeypot = (page: Page) => enquiryForm(page).locator('input[name="company"]')

/**
 * Client-side validation messages. The transient "Sending…" label is deliberately not
 * asserted: an aborted request resolves faster than a poll interval, so it would be a
 * flaky assertion rather than a meaningful one.
 */
export async function expectFormError(page: Page, message: string): Promise<void> {
  await expect(page.getByText(message)).toBeVisible()
}

export async function chooseSubject(page: Page): Promise<string> {
  const subject = enquiryForm(page).getByLabel('Subject')
  // Index 1 is the first real option; index 0 is the disabled "Select a subject" placeholder.
  await subject.selectOption({ index: 1 })
  const value = await subject.inputValue()
  expect(value).not.toBe('')
  return value
}

type EnquiryValues = { name: string; email: string; phone?: string; message: string }

export async function fillEnquiry(page: Page, values: EnquiryValues): Promise<void> {
  const form = enquiryForm(page)
  await form.getByLabel('Name').fill(values.name)
  await form.getByLabel('Email').fill(values.email)
  if (values.phone) await form.getByLabel('Phone').fill(values.phone)
  await form.getByLabel('Message').fill(values.message)
}

/** Attaches before the click so the request cannot slip through to the backend. */
export function interceptEnquiries(page: Page): { bodies: Record<string, unknown>[] } {
  const captured: { bodies: Record<string, unknown>[] } = { bodies: [] }

  page.route('**/contact', (route) => {
    const body = route.request().postData()
    captured.bodies.push(body ? JSON.parse(body) : {})
    return route.abort()
  })

  return captured
}

export async function expectBlockedSubmit(page: Page, captured: { bodies: Record<string, unknown>[] }): Promise<void> {
  await sendButton(page).click()
  await expect(page.getByText(CONTACT_COPY.blocked)).toBeVisible()
  expect(captured.bodies.length, 'the form never attempted a request - did client validation block it?').toBe(1)
}

export async function expectEmptyHoneypot(page: Page): Promise<void> {
  await expect(honeypot(page)).toHaveValue('')
}

export async function expectSuccess(page: Page): Promise<void> {
  await expect(page.getByText(CONTACT_COPY.success)).toBeVisible()
  // The component swaps the form for a notice, so a second submission is impossible.
  await expect(sendButton(page)).toHaveCount(0)
}
