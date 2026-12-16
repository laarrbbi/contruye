/**
 * The days the academy counts in: Madrid (`app.business_timezone` on the
 * server). A day the admin types is that day there, and an instant is shown as
 * the day it falls on there, whatever the reader's clock says: an invoice dated
 * 1 January read in New York is still 1 January.
 */
export const BUSINESS_TIMEZONE = 'Europe/Madrid'

/**
 * The day of the business calendar an instant (or a YYYY-MM-DD day) falls on,
 * as <input type="date"> writes it; '' when there is none or it is not a date.
 */
export function businessDay(iso: string | null | undefined): string {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return ''
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: BUSINESS_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const part = (type: Intl.DateTimeFormatPartTypes) => parts.find((p) => p.type === type)?.value ?? ''
  return `${part('year')}-${part('month')}-${part('day')}`
}
