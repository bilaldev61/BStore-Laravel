import { api } from '../../lib/api/client'

export type ContactInput = {
  name: string
  email: string
  phone?: string
  subject?: string
  message: string
}

/** Public endpoint; no auth required. Returns the stored message. */
export const sendContactMessage = (input: ContactInput) =>
  api<{ data: unknown }>('/contact', { method: 'POST', body: input })
