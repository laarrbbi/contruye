// How a server's refusal reaches an admin form: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { AxiosError } from 'axios'
import { applyServerErrors, priceChangedQuote } from '../src/lib/serverErrors.ts'

const answered = (status, data) =>
  new AxiosError('failed', 'ERR_BAD_REQUEST', undefined, undefined, { status, data, statusText: '', headers: {}, config: {} })
const offline = () => new AxiosError('Network Error', 'ERR_NETWORK')

/** A form's setError that remembers what it was given. */
function form() {
  const set = []
  return { set, setError: (name, error) => set.push([name, error.message]) }
}

const CAMPAIGN_FIELDS = ['label_es', 'percent_off', 'starts_at', 'ends_at']

test('a refusal on a field the form shows goes under that field, its first message, and nothing at the foot', () => {
  const { set, setError } = form()
  const refused = answered(422, {
    message: 'El inicio debe ser anterior al final. (y 1 error más)',
    errors: { starts_at: ['El inicio debe ser anterior al final.', 'Otra cosa.'], label_es: ['El nombre es obligatorio.'] },
  })

  assert.equal(applyServerErrors(refused, setError, 'Error', undefined, CAMPAIGN_FIELDS), null)
  assert.deepEqual(set, [
    ['starts_at', 'El inicio debe ser anterior al final.'],
    ['label_es', 'El nombre es obligatorio.'],
  ])
})

test('a refusal on a field the form does not show is said at the foot of the dialog, never attached to nothing', () => {
  const { set, setError } = form()
  const refused = answered(422, {
    message: 'x',
    errors: {
      name: ['El nombre es obligatorio.'],
      phone: ['El campo teléfono no puede tener más de 40 caracteres.'],
      'attachments.0.path': ['La ruta del adjunto es obligatoria.'],
    },
  })

  assert.equal(
    applyServerErrors(refused, setError, 'Error', undefined, ['name', 'email', 'website']),
    'El campo teléfono no puede tener más de 40 caracteres. La ruta del adjunto es obligatoria.',
  )
  assert.deepEqual(set, [['name', 'El nombre es obligatorio.']])
})

test('a field the server names otherwise lands on the form\'s own: seconds on the minutes typed', () => {
  const { set, setError } = form()
  const refused = answered(422, { message: 'x', errors: { duration_seconds: ['La duración no es válida.'] } })

  assert.equal(applyServerErrors(refused, setError, 'Error', { duration_seconds: 'duration_minutes' }, ['title_es', 'duration_minutes']), null)
  assert.deepEqual(set, [['duration_minutes', 'La duración no es válida.']])
})

test('any other refusal is said in the server\'s words: a sold course, a forbidden action, too many in a row', () => {
  for (const [status, message] of [
    [409, 'Este curso se ha vendido y no se puede eliminar. Despublícalo.'],
    [403, 'Esta acción no está autorizada.'],
    [429, 'Demasiadas peticiones. Espera un minuto.'],
    [422, 'El pedido ya no está pendiente.'],
  ]) {
    const { set, setError } = form()
    assert.equal(applyServerErrors(answered(status, { message }), setError, 'Error', undefined, CAMPAIGN_FIELDS), message)
    assert.deepEqual(set, [])
  }
})

test('no words from the server: the form says it in its own', () => {
  for (const error of [offline(), answered(500, '<html>Server Error</html>'), answered(502, ''), answered(422, {}), new Error('boom'), undefined]) {
    const { set, setError } = form()
    assert.equal(applyServerErrors(error, setError, 'No se ha podido guardar.', undefined, CAMPAIGN_FIELDS), 'No se ha podido guardar.')
    assert.deepEqual(set, [])
  }
})

test('without the list of the fields it shows, a form takes every error on its field', () => {
  const { set, setError } = form()
  assert.equal(applyServerErrors(answered(422, { errors: { phone: ['Demasiado largo.'] } }), setError, 'Error'), null)
  assert.deepEqual(set, [['phone', 'Demasiado largo.']])
})

test('a cash order refused because its price changed brings back the new amount to confirm, and only that', () => {
  const quote = { scope: 'full', total: 490, currency: 'EUR', items: [] }
  assert.deepEqual(priceChangedQuote(answered(409, { message: 'El importe ha cambiado…', data: { quote } })), quote)

  // A refusal of another kind, or one without a quote, keeps the amount shown.
  assert.equal(priceChangedQuote(answered(409, { message: 'El importe ha cambiado…' })), null)
  assert.equal(priceChangedQuote(answered(422, { message: 'x', errors: { course_id: ['Ya lo tiene.'] }, data: { quote } })), null)
  assert.equal(priceChangedQuote(answered(500, '')), null)
  assert.equal(priceChangedQuote(offline()), null)
  assert.equal(priceChangedQuote(new Error('boom')), null)
})
