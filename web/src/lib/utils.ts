import { type ClassValue, clsx } from 'clsx'
import type { TFunction } from 'i18next'
import { twMerge } from 'tailwind-merge'

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

/**
 * Maps an interface locale to the BCP-47 tag used for numbers and dates.
 * Spain is the market: Spanish is es-ES, and English is en-GB, which keeps
 * day-first dates instead of switching a buyer in Spain to US conventions.
 */
export function intlLocale(locale: string | undefined): string {
  switch (locale) {
    case 'en':
      return 'en-GB'
    case 'fr':
      return 'fr-FR'
    // Arabic text, Latin digits: amounts read the same as on the invoice and
    // the bank transfer (App\Support\Money does the same).
    case 'ar':
      return 'ar-u-nu-latn'
    case 'ru':
      return 'ru-RU'
    case 'uk':
      return 'uk-UA'
    default:
      return 'es-ES'
  }
}

/**
 * Prices are whole euros. Grouping is forced so 1490 reads "1.490 €", as the
 * server's e-mails and pages write it (App\Support\Money): browsers follow
 * CLDR, which leaves four-digit Spanish amounts ungrouped.
 */
export function formatPrice(amount: number, currency: 'EUR', locale: string) {
  return new Intl.NumberFormat(intlLocale(locale), {
    style: 'currency',
    currency,
    maximumFractionDigits: 0,
    useGrouping: 'always',
  }).format(amount)
}

export function formatNumber(value: number, locale: string) {
  return new Intl.NumberFormat(intlLocale(locale)).format(value)
}

export function formatDuration(seconds: number, t: TFunction): string | null {
  // Zero means the lesson has not been filmed yet — the column defaults to 0.
  // Rendering "0 min" on every lesson makes a full programme look empty, so
  // callers get null and show nothing instead.
  if (!seconds || seconds <= 0) return null

  // Whole minutes, at least one, rounded once: a 29-second film is «1 min»,
  // never «0 min», and 59 min 50 s is «1 h 00», never «60 min».
  const total = Math.max(1, Math.round(seconds / 60))
  const h = Math.floor(total / 60)
  const m = total % 60
  if (h > 0) return t('common.durationHM', { h, m: String(m).padStart(2, '0') })
  return t('common.durationM', { m })
}

/**
 * `ltr` for a text with no right-to-left letters in it ("m²/€", "IVA 21 %",
 * "DB SI"), so a formula or a unit reads in its own order inside an Arabic
 * page instead of being reordered by the page's direction. A text with
 * Arabic in it keeps the page's direction (undefined).
 */
export function latinDir(text: string): 'ltr' | undefined {
  return /[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFF]/.test(text) ? undefined : 'ltr'
}

/** A fraction as a percentage: 0.21 → «21 %», 0.0015 → «0,15 %». */
export function formatPercent(value: number, locale: string): string {
  return new Intl.NumberFormat(intlLocale(locale), { style: 'percent', maximumFractionDigits: 2 }).format(value)
}

/**
 * An amount from its cents (an invoice, a partial refund): exact to the cent
 * and grouped from four digits, as the invoice writes it («1.490,00 €»).
 */
export function formatCents(cents: number, locale: string): string {
  return new Intl.NumberFormat(intlLocale(locale), { style: 'currency', currency: 'EUR', useGrouping: 'always' }).format(cents / 100)
}
