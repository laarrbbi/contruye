import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { LOCALES, LOCALE_NAMES, isRtl, type Locale } from '@/i18n/locales'
import { AUTHORED, fromFiles } from './languages'

export interface LanguageTab {
  locale: Locale
  /** The direction the language is written in, for its fields. */
  dir: 'rtl' | 'ltr'
  /** Its text comes from the course's translation files: shown, never sent. */
  readOnly: boolean
}

/** How a field of a language whose text comes from the files looks. */
export const READ_ONLY_FIELD = 'bg-muted text-muted-foreground'

/**
 * A text the admin writes in each language, a tab for each: Spanish, which the
 * others fall back to, then the translations, all optional. In the
 * instructor's course a language its translation files hold is shown
 * read-only, saying where it is corrected.
 */
export function LanguageTabs({
  filled,
  invalid,
  files,
  children,
}: {
  /** Whether a language has its text: a dot on its tab. */
  filled: (locale: Locale) => boolean
  /** Whether a field of a language has an error: a red dot on its tab. */
  invalid?: (locale: Locale) => boolean
  /** The languages whose text comes from the course's translation files. */
  files?: readonly string[]
  children: (tab: LanguageTab) => ReactNode
}) {
  const { t } = useTranslation()

  return (
    <Tabs defaultValue={AUTHORED}>
      {/* Six even columns at any width; 40px to a finger. */}
      <TabsList className="grid h-auto w-full grid-cols-6">
        {LOCALES.map((locale) => (
          <TabsTrigger key={locale} value={locale} className="px-1 [@media(pointer:coarse)]:py-2.5" title={LOCALE_NAMES[locale]}>
            <span aria-hidden>{locale.toUpperCase()}</span>
            <span className="sr-only">{LOCALE_NAMES[locale]}</span>
            {invalid?.(locale) ? (
              <span aria-hidden className="h-1.5 w-1.5 rounded-full bg-destructive" />
            ) : (
              filled(locale) && <span aria-hidden className="h-1.5 w-1.5 rounded-full bg-or" />
            )}
          </TabsTrigger>
        ))}
      </TabsList>
      {LOCALES.map((locale) => {
        const readOnly = fromFiles(locale, files)
        const language = LOCALE_NAMES[locale]
        return (
          <TabsContent key={locale} value={locale} className="space-y-4 pt-3">
            <p className="text-xs text-muted-foreground">
              {locale === AUTHORED
                ? t('admin.languages.authored')
                : readOnly
                  ? t('admin.languages.fromFiles', { language })
                  : t('admin.languages.optional', { language })}
            </p>
            {children({ locale, dir: isRtl(locale) ? 'rtl' : 'ltr', readOnly })}
          </TabsContent>
        )
      })}
    </Tabs>
  )
}
