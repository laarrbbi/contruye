// Whether a form has changes not saved: the dialogs that hold one ask before
// closing once it has (hooks/useDiscardGuard). Plain TypeScript, so the web
// tests (Node's runner) read it as it is.

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value)

/** '', null and undefined are one value: a field typed in and emptied again is no change. */
const normalize = (value: unknown): unknown => (value === null || value === undefined || value === '' ? '' : value)

/** Whether a form's values differ from those it was opened (or last saved) with. */
export function formChanged(current: unknown, initial: unknown): boolean {
  if (Array.isArray(current) && Array.isArray(initial)) {
    return current.length !== initial.length || current.some((item, index) => formChanged(item, initial[index]))
  }
  if (isRecord(current) && isRecord(initial)) {
    const keys = new Set([...Object.keys(current), ...Object.keys(initial)])
    return [...keys].some((key) => formChanged(current[key], initial[key]))
  }
  return !Object.is(normalize(current), normalize(initial))
}

/** A lesson's duration as its form shows it: whole minutes, or nothing for a lesson not filmed. */
export function durationMinutesShown(seconds: number | null | undefined): string {
  return seconds ? String(Math.round(seconds / 60)) : ''
}

/**
 * The seconds a lesson's form saves. The field shows whole minutes, so the
 * lesson keeps its exact seconds unless the figure was changed: a 230-second
 * film shows «4» and stays 230, a 25-second one shows «0» and stays 25 (saving
 * any other field used to rewrite every film to whole minutes). A new lesson,
 * or a changed figure, takes the minutes typed.
 */
export function lessonDurationSeconds(minutes: string, seconds: number | null | undefined): number | null {
  if (seconds !== undefined && minutes.trim() === durationMinutesShown(seconds)) return seconds
  return minutes.trim() === '' ? null : Math.round(Number(minutes) * 60)
}

