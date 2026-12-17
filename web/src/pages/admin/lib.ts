import { useTranslation } from 'react-i18next'
import { isAxiosError } from 'axios'
import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import type { OrderMethod } from '@/api/admin'
import { apiErrorMessage } from '@/api/orders'
import { intlLocale } from '@/lib/utils'
import { BUSINESS_TIMEZONE, businessDay } from '@/lib/businessDate'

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
  return apiErrorMessage(error) ?? fallbackMessage
}

/** A day (or the day an instant falls on, in Madrid) in the reader's language. */
export function formatDate(iso: string | null | undefined, locale: string): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'
  return date.toLocaleDateString(intlLocale(locale), { timeZone: BUSINESS_TIMEZONE })
}

/**
 * An instant in the reader's language, «—» when there is none or the browser
 * cannot read it: `Intl.DateTimeFormat.format` throws on an invalid date, and
 * took the whole page down with it.
 */
export function formatDateTime(
  iso: string | null | undefined,
  locale: string,
  options: Intl.DateTimeFormatOptions = { dateStyle: 'medium', timeStyle: 'short' },
): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat(intlLocale(locale), options).format(date)
}

/**
 * The day an instant falls on in Madrid, for <input type="date">: the UTC day
 * of a piece published at 00:30 there was the day before, and a save moved it.
 */
export const toDateInputValue = businessDay

export { useDebouncedValue } from '@/hooks/useDebouncedValue'

/** Hook returning a localized label for a payment method (admin.method.*). */
export function useMethodLabel() {
  const { t } = useTranslation()
  return (method: OrderMethod) => t(`admin.method.${method}`)
}
