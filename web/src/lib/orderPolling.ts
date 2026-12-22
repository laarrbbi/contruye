/** The Stripe return page asks for the order this often while it is pending, and stops after this. */
export const POLL_INTERVAL_MS = 2500
export const POLL_TIMEOUT_MS = 90_000

/** The order's number in the return address (`?order=`), or null when it is not one. */
export function orderIdFrom(param: string | null): number | null {
  const id = Number(param)
  return Number.isInteger(id) && id > 0 ? id : null
}

/** When to ask for the order again (CheckoutSuccessPage): while it is not read yet or still pending, until the page gives up. */
export function orderPollDelay(status: string | undefined, timedOut: boolean): number | false {
  if (timedOut) return false
  return status === undefined || status === 'pending' ? POLL_INTERVAL_MS : false
}
