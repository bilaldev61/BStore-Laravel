import { useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { ApiError } from '../../lib/api/client'
import { Field, FormError, FormNotice, inputClass } from '../account/form-controls'
import { sendContactMessage } from './api'

const EMPTY = { name: '', email: '', phone: '', subject: '', message: '', company: '' }

// Fixed subject choices; the buyer picks one instead of typing freely.
const SUBJECTS = [
  'Order enquiry',
  'Shipping & delivery',
  'Returns & refunds',
  'Product question',
  'Report a problem',
  'Partnership / business',
  'Other',
]

/**
 * Storefront contact form. Posts to the public /contact endpoint; an admin reads and
 * answers the enquiry on the Contact Messages screen of the panel.
 */
export function ContactForm() {
  const [form, setForm] = useState(EMPTY)
  const [sending, setSending] = useState(false)
  const [sent, setSent] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const update =
    (key: keyof typeof EMPTY) =>
    (event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) =>
      setForm((current) => ({ ...current, [key]: event.target.value }))

  async function submit(event: FormEvent) {
    event.preventDefault()
    setError(null)

    if (form.name.trim() === '' || form.email.trim() === '') {
      setError('Please add your name and a valid email address.')
      return
    }
    if (form.subject === '') {
      setError('Please choose a subject.')
      return
    }
    if (form.message.trim().length < 10) {
      setError('Your message should be at least 10 characters.')
      return
    }

    setSending(true)
    try {
      await sendContactMessage({
        name: form.name.trim(),
        email: form.email.trim(),
        phone: form.phone.trim() || undefined,
        subject: form.subject.trim(),
        message: form.message.trim(),
      })
      setForm(EMPTY)
      setSent(true)
    } catch (err) {
      setError(
        err instanceof ApiError && err.errors
          ? Object.values(err.errors).flat().join(' ')
          : err instanceof ApiError
            ? err.message
            : 'Could not reach the server. Please try again.',
      )
    } finally {
      setSending(false)
    }
  }

  if (sent) {
    return (
      <div className="card space-y-3 px-5 py-6">
        <FormNotice message="Thanks — your message has been received. Our team will reply as soon as possible." />
        <button type="button" className="btn btn-secondary btn-sm" onClick={() => setSent(false)}>
          Send another message
        </button>
      </div>
    )
  }

  return (
    <form onSubmit={submit} className="card grid gap-4 px-5 py-6" noValidate>
      <h2 className="text-sm font-bold text-fg">Send us a message</h2>

      <FormError message={error} />

      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Name" required>
          <input className={inputClass} value={form.name} onChange={update('name')} maxLength={120} autoComplete="name" />
        </Field>
        <Field label="Email" required>
          <input className={inputClass} type="email" value={form.email} onChange={update('email')} maxLength={180} autoComplete="email" />
        </Field>
        <Field label="Phone" hint="Optional">
          <input className={inputClass} value={form.phone} onChange={update('phone')} maxLength={30} autoComplete="tel" />
        </Field>
        <Field label="Subject" required>
          <select className="select mt-1" value={form.subject} onChange={update('subject')}>
            <option value="" disabled>
              Select a subject
            </option>
            {SUBJECTS.map((option) => (
              <option key={option} value={option}>
                {option}
              </option>
            ))}
          </select>
        </Field>
      </div>

      <Field label="Message" required hint="At least 10 characters.">
        <textarea className={inputClass} value={form.message} onChange={update('message')} maxLength={5000} rows={5} />
      </Field>

      {/* Honeypot: hidden from real visitors, bots fill it and the server rejects it. */}
      <input
        type="text"
        name="company"
        value={form.company}
        onChange={update('company')}
        tabIndex={-1}
        autoComplete="off"
        aria-hidden
        className="absolute -left-[9999px] size-0 opacity-0"
      />

      <div>
        <button type="submit" className="btn btn-primary" disabled={sending}>
          {sending ? 'Sending…' : 'Send message'}
        </button>
      </div>
    </form>
  )
}
