// Which failed page loads are the server's answer, and which can be tried again: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { AxiosError } from 'axios'
import { refusal } from '../src/lib/refusal.ts'

const answered = (status) => new AxiosError('failed', 'ERR_BAD_RESPONSE', undefined, undefined, { status, data: {}, statusText: '', headers: {}, config: {} })
const offline = () => new AxiosError('Network Error', 'ERR_NETWORK')

test('not enrolled, not owned or not there is the server\'s answer', () => {
  assert.equal(refusal(answered(403)), 403)
  assert.equal(refusal(answered(404)), 404)
})

test('the first refusal among a page\'s errors counts', () => {
  assert.equal(refusal(null, offline(), answered(404)), 404)
  assert.equal(refusal(answered(403), answered(404)), 403)
})

test('a request that failed on the way, or a fault, can be tried again', () => {
  for (const error of [offline(), answered(429), answered(500), answered(503), answered(401), new Error('boom'), null, undefined]) {
    assert.equal(refusal(error), undefined)
  }
  assert.equal(refusal(), undefined)
})
