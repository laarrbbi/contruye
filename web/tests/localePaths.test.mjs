// Every language of the interface has its public pages, and a visit starts in one: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { LOCALES } from '../src/i18n/locales.ts'
import { PUBLIC_LOCALES, initialLocaleFor, localizedPath, publicLocaleRedirect, splitLocalePath } from '../src/i18n/paths.ts'

test('every language has a root for its public pages, Spanish at /, the others under their code', () => {
  assert.deepEqual(
    PUBLIC_LOCALES.map(({ locale }) => locale),
    [...LOCALES],
  )
  for (const { locale, prefix } of PUBLIC_LOCALES) {
    assert.equal(prefix, locale === 'es' ? '/' : `/${locale}`)
  }
})

test("a page's address in any language reads back as that language and that page", () => {
  for (const locale of LOCALES) {
    for (const path of ['/', '/cursos', '/cursos/promocion-inmobiliaria-espana', '/noticias/una-pieza']) {
      assert.deepEqual(splitLocalePath(localizedPath(path, locale)), { locale: locale === 'es' ? null : locale, path })
    }
  }
})

test('an address that only starts like a language code is not one', () => {
  assert.deepEqual(splitLocalePath('/login'), { locale: null, path: '/login' })
  assert.deepEqual(splitLocalePath('/english'), { locale: null, path: '/english' })
  assert.deepEqual(splitLocalePath('/es/cursos'), { locale: null, path: '/es/cursos' })
})

test('a public page in a language\'s address opens in it, and that becomes the reader\'s choice', () => {
  assert.deepEqual(initialLocaleFor('/en/cursos', 'fr', ['ru-RU']), { locale: 'en', remember: true })
  assert.deepEqual(initialLocaleFor('/ar', null, []), { locale: 'ar', remember: true })
  assert.deepEqual(initialLocaleFor('/uk/noticias/una-pieza', 'es', []), { locale: 'uk', remember: true })
})

test('a Spanish public address opens in Spanish for a browser in English, unless the reader chose', () => {
  assert.deepEqual(initialLocaleFor('/', null, ['en-US', 'en']), { locale: 'es', remember: false })
  assert.deepEqual(initialLocaleFor('/cursos/promocion', null, ['fr-FR']), { locale: 'es', remember: false })
  assert.deepEqual(initialLocaleFor('/cursos/promocion', 'ru', ['fr-FR']), { locale: 'ru', remember: false })
})

test('the app\'s own pages: the stored choice, then the browser\'s first language the site has, then Spanish', () => {
  assert.deepEqual(initialLocaleFor('/dashboard', 'fr', ['en-US']), { locale: 'fr', remember: false })
  assert.deepEqual(initialLocaleFor('/dashboard', null, ['pt-BR', 'UK-ua', 'en']), { locale: 'uk', remember: false })
  assert.deepEqual(initialLocaleFor('/dashboard', null, ['de-DE']), { locale: 'es', remember: false })
  assert.deepEqual(initialLocaleFor('/dashboard', null, [undefined]), { locale: 'es', remember: false })
  // A language prefix on a page that is not public is not a choice.
  assert.deepEqual(initialLocaleFor('/en/login', null, ['ru']), { locale: 'ru', remember: false })
})

test('a Spanish public address sends a reader who chose another language to the same page in it', () => {
  assert.equal(publicLocaleRedirect('es', 'en', '/cursos/promocion', '?modules=3', '#programa'), '/en/cursos/promocion?modules=3#programa')
  assert.equal(publicLocaleRedirect('es', 'ar', '/'), '/ar')
  assert.equal(publicLocaleRedirect('es', null, '/cursos'), null)
  assert.equal(publicLocaleRedirect('es', 'es', '/cursos'), null)
  // Another language's address stands: it is what was asked for.
  assert.equal(publicLocaleRedirect('en', 'fr', '/cursos'), null)
})
