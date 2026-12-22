// The public calculator's bounds and the VAT rate it names come from the server: `npm test`.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { solarBounds, vatInWords } from '../src/lib/solarBounds.ts'

test('the notary\'s share is said in percent, as the server bounds it', () => {
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 1e7 }).notaryMax, 5)
  // 0.07 × 100 is 7.000000000000001 in floating point: the form says 7.
  assert.equal(solarBounds({ notary_rate: 0.07, due_diligence: 1e7 }).notaryMax, 7)
  assert.equal(solarBounds({ notary_rate: 0.0125, due_diligence: 1e7 }).notaryMax, 1.25)
})

test('a due diligence can be typed with as many digits as every figure the server takes', () => {
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 10_000_000 }).dueDiligenceDigits, 7)
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 9_999_999 }).dueDiligenceDigits, 7)
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 9_999_998 }).dueDiligenceDigits, 6)
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 1e9 }).dueDiligenceDigits, 9)
  assert.equal(solarBounds({ notary_rate: 0.05, due_diligence: 50 }).dueDiligenceDigits, 1)
})

test('before the options arrive, the server\'s bounds of today', () => {
  assert.deepEqual(solarBounds(undefined), { notaryMax: 5, dueDiligenceDigits: 7 })
})

test('the VAT rate is said only when there is one in force: never «IVA ()», never «IVA (0 %)»', () => {
  const percent = (rate) => `${rate * 100} %`
  assert.equal(vatInWords(0.21, percent), ' (21 %)')
  // No general rate in force, and the options still on their way.
  assert.equal(vatInWords(null, percent), '')
  assert.equal(vatInWords(undefined, percent), '')

  // The words bring no brackets of their own round it, in any language: they would stay empty.
  for (const locale of ['es', 'en', 'fr', 'ar', 'ru', 'uk']) {
    const { solar } = JSON.parse(readFileSync(new URL(`../src/i18n/${locale}.json`, import.meta.url), 'utf8'))
    for (const words of [solar.how.ajd, solar.faq.taxes.a]) {
      assert.match(words, /\S\{\{vat\}\}/, `${locale}: ${words}`)
      assert.doesNotMatch(words, /\(\s*\{\{vat\}\}/, `${locale}: ${words}`)
    }
  }
})
