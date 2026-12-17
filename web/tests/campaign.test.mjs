// A campaign's price on the site: shown while it runs, rounded as the server
// rounds it (Campaign::apply), and gone once it ends, on a page left open too.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { campaignPrice, runningCampaign } from '../src/lib/campaign.ts'

const ends = '2026-11-30T22:59:59.000000Z' // 23:59:59 on 30 November in Madrid

test('shows a campaign until its last second, and not after', () => {
  const campaign = { percent_off: 20, ends_at: ends }
  assert.equal(runningCampaign(campaign, Date.parse('2026-11-30T22:59:58Z')), campaign)
  assert.equal(runningCampaign(campaign, Date.parse('2026-11-30T22:59:59Z')), null)
  assert.equal(runningCampaign(campaign, Date.parse('2026-12-01T09:00:00Z')), null)
  assert.equal(runningCampaign(null), null)
  assert.equal(runningCampaign(undefined), null)
})

test('discounts a price as the server does, to the whole euro', () => {
  assert.equal(campaignPrice(499, { percent_off: 20 }), 399)
  assert.equal(campaignPrice(900, { percent_off: 20 }), 720)
  assert.equal(campaignPrice(55, { percent_off: 15 }), 47) // 46,75
  assert.equal(campaignPrice(45, { percent_off: 10 }), 41) // 40,5: half a euro up, as PHP's round()
  assert.equal(campaignPrice(499, null), 499)
})

test('charges nothing of an ended campaign on a page left open', () => {
  const later = Date.parse('2026-12-01T00:00:00Z')
  assert.equal(campaignPrice(499, runningCampaign({ percent_off: 20, ends_at: ends }, later)), 499)
})
