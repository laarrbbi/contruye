// The course's price as the public pages show it (PriceTag): every figure
// real, the struck price either the course's own (during a campaign) or the
// modules bought one by one, never with the extra (Financials) in the sum.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { coursePrices } from '../src/lib/pricing.ts'

const twelve = Array.from({ length: 12 }, (_, i) => ({ id: i + 1, kind: 'phase', price_eur: 55 }))
const extra = { id: 13, kind: 'financials', price_eur: 290 }
const future = new Date(Date.now() + 86_400_000).toISOString()
const past = new Date(Date.now() - 1_000).toISOString()

test('strikes the course price during a campaign and sells at the campaign price', () => {
  const prices = coursePrices({ price_eur: 499, campaign: { percent_off: 20, ends_at: future, label: 'Lanzamiento' }, modules: [...twelve, extra] })
  assert.equal(prices.price, 399)
  assert.equal(prices.struck, 499)
  assert.equal(prices.percent, 20)
})

test('strikes the twelve modules one by one, without the extra, when no campaign runs', () => {
  const prices = coursePrices({ price_eur: 499, campaign: null, modules: [...twelve, extra] })
  assert.equal(prices.price, 499)
  assert.equal(prices.struck, 660)
  assert.equal(prices.percent, 24)
  assert.equal(prices.campaign, null)
})

test('strikes nothing when the modules one by one cost no more than the course', () => {
  const prices = coursePrices({ price_eur: 700, campaign: null, modules: [...twelve, extra] })
  assert.equal(prices.struck, null)
  assert.equal(prices.percent, 0)
})

test('forgets a campaign that has ended, on a page left open', () => {
  const prices = coursePrices({ price_eur: 499, campaign: { percent_off: 20, ends_at: past, label: 'Lanzamiento' }, modules: twelve })
  assert.equal(prices.campaign, null)
  assert.equal(prices.price, 499)
  assert.equal(prices.struck, 660)
})
