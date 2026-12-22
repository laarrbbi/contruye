// What the newsletter's confirmation link says when it fails: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { newsletterLinkState } from '../src/lib/newsletterLink.ts'

test('a newsletter link is invalid only when the server does not know it', () => {
  const token = 'a'.repeat(64)
  assert.equal(newsletterLinkState('a'.repeat(63), false, undefined), 'invalid')
  assert.equal(newsletterLinkState('', false, undefined), 'invalid')
  assert.equal(newsletterLinkState(token, true, 404), 'invalid')
  assert.equal(newsletterLinkState(token, true, 422), 'invalid')
  for (const status of [undefined, 429, 500, 503]) assert.equal(newsletterLinkState(token, true, status), 'failed', String(status))
  assert.equal(newsletterLinkState(token, false, undefined), null)
})
