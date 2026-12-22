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

/** The words of the answer to a request the server did not carry out: the first message of each field, and its own. */
function answerOf(error: unknown): { fields: Map<string, string>; message: string | null } {
  const data: unknown = isAxiosError(error) ? error.response?.data : undefined
  const { errors, message } = (typeof data === 'object' && data !== null ? data : {}) as { errors?: unknown; message?: unknown }
  const fields = new Map<string, string>()
  if (typeof errors === 'object' && errors !== null) {
    for (const [field, messages] of Object.entries(errors)) {
      const first: unknown = Array.isArray(messages) ? messages[0] : undefined
      if (typeof first === 'string' && first !== '') fields.set(field, first)
    }
  }
  return { fields, message: typeof message === 'string' && message !== '' ? message : null }
}

/**
 * What the server said about a request it did not carry out, in its own
 * words, which are in the reader's language: the first message for one of
 * `fields` (in that order), else for any other field, else its message. Null
 * when no answer came back (offline, a connection cut) or the answer holds no
 * words: the page then says it in its own.
 */
export function serverMessage(error: unknown, fields: string[] = []): string | null {
  const said = answerOf(error)
  const named = fields.find((field) => said.fields.has(field))
  return (named === undefined ? [...said.fields.values()][0] : said.fields.get(named)) ?? said.message
}

/**
 * All the server said about a form it refused, for a form that lists it in
 * one place: the first message of each field, each once, else its message.
 * Empty when `serverMessage` is null: the page then says it in its own words.
 */
export function serverMessages(error: unknown): string[] {
  const { fields, message } = answerOf(error)
  if (fields.size > 0) return [...new Set(fields.values())]
  return message === null ? [] : [message]
}

/** The seconds a 429 asks to wait (Retry-After), at most a minute, 30 when it does not say; null for any other failure. */
export function retryAfterSeconds(error: unknown): number | null {
  if (!isAxiosError(error) || error.response?.status !== 429) return null
  const seconds = Number(error.response.headers?.['retry-after'])
  return Number.isFinite(seconds) && seconds > 0 ? Math.min(seconds, 60) : 30
}
