// The 3D page's step, as its address keeps it (?paso=9, ?paso=fin). Plain
// TypeScript, so the web tests (Node's runner) read it as it is.

/**
 * The step `?paso` asks for, as an index: a step from 1 on (past the last, the
 * last), `total` for «fin» (the module's end), -1 for none or what is not a
 * step (the start panel).
 */
export function stepFromAddress(paso: string | null, total: number): number {
  if (paso === null) return -1
  if (paso === 'fin') return total
  const n = Number(paso)
  return Number.isInteger(n) && n >= 1 ? Math.min(n, total) - 1 : -1
}

/** What `?paso` says for an index: nothing before the first step, «fin» past the last. */
export function addressOfStep(index: number, total: number): string | null {
  if (index < 0) return null
  return index >= total ? 'fin' : String(index + 1)
}
