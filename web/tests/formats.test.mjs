// How money, numbers and dates are written, in the reader's language: `npm test`.
import assert from 'node:assert/strict'
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { test } from 'node:test'
import { formatCents, formatPercent, formatPrice, intlLocale } from '../src/lib/utils.ts'

const NBSP = '\u00a0'

test('a price is whole euros, grouped from four digits as the server writes it', () => {
  assert.equal(formatPrice(1490, 'EUR', 'es'), `1.490${NBSP}€`)
  assert.equal(formatPrice(490, 'EUR', 'es'), `490${NBSP}€`)
  assert.equal(formatPrice(12490, 'EUR', 'es'), `12.490${NBSP}€`)
  assert.equal(formatPrice(1490, 'EUR', 'en'), '€1,490')
  assert.equal(formatPrice(392, 'EUR', 'fr'), `392${NBSP}€`)
  assert.doesNotMatch(formatPrice(1490, 'EUR', 'es'), /,/)
})

test('an Arabic page writes amounts in Latin digits, as the invoice and the transfer do', () => {
  const price = formatPrice(1490, 'EUR', 'ar')
  assert.match(price, /1.?490/)
  assert.doesNotMatch(price, /[\u0660-\u0669\u06f0-\u06f9]/)
  assert.doesNotMatch(formatCents(149050, 'ar'), /[\u0660-\u0669\u06f0-\u06f9]/)
})

test('each language formats dates and numbers with its own conventions, Spanish by default', () => {
  assert.deepEqual(['es', 'en', 'fr', 'ar', 'ru', 'uk', undefined, 'de'].map(intlLocale), ['es-ES', 'en-GB', 'fr-FR', 'ar-u-nu-latn', 'ru-RU', 'uk-UA', 'es-ES', 'es-ES'])
  assert.equal(formatPercent(0.21, 'es'), `21${NBSP}%`)
  assert.equal(formatPercent(0.0015, 'es'), `0,15${NBSP}%`)
})

test('an invoice\'s amount and a partial refund are exact to the cent', () => {
  assert.equal(formatCents(4050, 'es'), `40,50${NBSP}€`)
  assert.equal(formatCents(39200, 'es'), `392,00${NBSP}€`)
  assert.equal(formatCents(1, 'es'), `0,01${NBSP}€`)
})

test('an invoice\'s amount reads in the list as on the invoice, grouped from four digits', () => {
  // The PDF writes number_format($c / 100, 2, ',', '.') (resources/views/pdf/invoice.blade.php).
  assert.equal(formatCents(149000, 'es'), `1.490,00${NBSP}€`)
})

test('no date or number is formatted in the browser\'s language instead of the reader\'s', () => {
  const src = new URL('../src/', import.meta.url).pathname
  const files = []
  const walk = (dir) => {
    for (const name of readdirSync(dir)) {
      const path = join(dir, name)
      if (statSync(path).isDirectory()) walk(path)
      else if (/\.(ts|tsx)$/.test(name)) files.push(path)
    }
  }
  walk(src)
  const bare = /\.toLocale(?:Date|Time)?String\(\s*(?:undefined\s*)?[,)]|new Intl\.(?:NumberFormat|DateTimeFormat)\(\s*(?:undefined\s*)?[,)]/
  const found = files.filter((file) => bare.test(readFileSync(file, 'utf8'))).map((file) => file.slice(src.length))
  assert.deepEqual(found, [])
})
