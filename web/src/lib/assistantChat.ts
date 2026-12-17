/*
 * Where a question to Nicolás belongs: the conversation it was asked in. While
 * it waits, its answer and its failure show there; a reader who opened another
 * conversation meanwhile is left where they are, and finds them on coming back.
 */

/** A question on its way, and the conversation it was asked in (null: a new one). */
export type Pending = { question: string; in: number | null }

/**
 * A question that could not be sent, with the conversation it was asked in.
 * `question` is what is still to go back into the box: the reader was
 * elsewhere when it failed, and has not come back yet.
 */
export type Failure = { in: number | null; message: string; question: string | null }

/** Whether something tied to a conversation (a waiting question, a failure) shows in the open one. */
export function belongsHere<T extends { in: number | null }>(item: T | null, open: number | null): item is T {
  return item !== null && item.in === open
}

/** The conversation to show once the answer is in: the reader who stayed sees it, one who left stays. */
export function afterAnswer(open: number | null, asked: number | null, answered: number): number | null {
  return open === asked ? answered : open
}

/** What the box holds once a question goes back into it: what the reader has started there is never lost. */
export function restoreDraft(current: string, question: string): string {
  return current.trim() !== '' ? current : question
}

/** A question that failed: its question goes back into the box now if the reader is there, else when they return. */
export function failed(open: number | null, asked: number | null, question: string, message: string): { failure: Failure; restore: string | null } {
  const here = open === asked
  return { failure: { in: asked, message, question: here ? null : question }, restore: here ? question : null }
}

/**
 * The reader opens a conversation: the failure they have seen is put away when
 * they leave its conversation; one they have not seen waits there, and gives
 * its question back when they come.
 */
export function opened(failure: Failure | null, id: number | null): { failure: Failure | null; restore: string | null } {
  if (failure === null) return { failure: null, restore: null }
  if (failure.in !== id) return { failure: failure.question === null ? null : failure, restore: null }
  if (failure.question === null) return { failure, restore: null }
  return { failure: { ...failure, question: null }, restore: failure.question }
}
