// The public calculator's bounds, as the server holds it to them (the
// reference values' own, sent with the page's options): one place, the API.
// Plain TypeScript, so the web tests (Node's runner) read it as it is.

export interface SolarLimits {
  /** The notary's share, a fraction (0.05 = 5 %). */
  notary_rate: number
  /** The due diligence, in euros. */
  due_diligence: number
}

/** What the page starts from until the options arrive: nothing is calculated before. */
const BEFORE_THE_OPTIONS: SolarLimits = { notary_rate: 0.05, due_diligence: 10_000_000 }

/**
 * The notary's share as the form says it (in percent, «5») and the most
 * digits a due diligence may be typed with: every figure of that many digits
 * is one the server takes (10.000.000 € gives 7: up to 9.999.999 €).
 */
export function solarBounds(limits: SolarLimits | undefined): { notaryMax: number; dueDiligenceDigits: number } {
  const { notary_rate, due_diligence } = limits ?? BEFORE_THE_OPTIONS
  let digits = 1
  while (10 ** (digits + 1) <= due_diligence + 1) digits++
  return { notaryMax: Math.round(notary_rate * 10_000) / 100, dueDiligenceDigits: digits }
}

/**
 * The VAT rate as the page's words take it («IVA (21 %)», their `{{vat}}`):
 * nothing before the options arrive, nor when no general rate is in force,
 * so that they never read «IVA ()» or a rate nobody set. The server's page
 * does the same (SeoPageController::solarCalculator).
 */
export function vatInWords(rate: number | null | undefined, percent: (rate: number) => string): string {
  return typeof rate === 'number' ? ` (${percent(rate)})` : ''
}
