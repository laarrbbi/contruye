// The public calculator's bounds come from the server: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { solarBounds } from '../src/lib/solarBounds.ts'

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
