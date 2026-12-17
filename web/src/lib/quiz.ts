/**
 * What a quiz page keeps and retries.
 *
 * The answers of a running attempt are kept on this device until the attempt
 * is graded. The exam's clock runs on the server and survives a reload or a
 * closed tab; the answers did not, and a student came back to an empty sheet
 * with less time. Only the student's own letters are kept, never a question
 * or the key, one entry per attempt, removed once it is graded. Storage can be
 * missing or refuse (a private window, blocked site data): the sheet then
 * lives on the page only, as before.
 */

export type Sheet = Record<number, string>

const PREFIX = 'quiz-sheet:'

/** A kept sheet, read back with only what a sheet can hold: a letter for a question of this quiz. */
export function parseSheet(raw: string | null, numbers: ReadonlySet<number>): Sheet | null {
  if (!raw) return null
  let parsed: unknown
  try {
    parsed = JSON.parse(raw)
  } catch {
    return null
  }
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return null
  const sheet: Sheet = {}
  for (const [key, value] of Object.entries(parsed)) {
    const number = Number(key)
    if (Number.isInteger(number) && numbers.has(number) && typeof value === 'string' && /^[A-E]$/.test(value)) {
      sheet[number] = value
    }
  }
  return Object.keys(sheet).length > 0 ? sheet : null
}

export function readSheet(attemptId: number, numbers: ReadonlySet<number>): Sheet | null {
  try {
    return parseSheet(window.localStorage.getItem(PREFIX + attemptId), numbers)
  } catch {
    return null
  }
}

export function keepSheet(attemptId: number, sheet: Sheet): void {
  try {
    window.localStorage.setItem(PREFIX + attemptId, JSON.stringify(sheet))
  } catch {
    // Nowhere to keep it: the sheet lives on the page only.
  }
}

export function forgetSheet(attemptId: number): void {
  try {
    window.localStorage.removeItem(PREFIX + attemptId)
  } catch {
    // Nothing was kept.
  }
}

/**
 * Whether a sheet that failed to arrive is worth sending again as it is: it
 * never reached the server (offline), or the server could not take it now
 * (a timeout, an expired form token, too many requests, a fault on its side).
 * Anything else is the server's answer about this attempt and stands.
 */
export function sendCanBeRetried(status: number | undefined): boolean {
  return status === undefined || status === 408 || status === 419 || status === 429 || status >= 500
}

/**
 * The server's clock minus this device's, in milliseconds, from the time the
 * server gave in its answer (`server_now`): the request took as long to go as
 * to come back, so the server read its clock halfway. The exam's deadline is
 * the server's, and a device clock two minutes behind sent its sheet after
 * the grace (a score of 0); one ahead ended the exam early. Zero when the
 * answer has no time.
 */
export function clockOffset(serverNow: string | undefined, sentAt: number, receivedAt: number): number {
  const server = serverNow ? Date.parse(serverNow) : Number.NaN
  return Number.isNaN(server) ? 0 : Math.round(server - (sentAt + receivedAt) / 2)
}
