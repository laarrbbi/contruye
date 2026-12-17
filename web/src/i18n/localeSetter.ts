/**
 * The language switch, with what it acts on passed in (so that Node's test
 * runner can drive it without a browser or the bundles).
 *
 * Two quick choices can finish in either order: a language still downloading,
 * then one already here. Only the last one chosen is applied: an earlier
 * choice that finishes later changes nothing, so the page never shows one
 * language while another is stored (and in the address).
 */
export function localeSetter<L extends string>(steps: {
  /** Stored at once: a page change made right after the call must already see it. */
  remember: (locale: L) => void
  load: (locale: L) => Promise<void>
  change: (locale: L) => Promise<unknown>
  direction: (locale: L) => void
}): (locale: L) => Promise<void> {
  let latest = 0

  return async (locale: L) => {
    steps.remember(locale)
    const choice = ++latest
    await steps.load(locale)
    if (choice !== latest) return
    await steps.change(locale)
    if (choice !== latest) return
    steps.direction(locale)
  }
}
