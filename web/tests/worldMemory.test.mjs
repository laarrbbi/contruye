// Where a module of the 3D page was left, in this browser, and where it carries on from: `npm test`.
import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import { readFlag, readMemory, resumeStep, writeFlag, writeMemory } from '../src/components/world3d/hud/memory.ts'

const memory = (paso, lessonId) => ({ paso, visited: [], lessonId, lesson: null, total: 0, title: '' })
const steps = [{ lesson: { id: 10 } }, { lesson: { id: 10 } }, { lesson: { id: 11 } }, { lesson: null }]

test('carries on from the stored step while it is still in its lesson', () => {
  assert.equal(resumeStep(memory(2, 10), steps), 1)
  assert.equal(resumeStep(memory(3, 11), steps), 2)
})

test('does not carry on into another lesson once a new script has renumbered the steps', () => {
  assert.equal(resumeStep(memory(3, 10), steps), null)
  assert.equal(resumeStep(memory(4, 11), steps), null)
})

test('nothing to carry on from: no memory, the module finished, a step the script no longer has', () => {
  assert.equal(resumeStep(null, steps), null)
  assert.equal(resumeStep(memory(0, 10), steps), null)
  assert.equal(resumeStep(memory(5, 10), steps), null)
})

const saved = globalThis.window
afterEach(() => {
  globalThis.window = saved
})

/** A browser's storage: a Map, or one that refuses every access. */
function storage({ refuses = false } = {}) {
  const items = new Map()
  const writes = []
  const localStorage = {
    getItem(key) {
      if (refuses) throw new Error('SecurityError')
      return items.has(key) ? items.get(key) : null
    },
    setItem(key, value) {
      if (refuses) throw new Error('QuotaExceededError')
      writes.push(key)
      items.set(key, String(value))
    },
  }
  globalThis.window = { localStorage }
  return { items, writes }
}

const place = { paso: 4, visited: [0, 1, 2, 3], lessonId: 31, lesson: '1.3', total: 12, title: 'Nota simple' }

test('where a module was left is kept for that student, that module and that track, apart from the others', () => {
  storage()
  writeMemory(7, 'promocion', 3, null, place)

  assert.deepEqual(readMemory(7, 'promocion', 3, null), place)
  // Another student on the same browser, another module, the module's track: not this place.
  assert.equal(readMemory(8, 'promocion', 3, null), null)
  assert.equal(readMemory(7, 'promocion', 4, null), null)
  assert.equal(readMemory(7, 'promocion', 3, 'banco'), null)

  writeMemory(7, 'promocion', 3, 'banco', { ...place, paso: 9 })
  assert.equal(readMemory(7, 'promocion', 3, 'banco').paso, 9)
  assert.equal(readMemory(7, 'promocion', 3, null).paso, 4)
})

test('what is stored is read as a place only when it is one', () => {
  const { items } = storage()
  writeMemory(7, 'promocion', 3, null, place)
  const [key] = items.keys()

  items.set(key, '{not json')
  assert.equal(readMemory(7, 'promocion', 3, null), null)
  items.set(key, JSON.stringify({ paso: '4', visited: [] }))
  assert.equal(readMemory(7, 'promocion', 3, null), null)
  items.set(key, JSON.stringify({ paso: 4 }))
  assert.equal(readMemory(7, 'promocion', 3, null), null)
  items.set(key, JSON.stringify({ paso: 2, visited: [0, '1', null, 1] }))
  assert.deepEqual(readMemory(7, 'promocion', 3, null), { paso: 2, visited: [0, 1], lessonId: null, lesson: null, total: 0, title: '' })
})

test('a browser that refuses its storage starts from the beginning, and nothing breaks', () => {
  storage({ refuses: true })
  assert.equal(readMemory(7, 'promocion', 3, null), null)
  assert.doesNotThrow(() => writeMemory(7, 'promocion', 3, null, place))
  assert.equal(readFlag('how-it-works'), false)
  assert.doesNotThrow(() => writeFlag('how-it-works'))

  // Some browsers refuse at the first touch of window.localStorage itself.
  globalThis.window = Object.defineProperty({}, 'localStorage', {
    get() {
      throw new Error('SecurityError')
    },
  })
  assert.equal(readMemory(7, 'promocion', 3, null), null)
  assert.doesNotThrow(() => writeMemory(7, 'promocion', 3, null, place))
})

test('nobody signed in, or no module yet: nothing is kept or read', () => {
  const { writes } = storage()
  writeMemory(null, 'promocion', 3, null, place)
  writeMemory(7, undefined, 3, null, place)
  writeMemory(7, 'promocion', null, null, place)
  assert.deepEqual(writes, [])
  assert.equal(readMemory(undefined, 'promocion', 3, null), null)
})
