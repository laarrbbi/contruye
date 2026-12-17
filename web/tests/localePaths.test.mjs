// Every language of the interface has its public pages: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { LOCALES } from '../src/i18n/locales.ts'
import { PUBLIC_LOCALES, localizedPath, splitLocalePath } from '../src/i18n/paths.ts'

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
