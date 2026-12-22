// The shortcuts the course text refuses (ProtectedArea): `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { refusedShortcut } from '../src/lib/protection.ts'

test('the save, print and view-source shortcuts are refused on any keyboard layout', () => {
  const key = (k, code, mods = { ctrlKey: true, metaKey: false }) => refusedShortcut({ key: k, code, ...mods })
  assert.equal(key('s', 'KeyS'), true)
  assert.equal(key('P', 'KeyP'), true)
  assert.equal(key('u', 'KeyU', { ctrlKey: false, metaKey: true }), true)
  // Russian and Arabic layouts: the letter differs, the key does not.
  assert.equal(key('ы', 'KeyS'), true)
  assert.equal(key('з', 'KeyP'), true)
  assert.equal(key('س', 'KeyS'), true)
})

test('other keys, and the letters without Ctrl or ⌘, are left alone', () => {
  assert.equal(refusedShortcut({ key: 's', code: 'KeyS', ctrlKey: false, metaKey: false }), false)
  assert.equal(refusedShortcut({ key: 'c', code: 'KeyC', ctrlKey: true, metaKey: false }), false)
  assert.equal(refusedShortcut({ key: 'a', code: 'KeyA', ctrlKey: false, metaKey: true }), false)
})
