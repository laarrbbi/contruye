// How long the page Stripe returns to asks for the order: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { orderIdFrom, orderPollDelay } from '../src/lib/orderPolling.ts'

test('the Stripe return page asks again while the order is pending, and stops at its end or after 90 s', () => {
  assert.equal(orderPollDelay(undefined, false), 2500)
  assert.equal(orderPollDelay('pending', false), 2500)
  for (const status of ['paid', 'failed', 'awaiting_review', 'refunded']) assert.equal(orderPollDelay(status, false), false, status)
  assert.equal(orderPollDelay('pending', true), false)
  assert.equal(orderIdFrom('12'), 12)
  for (const param of [null, '', '0', '-3', '1.5', 'abc', '12abc']) assert.equal(orderIdFrom(param), null, String(param))
})
