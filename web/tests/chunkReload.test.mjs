// A page's code gone after a deploy: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { reloadForMissingChunk } from '../src/lib/chunkReload.ts'

test('after a deploy a missing page chunk reloads the page once, never in a loop', () => {
  const now = Date.parse('2026-12-22T10:00:00Z')
  assert.equal(reloadForMissingChunk(0, now), true)
  assert.equal(reloadForMissingChunk(now - 9_999, now), false)
  assert.equal(reloadForMissingChunk(now - 10_000, now), true)
})
