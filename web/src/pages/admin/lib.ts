import { useTranslation } from 'react-i18next'
import type { OrderMethod } from '@/api/admin'
import { intlLocale } from '@/lib/utils'
import { BUSINESS_TIMEZONE, businessDay } from '@/lib/businessDate'

export { applyServerErrors } from '@/lib/serverErrors'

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
