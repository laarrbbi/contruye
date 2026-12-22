// The checkout's rules: what is quoted and sent, the coupon, when «Pagar» waits, the tiers: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { checkoutPayload, couponAfterEdit, couponState, payBlocked, quotePayloadFor, quoteSettled, tierLadder } from '../src/lib/checkout.ts'

const course = { id: 3, full_access: false }

test('the quote is asked for the choice, never an amount', () => {
  assert.deepEqual(quotePayloadFor(course, 'full', [], 'BIENVENIDA10'), { course_id: 3, scope: 'full', coupon_code: 'BIENVENIDA10' })
  assert.deepEqual(quotePayloadFor(course, 'modules', [4, 7], undefined), { course_id: 3, scope: 'modules', module_ids: [4, 7] })
  // The extra is sold at its own price: no coupon, whatever the field holds.
  assert.deepEqual(quotePayloadFor(course, 'extra', [4], 'BIENVENIDA10'), { course_id: 3, scope: 'extra' })
  assert.deepEqual(quotePayloadFor({ id: 3, full_access: true }, 'extra', [], undefined), { course_id: 3, scope: 'extra' })
})

test('nothing is quoted for a course owned in full, an empty selection or no course', () => {
  assert.equal(quotePayloadFor({ id: 3, full_access: true }, 'full', [], undefined), null)
  assert.equal(quotePayloadFor(course, 'modules', [], 'BIENVENIDA10'), null)
  assert.equal(quotePayloadFor(undefined, 'full', [], undefined), null)
})

test('«Pagar» sends the choice and the way to pay, never an amount, and no coupon on the extra', () => {
  assert.deepEqual(checkoutPayload(3, 'modules', 'stripe', [4, 7], 'BIENVENIDA10'), {
    course_id: 3,
    scope: 'modules',
    method: 'stripe',
    module_ids: [4, 7],
    coupon_code: 'BIENVENIDA10',
  })
  assert.deepEqual(checkoutPayload(3, 'full', 'manual_bizum', [4], undefined), { course_id: 3, scope: 'full', method: 'manual_bizum' })
  assert.deepEqual(checkoutPayload(3, 'extra', 'stripe', [], 'BIENVENIDA10'), { course_id: 3, scope: 'extra', method: 'stripe' })
  for (const payload of [checkoutPayload(3, 'full', 'stripe', [], 'X'), quotePayloadFor(course, 'full', [], 'X')]) {
    assert.deepEqual(Object.keys(payload).filter((key) => /price|amount|total|percent|discount/.test(key)), [])
  }
})

test('a code is applied once the quote for it carries one, in any case it was typed', () => {
  assert.equal(couponState('bienvenida10', { coupon_code: 'BIENVENIDA10' }, true), 'applied')
  assert.equal(couponState('NOEXISTE', { coupon_code: null }, true), 'rejected')
})

test('a code is not called refused while its quote is on its way', () => {
  // The previous quote (no coupon) is still on screen during the 400 ms the typing settles.
  assert.equal(couponState('BIENVENIDA10', { coupon_code: null }, false), null)
  assert.equal(couponState('BIENVENIDA10', undefined, true), null)
  assert.equal(couponState(undefined, { coupon_code: null }, true), null)
})

test('the quote is settled only when it is the one asked for what is on screen, and in', () => {
  const asked = { course_id: 3 }
  assert.equal(quoteSettled(asked, asked, false, false), true)
  assert.equal(quoteSettled(asked, { course_id: 3 }, false, false), false)
  assert.equal(quoteSettled(asked, asked, true, false), false)
  assert.equal(quoteSettled(asked, asked, false, true), false)
})

test('typing another code, or emptying the field, withdraws the code tried', () => {
  assert.equal(couponAfterEdit('NOEXISTE', ''), undefined)
  assert.equal(couponAfterEdit('NOEXISTE', 'BIENVENIDA10'), undefined)
  assert.equal(couponAfterEdit('BIENVENIDA10', ' BIENVENIDA10 '), 'BIENVENIDA10')
  assert.equal(couponAfterEdit(undefined, 'BIEN'), undefined)
})

test('«Pagar» waits for the quote of what is on screen, and is not pressed twice', () => {
  const payload = { course_id: 3 }
  const ready = { noMethod: false, noSelection: false, quoteBroken: false, hasQuote: true, debouncedPayload: payload, payload, quoteFetching: false, orderPending: false, orderPlaced: false }
  assert.equal(payBlocked(ready), false)
  for (const [key, value] of [['noMethod', true], ['noSelection', true], ['quoteBroken', true], ['hasQuote', false], ['debouncedPayload', { course_id: 3 }], ['quoteFetching', true], ['orderPending', true], ['orderPlaced', true]]) {
    assert.equal(payBlocked({ ...ready, [key]: value }), true, key)
  }
})

test('the tier ladder is in order, with the next tier to reach', () => {
  const ladder = tierLadder([{ min_modules: 6, percent_off: 25 }, { min_modules: 3, percent_off: 10 }], 4)
  assert.deepEqual(ladder.tiers.map((tier) => tier.min_modules), [3, 6])
  assert.deepEqual(ladder.active, { min_modules: 3, percent_off: 10 })
  assert.deepEqual(ladder.next, { min_modules: 6, percent_off: 25 })
  assert.deepEqual(tierLadder([{ min_modules: 3, percent_off: 10 }], 2), { tiers: [{ min_modules: 3, percent_off: 10 }], active: null, next: { min_modules: 3, percent_off: 10 } })
})

test('the tier lit is the one the server charges: the best percent reached', () => {
  // The admin's form takes the percents in any order (StoreCourseRequest); PricingService::tierPercent charges the best.
  const uneven = [{ min_modules: 2, percent_off: 20 }, { min_modules: 4, percent_off: 10 }, { min_modules: 6, percent_off: 30 }]
  assert.deepEqual(tierLadder(uneven, 4).active, { min_modules: 2, percent_off: 20 })
  assert.deepEqual(tierLadder(uneven, 6).active, { min_modules: 6, percent_off: 30 })
  // And no one is told to add modules for less off than they have.
  assert.deepEqual(tierLadder(uneven, 3).next, { min_modules: 6, percent_off: 30 })
  assert.equal(tierLadder(uneven.slice(0, 2), 3).next, null)
  // Two tiers with the same percent: the last one reached.
  assert.deepEqual(tierLadder([{ min_modules: 2, percent_off: 10 }, { min_modules: 3, percent_off: 10 }], 3).active, { min_modules: 3, percent_off: 10 })
})
