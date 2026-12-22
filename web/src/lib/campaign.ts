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

/** What is left of a campaign until `iso` (CampaignBanner's countdown); done at its end, or when the date cannot be read. */
export function remainingUntil(iso: string, now = Date.now()): { days: number; hours: number; minutes: number; seconds: number; done: boolean } {
  const ms = new Date(iso).getTime() - now
  if (!Number.isFinite(ms) || ms <= 0) {
    return { days: 0, hours: 0, minutes: 0, seconds: 0, done: true }
  }
  const total = Math.floor(ms / 1000)
  return {
    days: Math.floor(total / 86400),
    hours: Math.floor((total % 86400) / 3600),
    minutes: Math.floor((total % 3600) / 60),
    seconds: total % 60,
    done: false,
  }
}
