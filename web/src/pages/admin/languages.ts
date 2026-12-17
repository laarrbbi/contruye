import { LOCALES, isLocale, type Locale } from '@/i18n/locales'

/** The language the course is written in: every other falls back to it. */
export const AUTHORED: Locale = LOCALES[0]

/** A text in each language, by field name: `title_es`, `title_en`… */
type Texts<F extends string, T> = Partial<Record<`${F}_${Locale}`, T>>

/** A field's name in each language: title_es, title_en… */
export function localizedKeys<F extends string>(field: F): `${F}_${Locale}`[] {
  return LOCALES.map((locale) => `${field}_${locale}` as const)
}

/**
 * Whether a language's text of the instructor's course comes from its
 * translation files (traducciones/, loaded at every deploy): the admin reads
 * it, and corrects the file.
 */
export function fromFiles(locale: Locale, files: readonly string[] | undefined): boolean {
  return locale !== AUTHORED && (files ?? []).includes(locale)
}

/** A form's values for a text in each language: '' where there is none. */
export function localizedValues<F extends string>(field: F, item: Texts<F, string | null> | null | undefined) {
  const values = {} as Record<`${F}_${Locale}`, string>
  for (const key of localizedKeys(field)) values[key] = item?.[key] ?? ''
  return values
}

/**
 * What a form sends for a text in each language: blank is null (the student
 * reads the Spanish), and a language whose text comes from the translation
 * files is not sent at all.
 */
export function localizedPayload<F extends string>(
  field: F,
  values: Record<`${F}_${Locale}`, string>,
  files?: readonly string[],
) {
  const payload: Texts<F, string | null> = {}
  for (const locale of LOCALES) {
    if (fromFiles(locale, files)) continue
    const key = `${field}_${locale}` as const
    payload[key] = values[key].trim() || null
  }
  return payload
}

/** An item's text in the admin's language, or its Spanish where it has none. */
export function textIn<F extends string>(item: Texts<F, string | null> | null | undefined, field: F, language: string): string {
  const own = isLocale(language) ? item?.[`${field}_${language}`] : null
  return own || item?.[`${field}_${AUTHORED}`] || ''
}
