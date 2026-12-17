import { test } from 'node:test'
import assert from 'node:assert/strict'
import { pageWithin } from '../src/lib/pageWithin.ts'

test('a page past the last one goes back to the last', () => {
  assert.equal(pageWithin(3, 2), 2)
})

test('a list left empty shows its first page', () => {
  assert.equal(pageWithin(3, 0), 1)
})

test('a page within the list stays where it is', () => {
  assert.equal(pageWithin(2, 5), 2)
  assert.equal(pageWithin(2, 2), 2)
  assert.equal(pageWithin(1, 0), 1)
})

test('while the list is not known, the page is kept', () => {
  assert.equal(pageWithin(4, undefined), 4)
})
