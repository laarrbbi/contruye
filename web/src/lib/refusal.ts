import { isAxiosError } from 'axios'

/**
 * 403 or 404 among the errors of a page that did not load: the server's
 * answer about the reader or the address (not enrolled, not owned, no such
 * thing), which trying again does not change. Anything else failed on the
 * way and can be tried again.
 */
export function refusal(...errors: unknown[]): 403 | 404 | undefined {
  for (const error of errors) {
    const status = isAxiosError(error) ? error.response?.status : undefined
    if (status === 403 || status === 404) return status
  }
  return undefined
}

/**
 * What the server said about a request it did not carry out, in its own
 * words, which are in the reader's language: the first message for one of
 * `fields` (in that order), else for any other field, else its message. Null
 * when no answer came back (offline, a connection cut) or the answer holds no
 * words: the page then says it in its own.
 */
export function serverMessage(error: unknown, fields: string[] = []): string | null {
  const data: unknown = isAxiosError(error) ? error.response?.data : undefined
  if (typeof data !== 'object' || data === null) return null
  const { errors, message } = data as { errors?: unknown; message?: unknown }
  if (typeof errors === 'object' && errors !== null) {
    const byField = errors as Record<string, unknown>
    for (const field of [...fields, ...Object.keys(byField)]) {
      const first: unknown = Array.isArray(byField[field]) ? byField[field][0] : undefined
      if (typeof first === 'string' && first !== '') return first
    }
  }
  return typeof message === 'string' && message !== '' ? message : null
}
