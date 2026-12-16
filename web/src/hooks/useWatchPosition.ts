import { useCallback, useEffect, useRef } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ensureCsrf } from '@/api/client'
import { rememberPosition, sendProgress } from '@/api/learn'
import { positionToSend, type WatchMoment } from '@/lib/watchPosition'

/** While the video plays, its position is stored this often. */
const HEARTBEAT_INTERVAL_MS = 30_000
/** A pause is stored after this, unless the end comes with it (then the end is stored, alone). */
const PAUSE_SETTLE_MS = 1_000

/**
 * Where the student is in a lesson's video, stored for the next visit (C103):
 * the player's own position, every 30 s while it moves, when it pauses or
 * ends, and when the lesson or the page is left; nothing while it stands
 * still. `lessonId` null: nothing to follow (no video, locked, finished).
 * `known` is the position the lesson opened at, which needs no storing.
 *
 * Returns the handler the player reports to.
 */
export function useWatchPosition(slug: string | undefined, lessonId: number | null, known: number) {
  const qc = useQueryClient()
  const position = useRef<number | null>(null)
  const send = useRef<((keepalive?: boolean) => void) | null>(null)
  const pauseTimer = useRef<number | undefined>(undefined)

  useEffect(() => {
    position.current = null
    if (lessonId === null) return
    let lastSent: number | null = known
    // What is sent as the page goes away leaves at once or not at all: the
    // session's token is asked for now. Asked for then, the page was gone
    // before the position could follow it.
    void ensureCsrf().catch(() => undefined)

    const store = (keepalive = false) => {
      const seconds = positionToSend(position.current, lastSent)
      if (seconds === null) return
      const previous = lastSent
      lastSent = seconds
      sendProgress(lessonId, seconds, keepalive)
        .then((progress) => rememberPosition(qc, slug, progress))
        .catch(() => {
          // Not stored: the next moment tries again.
          if (lastSent === seconds) lastSent = previous
        })
    }
    send.current = store

    const timer = window.setInterval(() => store(), HEARTBEAT_INTERVAL_MS)
    // The last chance a phone gives is the page being hidden; a computer's is pagehide.
    const onHidden = () => {
      if (document.visibilityState === 'hidden') store(true)
    }
    const onPageHide = () => store(true)
    document.addEventListener('visibilitychange', onHidden)
    window.addEventListener('pagehide', onPageHide)

    return () => {
      window.clearInterval(timer)
      window.clearTimeout(pauseTimer.current)
      document.removeEventListener('visibilitychange', onHidden)
      window.removeEventListener('pagehide', onPageHide)
      // Another lesson of the course, or another page of the app.
      store()
      send.current = null
    }
    // `known` is read when the lesson opens: the position it opened at.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [qc, slug, lessonId])

  return useCallback((seconds: number, moment: WatchMoment) => {
    position.current = seconds
    window.clearTimeout(pauseTimer.current)
    if (moment === 'end') send.current?.()
    else if (moment === 'pause') pauseTimer.current = window.setTimeout(() => send.current?.(), PAUSE_SETTLE_MS)
  }, [])
}
