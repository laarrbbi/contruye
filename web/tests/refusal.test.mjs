// Which failed page loads are the server's answer, and which can be tried again: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { AxiosError } from 'axios'
import { refusal, serverMessage } from '../src/lib/refusal.ts'

const answered = (status, data = {}) => new AxiosError('failed', 'ERR_BAD_RESPONSE', undefined, undefined, { status, data, statusText: '', headers: {}, config: {} })
const offline = () => new AxiosError('Network Error', 'ERR_NETWORK')

test('not enrolled, not owned or not there is the server\'s answer', () => {
  assert.equal(refusal(answered(403)), 403)
  assert.equal(refusal(answered(404)), 404)
})

test('the first refusal among a page\'s errors counts', () => {
  assert.equal(refusal(null, offline(), answered(404)), 404)
  assert.equal(refusal(answered(403), answered(404)), 403)
})

test('a request that failed on the way, or a fault, can be tried again', () => {
  for (const error of [offline(), answered(429), answered(500), answered(503), answered(401), new Error('boom'), null, undefined]) {
    assert.equal(refusal(error), undefined)
  }
  assert.equal(refusal(), undefined)
})

test('the server\'s words about a value come first, the field asked for before the others', () => {
  const cap = answered(422, { message: 'Has llegado al máximo… (y 1 error más)', errors: { inputs: ['El valor de C9 no es válido.'], name: ['Has llegado al máximo de escenarios guardados. Borra uno antes.'] } })
  assert.equal(serverMessage(cap, ['name', 'inputs']), 'Has llegado al máximo de escenarios guardados. Borra uno antes.')
  assert.equal(serverMessage(cap, ['inputs']), 'El valor de C9 no es válido.')
  // A field the page did not name is still said.
  assert.equal(serverMessage(answered(422, { message: 'x', errors: { hojas: ['La plantilla financiera no tiene ninguna hoja X.'] } }), ['datos']), 'La plantilla financiera no tiene ninguna hoja X.')
})

test('without a word on a field, the server\'s message: busy, too many in a row, a fault', () => {
  assert.equal(serverMessage(answered(503, { message: 'La plantilla financiera no está disponible en este momento.' }), ['datos']), 'La plantilla financiera no está disponible en este momento.')
  assert.equal(serverMessage(answered(429, { message: 'Demasiadas peticiones.', errors: { datos: [] } }), ['datos']), 'Demasiadas peticiones.')
})

test('no answer, or an answer without words, leaves it to the page', () => {
  for (const error of [offline(), answered(500, ''), answered(502, '<html>Bad gateway</html>'), answered(422, { errors: { name: [''] } }), answered(500, { message: 42 }), new Error('boom'), null, undefined]) {
    assert.equal(serverMessage(error, ['name']), null)
  }
})
