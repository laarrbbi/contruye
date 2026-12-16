/**
 * Where a student is in a lesson's video, as the player says it (C103). The
 * page used to store how long it had been open: a video paused at 2:00 and
 * read beside for a quarter of an hour resumed at 17:00, a tab left open
 * resumed on the last frame, and a lesson with no video got positions too.
 */

/** The furthest position the server takes (ProgressHeartbeatRequest). */
export const MAX_POSITION = 86_400

/**
 * The whole second to store for where the video is, or null when there is
 * nothing new to store: the video did not move since the last one stored
 * (paused, never played), or the player gave no usable time.
 */
export function positionToSend(position: number | null, lastSent: number | null): number | null {
  if (position === null || !Number.isFinite(position) || position < 0) return null
  const seconds = Math.min(Math.floor(position), MAX_POSITION)
  return seconds === lastSent ? null : seconds
}

/** What a player reports: a time while it plays or is moved, a pause, the end. */
export type WatchMoment = 'time' | 'pause' | 'end'

export type PlayerMessage = { event: 'ready' | 'play' | 'pause' | 'ended' } | { event: 'timeupdate'; seconds: number }

/**
 * A message from a player.js player (Bunny Stream's embed speaks the
 * protocol): the events the lesson page follows, or null for anything else.
 * The protocol sends JSON text; an object is read the same.
 */
export function readPlayerMessage(data: unknown): PlayerMessage | null {
  let message: unknown = data
  if (typeof data === 'string') {
    try {
      message = JSON.parse(data)
    } catch {
      return null
    }
  }
  if (!message || typeof message !== 'object') return null
  const { context, event, value } = message as { context?: unknown; event?: unknown; value?: unknown }
  if (context !== 'player.js') return null
  switch (event) {
    case 'ready':
    case 'play':
    case 'pause':
    case 'ended':
      return { event }
    case 'timeupdate': {
      const seconds = value && typeof value === 'object' ? (value as { seconds?: unknown }).seconds : undefined
      return typeof seconds === 'number' && Number.isFinite(seconds) && seconds >= 0 ? { event, seconds } : null
    }
    default:
      return null
  }
}

/** The message that asks a player.js player to report an event. */
export function playerListen(event: 'timeupdate' | 'pause' | 'ended', listener: string): string {
  return JSON.stringify({ context: 'player.js', version: '0.0.11', method: 'addEventListener', value: event, listener })
}
