// Demo data never passes for the owner's on the public pages: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { isDemo, withoutDemo } from '../src/lib/demo.ts'

test('a demo promotion is never shown as the owner\'s', () => {
  const real = { id: 3, title: 'CONSTRUYE', campaign: { label: 'Black Friday', percent_off: 20, ends_at: '2026-11-30T22:59:59Z' } }
  const demo = { ...real, campaign: { ...real.campaign, label: '  [DEMO] Black Friday' } }
  assert.deepEqual(withoutDemo(demo), { ...real, campaign: null })
  assert.equal(withoutDemo(real), real)
  assert.equal(withoutDemo(undefined), undefined)
  const none = { ...real, campaign: null }
  assert.equal(withoutDemo(none), none)
})

test('only text that starts with [DEMO] is demo data', () => {
  assert.equal(isDemo('[DEMO] Una reseña'), true)
  assert.equal(isDemo('\n [DEMO] Una reseña'), true)
  for (const text of ['Una reseña [DEMO]', '[demo] minúsculas', 'DEMO', '', null, undefined]) assert.equal(isDemo(text), false, String(text))
})
