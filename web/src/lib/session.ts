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
