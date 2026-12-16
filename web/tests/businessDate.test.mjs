// The day an instant falls on in Madrid, for the admin's date fields (C87).
// Run with TZ=UTC or any other zone: the answer must not depend on the machine's clock.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { businessDay, BUSINESS_TIMEZONE } from '../src/lib/businessDate.ts'

test('the business calendar is Madrid', () => {
  assert.equal(BUSINESS_TIMEZONE, 'Europe/Madrid')
})

test('an instant is the day it is in Madrid, winter and summer', () => {
  // A coupon's last second, 31 December (UTC+1).
  assert.equal(businessDay('2026-12-31T22:59:59Z'), '2026-12-31')
  // 00:30 on 1 January in Madrid is still the 31st in UTC.
  assert.equal(businessDay('2026-12-31T23:30:00Z'), '2027-01-01')
  // Summer (UTC+2): 23:30 UTC is 01:30 the next day.
  assert.equal(businessDay('2026-07-14T23:30:00Z'), '2026-07-15')
  assert.equal(businessDay('2026-07-14T21:59:59Z'), '2026-07-14')
  // With an offset, as the API writes it.
  assert.equal(businessDay('2026-12-16T23:30:00+00:00'), '2026-12-17')
})

test('a day stays that day', () => {
  assert.equal(businessDay('2026-12-31'), '2026-12-31')
  assert.equal(businessDay('2027-01-01'), '2027-01-01')
})

test('nothing, or not a date, is an empty field', () => {
  assert.equal(businessDay(null), '')
  assert.equal(businessDay(undefined), '')
  assert.equal(businessDay(''), '')
  assert.equal(businessDay('mañana'), '')
})
