// A lesson's running time as the player and the programme show it: whole
// minutes, rounded once, never «0 min» for a film that exists.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { formatDuration } from '../src/lib/utils.ts'

const t = (key, { h, m }) => (key === 'common.durationHM' ? `${h} h ${m}` : `${m} min`)

test('shows nothing for a lesson not filmed yet', () => {
  assert.equal(formatDuration(0, t), null)
})

test('rounds to whole minutes, at least one', () => {
  assert.equal(formatDuration(29, t), '1 min')
  assert.equal(formatDuration(89, t), '1 min')
  assert.equal(formatDuration(90, t), '2 min')
  assert.equal(formatDuration(230, t), '4 min')
  assert.equal(formatDuration(3569, t), '59 min')
})

test('carries a rounded hour over instead of showing 60 minutes', () => {
  assert.equal(formatDuration(3599, t), '1 h 00')
  assert.equal(formatDuration(3660, t), '1 h 01')
  assert.equal(formatDuration(7170, t), '2 h 00')
})
