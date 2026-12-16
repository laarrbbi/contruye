import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { api } from './client'
import type { Locale, User } from './types'
import { forgetSessionEnded } from '@/lib/session'

export interface RegisterPayload {
  name: string
  email: string
  phone: string
  password: string
  password_confirmation: string
  locale?: Locale
}

export interface LoginPayload {
  email: string
  password: string
}

export interface ForgotPasswordPayload {
  email: string
}

export interface ResetPasswordPayload {
  token: string
  email: string
  password: string
  password_confirmation: string
}

/** The server saying nobody is signed in: no session, or one that ended. */
function signedOutAnswer(error: unknown) {
  const status = isAxiosError(error) ? error.response?.status : undefined
  return status === 401 || status === 419
}

/**
 * Who is signed in: the user, or null when the server says nobody is.
 * Anything else (offline, a fault on its side, too many requests) is an
 * error, not "signed out": a blip on /me sent a signed-in student to the
 * sign-in page (C102). Protected pages offer to try again.
 */
export function useUser() {
  return useQuery<User | null>({
    queryKey: ['user'],
    queryFn: async () => {
      try {
        const { data } = await api.get('/me')
        return data.data as User
      } catch (error) {
        if (signedOutAnswer(error)) return null
        throw error
      }
    },
    staleTime: 5 * 60 * 1000,
    retry: 1,
  })
}

export interface ProfilePayload {
  name?: string
  phone?: string
  province_id?: number | null
  locale?: Locale
  billing_name?: string | null
  billing_nif?: string | null
  billing_address?: string | null
}

/**
 * Update the signed-in user's own details (name, phone, province, language,
 * invoice details). The `['user']` cache is patched so every partner filter
 * reacts at once.
 */
export function useUpdateProfile() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: ProfilePayload) => {
      const { data } = await api.patch('/me', payload)
      return data.data as User
    },
    onSuccess: (user) => {
      qc.setQueryData(['user'], user)
    },
  })
}

/**
 * Someone signed in. What was loaded for whoever was here before goes: a
 * session that ends leaves its pages in the cache, and the next person to
 * sign in on this computer may be someone else.
 */
function signedIn(qc: QueryClient, user: User) {
  qc.removeQueries({ predicate: (query) => query.queryKey[0] !== 'user' })
  qc.setQueryData(['user'], user)
  forgetSessionEnded()
}

export function useLogin() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: LoginPayload) => {
      const { data } = await api.post('/login', payload)
      return data.data as User
    },
    onSuccess: (user) => {
      signedIn(qc, user)
    },
  })
}

export function useRegister() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: RegisterPayload) => {
      const { data } = await api.post('/register', payload)
      return data.data as User
    },
    onSuccess: (user) => {
      signedIn(qc, user)
    },
  })
}

export function useForgotPassword() {
  return useMutation({
    mutationFn: async (payload: ForgotPasswordPayload) => {
      await api.post('/forgot-password', payload)
    },
  })
}

export function useResetPassword() {
  return useMutation({
    mutationFn: async (payload: ResetPasswordPayload) => {
      await api.post('/reset-password', payload)
    },
  })
}

/**
 * Sign out. A session that had ended already counts as signed out (C102):
 * «Cerrar sesión» did nothing then. A request that failed on the way did not
 * sign anyone out, and says so: the session may still be open on this
 * computer.
 */
export function useLogout() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async () => {
      try {
        await api.post('/logout')
      } catch (error) {
        if (isAxiosError(error) && error.response?.status === 401) return
        throw error
      }
    },
    onSuccess: () => {
      qc.setQueryData(['user'], null)
      qc.clear()
      // Signed out on purpose: the sign-in page has nothing to explain.
      forgetSessionEnded()
    },
  })
}
