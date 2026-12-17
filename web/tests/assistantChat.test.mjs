// A question to Nicolás belongs to the conversation it was asked in: waiting, answered or failed.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { afterAnswer, belongsHere, failed, opened, restoreDraft } from '../src/lib/assistantChat.ts'

test('a waiting question, a failure, show only in the conversation they belong to', () => {
  assert.equal(belongsHere({ question: '¿Qué es el ITP?', in: 7 }, 7), true)
  assert.equal(belongsHere({ question: '¿Qué es el ITP?', in: 7 }, 9), false)
  assert.equal(belongsHere({ question: '¿Qué es el ITP?', in: 7 }, null), false)
  // Asked in a new conversation: it shows on the new conversation's page, and nowhere else.
  assert.equal(belongsHere({ question: '¿Qué es el ITP?', in: null }, null), true)
  assert.equal(belongsHere({ question: '¿Qué es el ITP?', in: null }, 7), false)
  assert.equal(belongsHere(null, null), false)
})

test('the answer opens for the reader who stayed, and leaves where they are the one who left', () => {
  assert.equal(afterAnswer(null, null, 12), 12, 'a new conversation becomes the one it started')
  assert.equal(afterAnswer(7, 7, 7), 7)
  assert.equal(afterAnswer(9, null, 12), 9, 'gone to another conversation: stays there')
  assert.equal(afterAnswer(null, 7, 7), null, 'gone to a new conversation: stays there')
  assert.equal(afterAnswer(9, 7, 7), 9)
})

test('what the reader has typed in the box is never replaced by a question coming back', () => {
  assert.equal(restoreDraft('', '¿Qué es el ITP?'), '¿Qué es el ITP?')
  assert.equal(restoreDraft('  \n', '¿Qué es el ITP?'), '¿Qué es el ITP?')
  assert.equal(restoreDraft('Y el IVA, ¿cuánto?', '¿Qué es el ITP?'), 'Y el IVA, ¿cuánto?')
})

test('a failure where the reader is: the question goes back into the box at once', () => {
  assert.deepEqual(failed(7, 7, '¿Qué es el ITP?', 'Sin créditos.'), {
    failure: { in: 7, message: 'Sin créditos.', question: null },
    restore: '¿Qué es el ITP?',
  })
  assert.deepEqual(failed(null, null, '¿Qué es el ITP?', 'Sin créditos.').restore, '¿Qué es el ITP?')
})

test('a failure while the reader is elsewhere waits for them in its conversation', () => {
  const away = failed(9, 7, '¿Qué es el ITP?', 'Sin créditos.')
  assert.deepEqual(away, { failure: { in: 7, message: 'Sin créditos.', question: '¿Qué es el ITP?' }, restore: null })

  // Opening another conversation: nothing of it there, and it keeps waiting.
  assert.deepEqual(opened(away.failure, 3), { failure: away.failure, restore: null })
  assert.deepEqual(opened(away.failure, null), { failure: away.failure, restore: null })

  // Back where it was asked: the error, and the question in the box, once.
  const back = opened(away.failure, 7)
  assert.deepEqual(back, { failure: { in: 7, message: 'Sin créditos.', question: null }, restore: '¿Qué es el ITP?' })
  assert.deepEqual(opened(back.failure, 7), { failure: back.failure, restore: null })

  // Seen, then left: it is put away.
  assert.deepEqual(opened(back.failure, 3), { failure: null, restore: null })
})

test('a failure in a new conversation waits on the new conversation page', () => {
  const away = failed(9, null, '¿Qué es el ITP?', 'Sin créditos.')
  assert.equal(opened(away.failure, 9).restore, null)
  assert.equal(opened(away.failure, null).restore, '¿Qué es el ITP?')
})

test('a failure seen where it happened is put away when the reader leaves', () => {
  const here = failed(7, 7, '¿Qué es el ITP?', 'Sin créditos.')
  assert.deepEqual(opened(here.failure, 7), { failure: here.failure, restore: null })
  assert.deepEqual(opened(here.failure, 9), { failure: null, restore: null })
  assert.deepEqual(opened(null, 9), { failure: null, restore: null })
})
