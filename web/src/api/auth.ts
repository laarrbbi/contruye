import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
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

export function useUser() {
  return useQuery<User | null>({
    queryKey: ['user'],
    queryFn: async () => {
      try {
        const { data } = await api.get('/me')
        return data.data as User
      } catch {
        return null
      }
    },
    staleTime: 5 * 60 * 1000,
    retry: false,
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

export function useLogout() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async () => {
      await api.post('/logout')
    },
    onSuccess: () => {
      qc.setQueryData(['user'], null)
      qc.clear()
    },
  })
}
