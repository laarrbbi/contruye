// When a dialog asks «¿Cerrar sin guardar?»: `npm test` (Node's own runner).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { durationMinutesShown, formChanged, lessonDurationSeconds } from '../src/lib/forms.ts'

test('a form as it was opened has no changes', () => {
  const opened = { buyer_name: 'Ana', notes: '', iva_rate: 21 }
  assert.equal(formChanged({ ...opened }, opened), false)
})

test('a typed letter is a change', () => {
  assert.equal(formChanged({ title_es: 'Nueva ley' }, { title_es: null }), true)
  assert.equal(formChanged({ iva_rate: 10 }, { iva_rate: 21 }), true)
  assert.equal(formChanged({ is_published: true }, { is_published: false }), true)
})

test('a field typed in and emptied again is no change', () => {
  // News fields go back to null, invoice fields to '', notes from the server are null.
  assert.equal(formChanged({ title_es: null, notes: '' }, { title_es: '', notes: null }), false)
  assert.equal(formChanged({ buyer_nif: undefined }, { buyer_nif: '' }), false)
})

test('a field only one side has counts', () => {
  assert.equal(formChanged({ slug: 'ley' }, {}), true)
  assert.equal(formChanged({}, { slug: 'ley' }), true)
  assert.equal(formChanged({}, { slug: null }), false)
})

test('a list: an added, removed, moved or edited row is a change', () => {
  const rows = [
    { partner_id: 1, name: 'Arquitectos', note_es: null, note_en: null },
    { partner_id: 2, name: 'Notaría', note_es: 'Para la escritura', note_en: null },
  ]
  const copy = () => rows.map((row) => ({ ...row }))
  assert.equal(formChanged(copy(), rows), false)
  assert.equal(formChanged([...copy(), { partner_id: 3, name: 'Banco', note_es: '', note_en: '' }], rows), true)
  assert.equal(formChanged(copy().slice(1), rows), true)
  assert.equal(formChanged(copy().slice(0, -1), rows), true)
  assert.equal(formChanged(copy().reverse(), rows), true)
  const edited = copy()
  edited[0].note_es = 'Proyecto básico'
  assert.equal(formChanged(edited, rows), true)
  const emptied = copy()
  emptied[0].note_es = ''
  assert.equal(formChanged(emptied, rows), false)
})

test('a lesson saved without touching its duration keeps its exact seconds', () => {
  for (const seconds of [230, 135, 25, 3599]) {
    assert.equal(lessonDurationSeconds(durationMinutesShown(seconds), seconds), seconds)
  }
  assert.equal(durationMinutesShown(230), '4')
  assert.equal(durationMinutesShown(25), '0')
  assert.equal(lessonDurationSeconds(durationMinutesShown(null), null), null)
})

test('a changed duration, or a new lesson\'s, is the minutes typed', () => {
  assert.equal(lessonDurationSeconds('5', 230), 300)
  assert.equal(lessonDurationSeconds('', 230), null)
  assert.equal(lessonDurationSeconds('2.5', 135), 150)
  assert.equal(lessonDurationSeconds('3', undefined), 180)
  assert.equal(lessonDurationSeconds('', undefined), null)
})

