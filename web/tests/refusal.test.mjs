// Which failed requests are the server's answer, which can be tried again, and when: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { AxiosError } from 'axios'
import { refusal, retryAfterSeconds, serverMessage, serverMessages } from '../src/lib/refusal.ts'

const answered = (status, data = {}, headers = {}) => new AxiosError('failed', 'ERR_BAD_RESPONSE', undefined, undefined, { status, data, statusText: '', headers, config: {} })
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

test('a form that lists what to correct gets the first message of every field, each once', () => {
  const refused = answered(422, {
    message: 'El título es obligatorio. (y 2 errores más)',
    errors: { title_es: ['El título es obligatorio.', 'Otra cosa.'], url: ['Falta un enlace.'], course_id: ['Falta un enlace.'], price_eur: [] },
  })
  assert.deepEqual(serverMessages(refused), ['El título es obligatorio.', 'Falta un enlace.'])
})

test('a refusal that is not about a field is said too, and no answer is left to the page', () => {
  assert.deepEqual(serverMessages(answered(403, { message: 'No tienes permiso para hacer esto.' })), ['No tienes permiso para hacer esto.'])
  assert.deepEqual(serverMessages(answered(409, { message: 'Otra persona lo ha cambiado.', errors: {} })), ['Otra persona lo ha cambiado.'])
  for (const error of [offline(), answered(502, '<html>Bad gateway</html>'), answered(500, { message: '' }), new Error('boom'), null, undefined]) {
    assert.deepEqual(serverMessages(error), [])
  }
})

test('a calculation refused for coming too fast waits what the server says, at most a minute', () => {
  assert.equal(retryAfterSeconds(answered(429, {}, { 'retry-after': '5' })), 5)
  assert.equal(retryAfterSeconds(answered(429, {}, { 'retry-after': '600' })), 60)
  for (const header of [undefined, '', '0', '-3', 'soon', 'Wed, 23 Dec 2026 10:00:00 GMT']) {
    assert.equal(retryAfterSeconds(answered(429, {}, header === undefined ? {} : { 'retry-after': header })), 30, String(header))
  }
})

test('any other failure is not waited for', () => {
  for (const error of [answered(422), answered(503, {}, { 'retry-after': '5' }), offline(), new Error('boom'), null]) {
    assert.equal(retryAfterSeconds(error), null)
  }
})
