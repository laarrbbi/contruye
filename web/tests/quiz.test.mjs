// What a quiz page keeps on the device and what it sends again: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { clockOffset, failedSend, forgetSheet, keepSheet, parseSheet, readSheet, sendAgainAtTimeUp, sendCanBeRetried } from '../src/lib/quiz.ts'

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

test('a sheet graded already comes back as its grading on record', () => {
  const recorded = { id: 9, submitted_at: '2026-12-17T10:00:00Z', score: 3, total: 4, passed: true }
  assert.deepEqual(failedSend(409, { message: 'This attempt has already been submitted.', data: recorded }), { kind: 'graded', recorded })
})

test('a 409 without a grading is said and stands', () => {
  for (const data of [{ message: 'You have already passed this exam.' }, { data: { id: 9, submitted_at: null } }, null, '<html>', undefined]) {
    assert.deepEqual(failedSend(409, data), { kind: 'failed' }, JSON.stringify(data))
  }
})

test('a session that ended leaves the sheet to the sign-in page, without a word here', () => {
  assert.deepEqual(failedSend(401, { message: 'Inicia sesión para continuar.' }), { kind: 'signed-out' })
})

test('a sheet that never arrived, or that the server could not take now, is sent again; the server\'s answer stands', () => {
  for (const status of [undefined, 408, 419, 429, 500, 503]) assert.deepEqual(failedSend(status, {}), { kind: 'retry' }, String(status))
  for (const status of [400, 403, 404, 422]) assert.deepEqual(failedSend(status, {}), { kind: 'failed' }, String(status))
})

test('the exam\'s sheet sent at 0:00 goes again while it fails on the way, within its tries', () => {
  assert.equal(sendAgainAtTimeUp('retry', 0, 30), true)
  assert.equal(sendAgainAtTimeUp('busy', 5, 30), true)
  assert.equal(sendAgainAtTimeUp('retry', 28, 30), true)
  assert.equal(sendAgainAtTimeUp('retry', 29, 30), false)
  assert.equal(sendAgainAtTimeUp('graded', 0, 30), false)
  assert.equal(sendAgainAtTimeUp('failed', 0, 30), false)
})

test('a running attempt\'s letters are kept on the device per attempt, and forgotten once graded', () => {
  const store = new Map()
  globalThis.window = {
    localStorage: {
      getItem: (key) => (store.has(key) ? store.get(key) : null),
      setItem: (key, value) => store.set(key, String(value)),
      removeItem: (key) => store.delete(key),
    },
  }
  try {
    const numbers = new Set([1, 2, 3])
    keepSheet(41, { 1: 'A', 3: 'C' })
    keepSheet(42, { 2: 'B' })
    assert.deepEqual(readSheet(41, numbers), { 1: 'A', 3: 'C' })
    assert.deepEqual(readSheet(42, numbers), { 2: 'B' })
    forgetSheet(41)
    assert.equal(readSheet(41, numbers), null)
    assert.deepEqual(readSheet(42, numbers), { 2: 'B' })
    // Only letters: no question, no key.
    assert.deepEqual([...store.values()], ['{"2":"B"}'])
  } finally {
    delete globalThis.window
  }
})

test('a storage that refuses keeps the sheet on the page only, without breaking it', () => {
  const refuse = () => {
    throw new Error('blocked')
  }
  globalThis.window = { localStorage: { getItem: refuse, setItem: refuse, removeItem: refuse } }
  try {
    assert.doesNotThrow(() => keepSheet(41, { 1: 'A' }))
    assert.equal(readSheet(41, new Set([1])), null)
    assert.doesNotThrow(() => forgetSheet(41))
  } finally {
    delete globalThis.window
  }
})
