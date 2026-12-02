import { test, expect } from '../fixture'
import { CONTACT_COPY, syntheticEnquiry } from '../fixtures/test-data'
import { ROUTES } from '../fixtures/urls'
import {
  chooseSubject,
  enquiryForm,
  expectBlockedSubmit,
  expectEmptyHoneypot,
  expectFormError,
  expectSuccess,
  fillEnquiry,
  interceptEnquiries,
  sendButton,
} from '../helpers/forms'
import { firstProductSlug } from '../helpers/catalog'
import { goToContactFromFooter, openProduct } from '../helpers/product'
import { allowsEnquirySubmit } from '../helpers/settings'
import { assertStayedOnStorefront, gotoReady, gotoShell } from '../helpers/nav'

/**
 * Visitor 4 - the shopper who wants to ask something.
 *
 * The storefront has one public enquiry form, and it lives on /contacts rather than on a
 * product page, so the journey walks the route a real shopper uses: read a listing, then
 * the footer's "Contact us".
 *
 * Nothing is submitted by default. Client-side validation runs first, so the three failure
 * branches never touch the backend; the happy path is then intercepted and aborted, which
 * proves the form built a correct POST without leaving a ContactMessage row (and without
 * queueing an email) behind. A real submission needs BSTORE_ALLOW_ENQUIRY_SUBMIT=1 on a
 * local origin, and the fixture's address is on example.com - an RFC 2606 reserved domain
 * no mail system can deliver to.
 */

test.describe('Visitor 4 · enquiry', () => {
  test('client-side validation catches every incomplete case', async ({ page }) => {
    await gotoReady(page, ROUTES.home)
    const { slug } = await firstProductSlug(page)
    await openProduct(page, slug)
    await goToContactFromFooter(page)

    await expect(enquiryForm(page)).toBeVisible()
    await expect(page.getByRole('heading', { level: 1, name: /^Contact/ })).toBeVisible()

    await test.step('nothing typed at all', async () => {
      await sendButton(page).click()
      await expectFormError(page, CONTACT_COPY.missingNameOrEmail)
    })

    await test.step('name and email, but no subject', async () => {
      await page.getByLabel('Name').fill(syntheticEnquiry.name)
      await page.getByLabel('Email').fill(syntheticEnquiry.email)
      await sendButton(page).click()
      await expectFormError(page, CONTACT_COPY.missingSubject)
    })

    await test.step('subject set, message too short', async () => {
      await chooseSubject(page)
      await page.getByLabel('Message').fill('too short')
      await sendButton(page).click()
      await expectFormError(page, CONTACT_COPY.shortMessage)
    })

    // The three branches above all return before setSending, so no request was made: the
    // failure copy from the aborted path must not be on screen.
    await expect(page.getByText(CONTACT_COPY.blocked)).toHaveCount(0)
    await assertStayedOnStorefront(page)
  })

  test('a complete enquiry builds a valid POST, which the suite blocks by default', async ({ page }, testInfo) => {
    // /contacts has no #products section, so the shell-only wait applies here.
    await gotoShell(page, ROUTES.contacts)
    await expect(enquiryForm(page)).toBeVisible()

    // Attached before typing so no click can slip a request through to the backend.
    const captured = interceptEnquiries(page)

    await test.step('fill every field with synthetic data', async () => {
      await fillEnquiry(page, syntheticEnquiry)
      const subject = await chooseSubject(page)
      expect(subject.length, 'the subject select produced no value').toBeGreaterThan(0)
    })

    await test.step('the honeypot stays empty, as a human visitor would leave it', async () => {
      await expectEmptyHoneypot(page)
    })

    await expect(sendButton(page)).toBeEnabled()

    if (!allowsEnquirySubmit()) {
      await test.step('submit, and have the request aborted before it leaves the browser', async () => {
        await expectBlockedSubmit(page, captured)

        const body = captured.bodies[0]
        expect(body, 'the request carried no JSON body').toBeTruthy()
        expect(body).toMatchObject({
          name: syntheticEnquiry.name,
          email: syntheticEnquiry.email,
          phone: syntheticEnquiry.phone,
          message: syntheticEnquiry.message,
        })
        // The honeypot is a frontend-only field; the payload the API sees must not carry it.
        expect(body).not.toHaveProperty('company')

        testInfo.annotations.push({
          type: 'enquiry-blocked',
          description: `one POST /contact intercepted and aborted (${subjectLine(captured.bodies[0])}); set BSTORE_ALLOW_ENQUIRY_SUBMIT=1 on a local origin to send it`,
        })
      })

      // The form keeps its content after a failed send, which is what a shopper expects.
      await expect(page.getByLabel('Email')).toHaveValue(syntheticEnquiry.email)
    } else {
      await test.step('writes allowed on a local origin, so the enquiry really goes out', async () => {
        // Clear the interception so the request can reach the backend (MAIL_MAILER=log).
        await page.unroute('**/contact')
        await sendButton(page).click()
        await expectSuccess(page)
        testInfo.annotations.push({
          type: 'enquiry-sent',
          description: 'a ContactMessage row was created locally and an email was written to the log driver',
        })
      })
    }

    await assertStayedOnStorefront(page)
  })
})

/** The subject the payload carried, for the annotation line. */
function subjectLine(body: Record<string, unknown> | undefined): string {
  const subject = body?.subject
  return typeof subject === 'string' && subject ? subject : 'no subject'
}
