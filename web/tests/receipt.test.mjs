// What a transfer's receipt may be, before it is sent: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { MAX_RECEIPT_BYTES, receiptProblem } from '../src/lib/receipt.ts'

test('a transfer receipt is a JPEG, a PNG or a PDF of 5 MB at most, checked before it is sent', () => {
  assert.equal(receiptProblem({ type: 'application/pdf', size: MAX_RECEIPT_BYTES }), null)
  assert.equal(receiptProblem({ type: 'image/jpeg', size: 1 }), null)
  assert.equal(receiptProblem({ type: 'image/png', size: MAX_RECEIPT_BYTES + 1 }), 'size')
  for (const type of ['image/gif', 'image/heic', 'application/zip', '']) assert.equal(receiptProblem({ type, size: 10 }), 'type', type)
  assert.equal(MAX_RECEIPT_BYTES, 5 * 1024 * 1024)
})
