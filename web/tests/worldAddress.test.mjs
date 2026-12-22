// The step the 3D page's address keeps (?paso=): `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { addressOfStep, stepFromAddress } from '../src/components/world3d/hud/address.ts'

test('the step in the 3D page\'s address: a step from 1, past the last the last, «fin» the end, anything else the start', () => {
  assert.equal(stepFromAddress(null, 12), -1)
  assert.equal(stepFromAddress('1', 12), 0)
  assert.equal(stepFromAddress('12', 12), 11)
  assert.equal(stepFromAddress('99', 12), 11)
  assert.equal(stepFromAddress('fin', 12), 12)
  for (const paso of ['0', '-3', '2.5', 'abc', '', 'FIN', 'Infinity']) {
    assert.equal(stepFromAddress(paso, 12), -1, paso)
  }
})

test('a step written into the address is the same step once the page is opened again', () => {
  const total = 12
  assert.equal(addressOfStep(-1, total), null)
  assert.equal(addressOfStep(0, total), '1')
  assert.equal(addressOfStep(11, total), '12')
  assert.equal(addressOfStep(12, total), 'fin')
  for (let index = -1; index <= total; index++) {
    assert.equal(stepFromAddress(addressOfStep(index, total), total), index, String(index))
  }
})
