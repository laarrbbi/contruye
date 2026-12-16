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
