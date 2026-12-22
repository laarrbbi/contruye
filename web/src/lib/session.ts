/**
 * What the API client does when a request fails because of the session. A
 * session lasts two hours without a request, and ends at once when the
 * password is changed on another device. Before, the reader got «CSRF token
 * mismatch.» or «Unauthenticated.» printed as they came, with no way to sign
 * in from there.
 *
 * - 419: the form's token belongs to a session that ended. Take a new token
 *   and send the request once more: a guest's request then goes through, and
 *   a signed-in one meets the 401 below.
 * - 401: the reader is not signed in (any more). The app shows them signed
 *   out, so a protected page sends them to the sign-in page and back.
 */
export type SessionFailure = 'new-token' | 'signed-out' | null

export function sessionFailure(status: number | undefined, alreadyRetried: boolean): SessionFailure {
  if (status === 419) return alreadyRetried ? null : 'new-token'
  if (status === 401) return 'signed-out'
  return null
}

let ended = false

/** A signed-in reader's session ended: the sign-in page says so until they sign in again. */
export function markSessionEnded() {
  ended = true
}

export function sessionEnded() {
  return ended
}

export function forgetSessionEnded() {
  ended = false
}

/** The server saying nobody is signed in: no session, or one that ended (`useUser` reads null). Anything else is a failure. */
export function saysSignedOut(status: number | undefined): boolean {
  return status === 401 || status === 419
}

/** A sign-out whose session had ended already (401) is done; any other failure did not sign anyone out. */
export function logoutDone(status: number | undefined): boolean {
  return status === 401
}

/**
 * The API client's answer to a failed request (api/client.ts): a 419 drops
 * the token and the request goes once more with a new one; a 401 shows the
 * reader signed out; anything else is left to the page.
 */
export function sessionErrorHandler<C extends object>(steps: {
  tokenExpired: () => void
  newToken: () => Promise<void>
  resend: (config: C & { csrfRetried?: boolean }) => Promise<unknown>
  signedOut: () => void
}) {
  return async (error: { config?: C & { csrfRetried?: boolean }; response?: { status?: number } }): Promise<unknown> => {
    const config = error.config
    const status = error.response?.status
    if (status === 419) steps.tokenExpired()
    const failure = sessionFailure(status, config?.csrfRetried === true)
    if (failure === 'new-token' && config) {
      config.csrfRetried = true
      await steps.newToken()
      return steps.resend(config)
    }
    if (failure === 'signed-out') steps.signedOut()
    return Promise.reject(error)
  }
}
