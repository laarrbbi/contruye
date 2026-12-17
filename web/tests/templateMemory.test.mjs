// A template's figures are kept under the student's account: on a shared
// computer the next student opens the example, not the last one's figures.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { keepTemplateInputs, readTemplateInputs } from '../src/lib/templateMemory.ts'

function memoryStore(entries = {}) {
  const map = new Map(Object.entries(entries))
  return {
    get length() {
      return map.size
    },
    key: (index) => [...map.keys()][index] ?? null,
    getItem: (key) => (map.has(key) ? map.get(key) : null),
    setItem: (key, value) => map.set(key, String(value)),
    removeItem: (key) => map.delete(key),
    keys: () => [...map.keys()],
  }
}

test('gives a student their own figures, and another student none of them', () => {
  const store = memoryStore()
  keepTemplateInputs(store, 7, 'construye', 'plantilla_1', { B5: '1.250.000' })

  assert.deepEqual(readTemplateInputs(store, 7, 'construye', 'plantilla_1'), { B5: '1.250.000' })
  assert.equal(readTemplateInputs(store, 8, 'construye', 'plantilla_1'), null)
  assert.equal(readTemplateInputs(store, 7, 'construye', 'plantilla_2'), null)
})

test('keeps nothing without an account, and reads nothing for one', () => {
  const store = memoryStore()
  keepTemplateInputs(store, null, 'construye', 'plantilla_1', { B5: '1' })
  assert.deepEqual(store.keys(), [])
  assert.equal(readTemplateInputs(store, null, 'construye', 'plantilla_1'), null)
})

test('removes the figures kept per device before, which belong to no one we can tell', () => {
  const store = memoryStore({
    'construye.template.construye.plantilla_1': JSON.stringify({ B5: '900.000' }),
    'construye.template.construye.numeros_gordos_solar': JSON.stringify({ C5: '3' }),
    'construye.template.7.construye.plantilla_2': JSON.stringify({ B6: '12' }),
    'construye.w3d.7.construye.1': '{}',
  })

  assert.equal(readTemplateInputs(store, 8, 'construye', 'plantilla_1'), null)
  assert.deepEqual(store.keys().sort(), ['construye.template.7.construye.plantilla_2', 'construye.w3d.7.construye.1'])
})

test('reads only figures written as text, and survives a broken entry or a storage that refuses', () => {
  const store = memoryStore({
    'construye.template.7.construye.plantilla_1': JSON.stringify({ B5: '1', B6: 2, B7: null }),
    'construye.template.7.construye.plantilla_3': '{broken',
  })
  assert.deepEqual(readTemplateInputs(store, 7, 'construye', 'plantilla_1'), { B5: '1' })
  assert.equal(readTemplateInputs(store, 7, 'construye', 'plantilla_3'), null)

  const refusing = { ...memoryStore(), length: 0, key: () => null, getItem: () => { throw new Error('blocked') }, setItem: () => { throw new Error('blocked') } }
  assert.equal(readTemplateInputs(refusing, 7, 'construye', 'plantilla_1'), null)
  keepTemplateInputs(refusing, 7, 'construye', 'plantilla_1', { B5: '1' })
  assert.equal(readTemplateInputs(undefined, 7, 'construye', 'plantilla_1'), null)
})
