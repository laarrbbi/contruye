// Where a lesson's video is, as its player says it: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { MAX_POSITION, playerListen, positionToSend, readPlayerMessage } from '../src/lib/watchPosition.ts'

test('a position that moved is stored as whole seconds', () => {
  assert.equal(positionToSend(61.9, 30), 61)
  assert.equal(positionToSend(0.4, null), 0)
  assert.equal(positionToSend(0, 125), 0)
})

test('a video that did not move sends nothing', () => {
  // Paused at 2:00 while the text is read: no new position every 30 s.
  assert.equal(positionToSend(120.7, 120), null)
  // Never played: the player said nothing.
  assert.equal(positionToSend(null, 0), null)
})

test('a time the player could not give is not stored', () => {
  for (const position of [Number.NaN, Number.POSITIVE_INFINITY, -1]) {
    assert.equal(positionToSend(position, null), null, String(position))
  }
})

test('the server\'s limit is never passed', () => {
  assert.equal(positionToSend(MAX_POSITION + 500, null), MAX_POSITION)
})

test('a player.js message is read as JSON text or as an object', () => {
  const time = { context: 'player.js', version: '0.0.11', event: 'timeupdate', value: { seconds: 42.5, duration: 600 }, listener: 'x' }
  assert.deepEqual(readPlayerMessage(JSON.stringify(time)), { event: 'timeupdate', seconds: 42.5 })
  assert.deepEqual(readPlayerMessage(time), { event: 'timeupdate', seconds: 42.5 })
  for (const event of ['ready', 'play', 'pause', 'ended']) {
    assert.deepEqual(readPlayerMessage(JSON.stringify({ context: 'player.js', event })), { event })
  }
})

test('anything else on the window is ignored', () => {
  for (const data of [
    null,
    42,
    'not json',
    '{"event":"timeupdate","value":{"seconds":3}}',
    { context: 'other', event: 'pause' },
    { context: 'player.js', event: 'progress', value: { percent: 0.5 } },
    { context: 'player.js', event: 'timeupdate', value: { seconds: 'ten' } },
    { context: 'player.js', event: 'timeupdate', value: { seconds: -4 } },
    { context: 'player.js', event: 'timeupdate', value: null },
    { context: 'player.js', event: 'timeupdate' },
  ]) {
    assert.equal(readPlayerMessage(data), null, JSON.stringify(data))
  }
})

test('the page asks the player for an event in the protocol\'s words', () => {
  assert.deepEqual(JSON.parse(playerListen('timeupdate', 'lesson-7')), {
    context: 'player.js',
    version: '0.0.11',
    method: 'addEventListener',
    value: 'timeupdate',
    listener: 'lesson-7',
  })
})
