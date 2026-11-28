import { cartSessionStore } from '../../lib/api/client'

/**
 * Guest cart identifier. It is created once and kept in the browser so the guest cart
 * can be recovered between visits and after signing in to an account.
 */
function create(): string {
  const random = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('')
  return `${random}${Date.now().toString(36)}`.slice(0, 40)
}

export const cartSession = {
  get(): string {
    const stored = cartSessionStore.get()
    if (stored && /^[A-Za-z0-9._-]{16,64}$/.test(stored)) return stored

    const value = create()
    cartSessionStore.set(value)
    return value
  },
}
