// Where the reader goes after signing in: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { safeRedirect } from '../src/lib/redirect.ts'

test('after signing in, the link\'s ?redirect= first, then where the reader was sent from', () => {
  assert.equal(safeRedirect('?redirect=%2Fcheckout%2Fconstruye', { from: '/learn/construye' }), '/checkout/construye')
  assert.equal(safeRedirect('', { from: '/learn/construye/mundo-3d?modulo=6&paso=4' }), '/learn/construye/mundo-3d?modulo=6&paso=4')
  assert.equal(safeRedirect('?redirect=%2Fcheckout%2Fsuccess%3Forder%3D12', null), '/checkout/success?order=12')
  assert.equal(safeRedirect('', null), '/dashboard')
  assert.equal(safeRedirect('', undefined, '/account'), '/account')
})

test('never sends the reader to another site, whatever the link says', () => {
  for (const target of ['https://evil.example/', '//evil.example', '/\\evil.example', '/ \\evil.example', '/\t\\evil.example', 'javascript:alert(1)', 'evil.example', '', ' /dashboard']) {
    assert.equal(safeRedirect(`?redirect=${encodeURIComponent(target)}`, null), '/dashboard', JSON.stringify(target))
    assert.equal(safeRedirect('', { from: target }), '/dashboard', JSON.stringify(target))
  }
  // A refused link falls back on where the reader was, not on a guess.
  assert.equal(safeRedirect('?redirect=%2F%2Fevil.example', { from: '/learn/construye' }), '/learn/construye')
  for (const from of [42, { pathname: '/x' }, ['/x'], null]) assert.equal(safeRedirect('', { from }), '/dashboard')
})
