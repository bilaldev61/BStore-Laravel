import { createContext, useContext } from 'react'
import type { User } from '../../types/api'
import type * as authApi from './api'

export type AuthState = {
  user: User | null
  ready: boolean
  login: (input: authApi.LoginInput) => Promise<void>
  register: (input: authApi.RegisterInput) => Promise<void>
  logout: () => Promise<void>
  /** Replaces the session user with the fresh server version, after a role change or a new store. */
  setUser: (user: User) => void
}

export const AuthContext = createContext<AuthState | null>(null)

export function useAuth() {
  const context = useContext(AuthContext)
  if (context === null) throw new Error('useAuth must be used inside an AuthProvider.')
  return context
}
