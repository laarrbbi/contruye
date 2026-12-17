/**
 * The device's voice reading a step, with the Web Speech API passed in (so
 * that Node's test runner can drive it without a browser).
 *
 * Only the utterance being spoken is listened to. A browser can report the
 * end or the error of one cancelled before it, late or while it is being
 * cancelled, and that must not move the lesson on: it would skip the step
 * just started. An error ends an utterance as its end does, so whoever waits
 * on it hears of it (`spoken` false) rather than waiting for ever.
 */
export interface Utterance {
  onend: ((event: never) => void) | null
  onerror: ((event: never) => void) | null
}

export interface Speech {
  cancel(): void
  speak(utterance: Utterance): void
}

export function narrator(speech: Speech, onSpeaking: (on: boolean) => void) {
  let current: Utterance | null = null

  const stop = () => {
    // Let go before cancelling: what it reports once cancelled is not heard.
    current = null
    speech.cancel()
    onSpeaking(false)
  }

  const speak = (utterance: Utterance, done?: (spoken: boolean) => void) => {
    stop()
    const finish = (spoken: boolean) => {
      if (current !== utterance) return
      current = null
      onSpeaking(false)
      done?.(spoken)
    }
    utterance.onend = () => finish(true)
    utterance.onerror = () => finish(false)
    current = utterance
    onSpeaking(true)
    speech.speak(utterance)
  }

  return { stop, speak }
}
