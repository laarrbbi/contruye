// Where the 3D page carries on from: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { resumeStep } from '../src/components/world3d/hud/memory.ts'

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
