// What a quiz page keeps on the device and what it sends again: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { clockOffset, parseSheet, sendCanBeRetried } from '../src/lib/quiz.ts'

const numbers = new Set([1, 2, 3])

test('a kept sheet comes back as it was written', () => {
  assert.deepEqual(parseSheet(JSON.stringify({ 1: 'A', 3: 'E' }), numbers), { 1: 'A', 3: 'E' })
})

test('only a letter A to E for a question of this quiz is read back', () => {
  // A question the quiz does not have would make the server refuse the whole sheet.
  assert.deepEqual(parseSheet(JSON.stringify({ 1: 'B', 4: 'A', 0: 'C', '2.5': 'D', x: 'A' }), numbers), { 1: 'B' })
  assert.deepEqual(parseSheet(JSON.stringify({ 1: 'F', 2: 'a', 3: 7 }), numbers), null)
  assert.deepEqual(parseSheet(JSON.stringify({ 2: 'AB', 3: null }), numbers), null)
})

test('nothing usable reads as no sheet', () => {
  for (const raw of [null, '', 'not json', '[]', '["A","B"]', 'null', '42', '"A"', '{}']) {
    assert.equal(parseSheet(raw, numbers), null, String(raw))
  }
})

test('a sheet that never arrived, or that the server could not take now, is sent again', () => {
  for (const status of [undefined, 408, 419, 429, 500, 502, 503]) {
    assert.equal(sendCanBeRetried(status), true, String(status))
  }
})

test('the server\'s answer about the attempt stands', () => {
  // 401 belongs to the sign-in page; 403 no access; 404 not this student's;
  // 409 graded already; 422 closed after the deadline or a sheet it refuses.
  for (const status of [400, 401, 403, 404, 409, 422]) {
    assert.equal(sendCanBeRetried(status), false, String(status))
  }
})

test('counts the exam on the server\'s clock: a device behind or ahead is corrected', () => {
  const sentAt = Date.parse('2026-12-17T10:00:00.000Z')
  // The device is two minutes behind; the answer took 400 ms there and back.
  const behind = clockOffset('2026-12-17T10:02:00.200000Z', sentAt, sentAt + 400)
  assert.equal(behind, 120_000)
  // Three minutes ahead.
  assert.equal(clockOffset('2026-12-17T09:57:00.200Z', sentAt, sentAt + 400), -180_000)
  // On time.
  assert.equal(clockOffset('2026-12-17T10:00:00.200Z', sentAt, sentAt + 400), 0)
})

test('keeps the device\'s clock when the answer carries no time', () => {
  assert.equal(clockOffset(undefined, 0, 10), 0)
  assert.equal(clockOffset('not a date', 0, 10), 0)
})

