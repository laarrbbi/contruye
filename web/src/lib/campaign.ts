// A campaign's price, in one place (`npm test`: tests/campaign.test.mjs).

/**
 * The campaign while it runs: a page left open past its end stops showing
 * its price, as the server stops charging it. Every price on the site that
 * carries a campaign reads it through here and campaignPrice.
 */
export function runningCampaign<C extends { ends_at: string }>(campaign: C | null | undefined, now = Date.now()): C | null {
  return campaign && new Date(campaign.ends_at).getTime() > now ? campaign : null
}

/** A price with a campaign's discount, rounded as the server does (Campaign::apply). */
export function campaignPrice(price: number, campaign: { percent_off: number } | null): number {
  return campaign ? Math.round((price * (100 - campaign.percent_off)) / 100) : price
}
