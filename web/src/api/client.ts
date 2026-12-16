import axios, { type InternalAxiosRequestConfig } from 'axios'
import i18n from '@/i18n'
import { isLocale, storedLocale } from '@/i18n/locales'
import { sessionFailure } from '@/lib/session'

/**
 * Where the API answers. «same-origin»: on this site's own /api, as the Vercel
 * preview serves it (vercel.json); otherwise its full address.
 */
const configuredApi = import.meta.env.VITE_API_URL ?? 'http://localhost:8000'
export const API_URL = configuredApi === 'same-origin' ? '' : configuredApi

export const api = axios.create({
  baseURL: `${API_URL}/api`,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
  },
})

let csrfReady = false

/** Sanctum SPA auth: fetch the CSRF cookie once before any mutating request. */
export async function ensureCsrf() {
  if (csrfReady) return
  await axios.get(`${API_URL}/sanctum/csrf-cookie`, { withCredentials: true })
  csrfReady = true
}

api.interceptors.request.use(async (config) => {
  const method = (config.method ?? 'get').toLowerCase()
  if (method !== 'get' && method !== 'head') {
    await ensureCsrf()
  }
  // The language on screen, not only the stored choice: a first visit to an
  // app page takes the browser's language without storing it, and course
  // text asked for in another language would come back as Spanish under an
  // English (or French…) interface, labelled "not translated yet".
  config.headers['Accept-Language'] = isLocale(i18n.language) ? i18n.language : (storedLocale() ?? 'es')
  return config
})

let onSignedOut: () => void = () => {}

/** Set once by main.tsx: what the app does when the API says the reader is not signed in. */
export function whenSignedOut(handler: () => void) {
  onSignedOut = handler
}

api.interceptors.response.use(
  (res) => res,
  async (error) => {
    const config: (InternalAxiosRequestConfig & { csrfRetried?: boolean }) | undefined = error.config
    const status: number | undefined = error.response?.status

    // The token is from a session that ended: the next attempt asks for a new one.
    if (status === 419) {
      csrfReady = false
    }

    const failure = sessionFailure(status, config?.csrfRetried === true)
    if (failure === 'new-token' && config) {
      config.csrfRetried = true
      await ensureCsrf()
      return api.request(config)
    }
    if (failure === 'signed-out') {
      onSignedOut()
    }
    return Promise.reject(error)
  },
)
