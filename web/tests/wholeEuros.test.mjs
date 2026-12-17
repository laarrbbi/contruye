import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readWholeEuros } from '../src/lib/sheet.ts'

test('a price is read as it is written in Spain', () => {
  assert.equal(readWholeEuros('1.250'), 1250)
  assert.equal(readWholeEuros('1250'), 1250)
  assert.equal(readWholeEuros('1.250,00'), 1250)
  assert.equal(readWholeEuros('1.250 €'), 1250)
  assert.equal(readWholeEuros('١٢٥٠'), 1250)
  assert.equal(readWholeEuros('0'), 0)
})

test('cents are refused, never rounded into another amount', () => {
  assert.equal(readWholeEuros('1.250,50'), null)
  assert.equal(readWholeEuros('1,5'), null)
  assert.equal(readWholeEuros('12.50'), null)
})

test('what is not a price is refused', () => {
  assert.equal(readWholeEuros('-5'), null)
  assert.equal(readWholeEuros('abc'), null)
  assert.equal(readWholeEuros(''), null)
})
