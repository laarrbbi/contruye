// With its extension, so that Node's test runner can load this file too (`npm test`).
import { LOCALES, isLocale, type Locale } from './locales.ts'

/**
 * One URL per language for the public pages, the ones search engines index:
 * Spanish at the root (/, /cursos, /cursos/…, /calculadora-precio-solar, /noticias, /noticias/…), every other language under its
 * code (/en, /fr, /ar, /ru, /uk). The server renders the same URLs with their
 * own head (api/routes/seo.php, api/app/Support/LocalizedUrl.php).
 */
const PUBLIC_PAGE = /^\/(?:cursos(?:\/[^/]+)?|calculadora-precio-solar|noticias(?:\/[^/]+)?|data-centers|nicolas-ia)?\/?$/

/** Every language but Spanish, the one at the root: each under its code. */
type PrefixedLocale = Exclude<Locale, 'es'>
const PREFIXED = LOCALES.filter((locale): locale is PrefixedLocale => locale !== 'es')
const LOCALE_PREFIX = new RegExp(`^/(${PREFIXED.join('|')})(?=/|$)(.*)$`)

/** '/en/cursos' → { locale: 'en', path: '/cursos' }; '/login' → { locale: null, path: '/login' }. */
export function splitLocalePath(pathname: string): { locale: PrefixedLocale | null; path: string } {
  const match = LOCALE_PREFIX.exec(pathname)
  if (!match) return { locale: null, path: pathname }
  return { locale: match[1] as PrefixedLocale, path: match[2] || '/' }
}

export function isPublicPage(path: string): boolean {
  return PUBLIC_PAGE.test(path)
}

export function localizedPath(path: string, locale: Locale): string {
  return locale === 'es' ? path : `/${locale}${path === '/' ? '' : path}`
}

/** Where each language's public pages start, for the router: '/', '/en', '/fr'… */
export const PUBLIC_LOCALES: readonly { prefix: string; locale: Locale }[] = LOCALES.map((locale) => ({
  prefix: localizedPath('/', locale),
  locale,
}))

/** The solar calculator's page (the server renders it too: SeoPageController::SOLAR_PATH). */
export const SOLAR_CALCULATOR_PATH = '/calculadora-precio-solar'

/** The news (SeoPageController::NEWS_PATH): the list, and one page per piece under it. */
export const NEWS_PATH = '/noticias'

/** Nicolás, the course's AI assistant: coming soon until it opens (SeoPageController::ASSISTANT_PATH). */
export const ASSISTANT_PATH = '/nicolas-ia'

/** The data centers course, coming soon (SeoPageController::DATA_CENTERS_PATH). */
export const DATA_CENTERS_PATH = '/data-centers'

/**
 * The language a visit starts in (i18n/index.ts): on a public page, the
 * URL's (and it becomes the stored choice); elsewhere the stored choice; a
 * Spanish public URL in Spanish (crawlers render with an en-US browser); then
 * the browser's first language the interface has; then Spanish.
 */
export function initialLocaleFor(
  pathname: string,
  stored: Locale | null,
  languages: readonly (string | undefined)[],
): { locale: Locale; remember: boolean } {
  const { locale: fromUrl, path } = splitLocalePath(pathname)
  if (fromUrl && isPublicPage(path)) return { locale: fromUrl, remember: true }
  if (stored) return { locale: stored, remember: false }
  if (isPublicPage(path)) return { locale: 'es', remember: false }
  for (const tag of languages) {
    const primary = tag?.slice(0, 2).toLowerCase()
    if (isLocale(primary)) return { locale: primary, remember: false }
  }
  return { locale: 'es', remember: false }
}

/** Where a Spanish public URL sends a visitor who chose another language (PublicLocale), or null: the URL's language stands. */
export function publicLocaleRedirect(locale: Locale, stored: Locale | null, pathname: string, search = '', hash = ''): string | null {
  return locale === 'es' && stored !== null && stored !== 'es' ? localizedPath(pathname, stored) + search + hash : null
}
