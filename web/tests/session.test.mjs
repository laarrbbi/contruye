// What the API client does when the session is gone: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { forgetSessionEnded, markSessionEnded, sessionEnded, sessionFailure } from '../src/lib/session.ts'

test('an expired form token is asked again, once', () => {
  assert.equal(sessionFailure(419, false), 'new-token')
  // The second 419 in a row is not retried: no loop.
  assert.equal(sessionFailure(419, true), null)
})

test('a 401 signs the reader out, retried or not', () => {
  assert.equal(sessionFailure(401, false), 'signed-out')
  assert.equal(sessionFailure(401, true), 'signed-out')
})

test('other failures are the page\'s own', () => {
  for (const status of [undefined, 403, 404, 422, 429, 500, 503]) {
    assert.equal(sessionFailure(status, false), null)
  }
})

test('the sign-in page says the session ended until the reader signs in again', () => {
  assert.equal(sessionEnded(), false)
  markSessionEnded()
  assert.equal(sessionEnded(), true)
  forgetSessionEnded()
  assert.equal(sessionEnded(), false)
})
