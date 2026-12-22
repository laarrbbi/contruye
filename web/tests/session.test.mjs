// What the API client does when the session is gone: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { forgetSessionEnded, logoutDone, markSessionEnded, saysSignedOut, sessionEnded, sessionErrorHandler, sessionFailure } from '../src/lib/session.ts'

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

/** The API client's handler with its steps written down. */
function sessionRig() {
  const log = []
  const handle = sessionErrorHandler({
    tokenExpired: () => log.push('token expired'),
    newToken: async () => {
      log.push('new token')
    },
    resend: async (config) => {
      log.push(`resent${config.csrfRetried ? ' (marked)' : ''}`)
      return 'answer'
    },
    signedOut: () => log.push('signed out'),
  })
  return { log, handle }
}

test('a form token from an ended session is fetched again and the request sent once more', async () => {
  const { log, handle } = sessionRig()
  const config = { url: '/checkout' }
  assert.equal(await handle({ config, response: { status: 419 } }), 'answer')
  assert.deepEqual(log, ['token expired', 'new token', 'resent (marked)'])
  assert.equal(config.csrfRetried, true)
})

test('a second expired token in a row is refused, never sent again in a loop', async () => {
  const { log, handle } = sessionRig()
  const error = { config: { url: '/checkout', csrfRetried: true }, response: { status: 419 } }
  await assert.rejects(handle(error), (thrown) => thrown === error)
  assert.deepEqual(log, ['token expired'])
})

test('a 401 shows the reader signed out, and the request still fails for the page', async () => {
  const { log, handle } = sessionRig()
  const error = { config: {}, response: { status: 401 } }
  await assert.rejects(handle(error), (thrown) => thrown === error)
  assert.deepEqual(log, ['signed out'])
})

test('any other failure is left to the page: no new token, nobody signed out', async () => {
  for (const response of [undefined, { status: 403 }, { status: 404 }, { status: 422 }, { status: 429 }, { status: 500 }, { status: 503 }]) {
    const { log, handle } = sessionRig()
    await assert.rejects(handle({ config: {}, response }))
    assert.deepEqual(log, [], JSON.stringify(response))
  }
})

test('a request whose settings are lost is not sent again', async () => {
  const { log, handle } = sessionRig()
  await assert.rejects(handle({ response: { status: 419 } }))
  assert.deepEqual(log, ['token expired'])
})

test('only the server saying nobody is signed in reads as signed out; a blip does not', () => {
  assert.equal(saysSignedOut(401), true)
  assert.equal(saysSignedOut(419), true)
  for (const status of [undefined, 403, 429, 500, 502, 503]) assert.equal(saysSignedOut(status), false, String(status))
})

test('signing out of a session that had ended is done; a failure on the way is not', () => {
  assert.equal(logoutDone(401), true)
  for (const status of [undefined, 419, 429, 500]) assert.equal(logoutDone(status), false, String(status))
})
