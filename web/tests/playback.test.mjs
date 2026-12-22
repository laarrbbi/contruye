// What the lesson's video says when it cannot be had (VideoPlayer): `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { playbackProblem } from '../src/lib/playback.ts'

test('a video refused for an ended session asks to sign in, not to enroll', () => {
  assert.equal(playbackProblem(401, true, false), 'signed-out')
  assert.equal(playbackProblem(401, true, true), 'signed-out')
  assert.equal(playbackProblem(403, true, false), 'locked')
  assert.equal(playbackProblem(403, true, true), 'locked')
})

test('a failed refresh keeps a video that plays; a video that never came offers to try again', () => {
  assert.equal(playbackProblem(500, true, true), null)
  assert.equal(playbackProblem(undefined, true, true), null)
  assert.equal(playbackProblem(500, true, false), 'error')
  assert.equal(playbackProblem(undefined, true, false), 'error')
  assert.equal(playbackProblem(undefined, false, false), null)
})
