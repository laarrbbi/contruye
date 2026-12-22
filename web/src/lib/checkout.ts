// The checkout's rules that are not drawing (CheckoutPage): what is quoted and
// sent, when «Pagar» waits, what the coupon field says, which tier is lit.
// Without imports from the app, so that Node's test runner loads it (`npm test`).

export type Scope = 'full' | 'modules' | 'extra'

export interface Tier {
  min_modules: number
  percent_off: number
}

/**
 * The tiers in order, the one lit for `count` modules and the next one worth
 * reaching. The server charges the best percent reached, whatever order the
 * admin gave them (PricingService::tierPercent): that one is lit, and a tier
 * ahead that takes less off is not offered as a reason to add modules.
 */
export function tierLadder<T extends Tier>(tiers: readonly T[], count: number): { tiers: T[]; active: T | null; next: T | null } {
  const sorted = [...tiers].sort((a, b) => a.min_modules - b.min_modules)
  const active = sorted.filter((tier) => count >= tier.min_modules).reduce<T | null>((best, tier) => (best && best.percent_off > tier.percent_off ? best : tier), null)
  const next = sorted.find((tier) => tier.min_modules > count && tier.percent_off > (active?.percent_off ?? 0)) ?? null
  return { tiers: sorted, active, next }
}

/**
 * What the quote is asked for: the choice, never an amount. Nothing while the
 * course is owned in full or no module is chosen; the extra, sold at its own
 * price, takes no coupon.
 */
export function quotePayloadFor(
  course: { id: number; full_access?: boolean } | undefined,
  scope: Scope,
  moduleIds: number[],
  coupon: string | undefined,
): { course_id: number; scope: Scope; module_ids?: number[]; coupon_code?: string } | null {
  if (!course) return null
  if (scope === 'extra') return { course_id: course.id, scope: 'extra' }
  if (course.full_access) return null
  if (scope === 'modules' && moduleIds.length === 0) return null
  return {
    course_id: course.id,
    scope,
    ...(scope === 'modules' ? { module_ids: moduleIds } : {}),
    ...(coupon ? { coupon_code: coupon } : {}),
  }
}

/** What «Pagar» sends: the choice and the way to pay, never an amount. */
export function checkoutPayload<M extends string>(
  courseId: number,
  scope: Scope,
  method: M,
  moduleIds: number[],
  coupon: string | undefined,
): { course_id: number; scope: Scope; method: M; module_ids?: number[]; coupon_code?: string } {
  return {
    course_id: courseId,
    scope,
    method,
    ...(scope === 'modules' ? { module_ids: moduleIds } : {}),
    ...(coupon && scope !== 'extra' ? { coupon_code: coupon } : {}),
  }
}

/** The quote on screen is the one for what the page shows now: typing settled, nothing on its way, not the previous one kept. */
export function quoteSettled<P>(debounced: P, current: P, fetching: boolean, placeholder: boolean): boolean {
  return debounced === current && !fetching && !placeholder
}

/**
 * What the coupon field says, judged on the quote for this very code: applied
 * when the quote carries a code (as stored: «bienvenida10» is BIENVENIDA10),
 * refused when it carries none, nothing until it is in.
 */
export function couponState(coupon: string | undefined, quote: { coupon_code: string | null } | undefined, settled: boolean): 'applied' | 'rejected' | null {
  if (coupon === undefined || quote === undefined || !settled) return null
  return quote.coupon_code !== null ? 'applied' : 'rejected'
}

/** The code tried, once the field is typed in: another code, or none, withdraws it. */
export function couponAfterEdit(coupon: string | undefined, typed: string): string | undefined {
  return coupon !== undefined && typed.trim() !== coupon ? undefined : coupon
}

/** Whether «Pagar» waits: no way to pay or nothing chosen, no quote for what is on screen, or the order already on its way or placed. */
export function payBlocked<P>(state: {
  noMethod: boolean
  noSelection: boolean
  quoteBroken: boolean
  hasQuote: boolean
  debouncedPayload: P
  payload: P
  quoteFetching: boolean
  orderPending: boolean
  orderPlaced: boolean
}): boolean {
  return (
    state.noMethod ||
    state.noSelection ||
    state.quoteBroken ||
    !state.hasQuote ||
    state.debouncedPayload !== state.payload ||
    state.quoteFetching ||
    state.orderPending ||
    state.orderPlaced
  )
}
