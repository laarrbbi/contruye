// How a server's refusal reaches an admin form. Plain TypeScript, so the web
// tests (Node's runner) read it as it is: the admin pages import it through
// pages/admin/lib.ts and api/admin.ts.
import { isAxiosError } from 'axios'
import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import type { CashQuote } from '@/api/admin'

/** The server's own message about a request it refused, if it said one. */
function serverSaid(error: unknown): string | undefined {
  if (!isAxiosError(error)) return undefined
  return (error.response?.data as { message?: string } | undefined)?.message
}

/**
 * Maps a Laravel 422 validation error onto react-hook-form fields.
 * Returns the message to display: the fields' errors the form has nowhere
 * to show, or, for any other refusal (a 409 «already sold», a 403), the
 * server's own message; the fallback when the server said nothing. Null when
 * every error was attached to a field.
 */
export function applyServerErrors<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  fallbackMessage: string,
  fieldMap?: Record<string, Path<T>>,
  /** Fields the form actually registers. Anything else has nowhere to render. */
  knownFields?: readonly string[],
): string | null {
  if (isAxiosError(error) && error.response?.status === 422) {
    const data = error.response.data as { message?: string; errors?: Record<string, string[]> }
    const entries = Object.entries(data.errors ?? {})
    if (entries.length > 0) {
      const orphaned: string[] = []

      for (const [field, messages] of entries) {
        const target = (fieldMap?.[field] ?? field) as Path<T>

        // Setting an error on a field the form does not register attaches it
        // to nothing: the dialog refuses to close and says why nowhere. Show
        // those messages instead of swallowing them.
        if (knownFields && !knownFields.includes(target as string)) {
          orphaned.push(messages[0])
          continue
        }

        setError(target, { type: 'server', message: messages[0] })
      }

      return orphaned.length > 0 ? orphaned.join(' ') : null
    }
    return data.message ?? fallbackMessage
  }
  return serverSaid(error) ?? fallbackMessage
}

/** The new quote of a cash order refused because its price changed (409), or null. */
export function priceChangedQuote(error: unknown): CashQuote | null {
  if (!isAxiosError(error) || error.response?.status !== 409) return null
  return (error.response.data as { data?: { quote?: CashQuote } } | undefined)?.data?.quote ?? null
}
