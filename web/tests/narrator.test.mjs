// The 3D page's voice: only the utterance being spoken moves the lesson on. `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { narrator } from '../src/components/world3d/hud/narrator.ts'

/** A voice that speaks what it is given, and can report a cancelled utterance's error as it cancels it. */
function rig({ errorOnCancel = false } = {}) {
  const log = []
  let speaking = null
  const speech = {
    cancel() {
      const was = speaking
      speaking = null
      if (was && errorOnCancel) was.onerror({ error: 'interrupted' })
    },
    speak(utterance) {
      speaking = utterance
    },
  }
  const voice = narrator(speech, (on) => log.push(on ? 'speaking' : 'quiet'))
  const utterance = () => ({ onend: null, onerror: null })
  const say = (name, u) => voice.speak(u, (spoken) => log.push(`${name} ${spoken ? 'spoken' : 'failed'}`))
  return { log, voice, utterance, say }
}

test('the end of a cancelled utterance, reported late, does not finish the one now speaking', () => {
  const { log, utterance, say } = rig()
  const first = utterance()
  const second = utterance()
  say('first', first)
  say('second', second)
  first.onend({})

  assert.deepEqual(
    log.filter((line) => !['speaking', 'quiet'].includes(line)),
    [],
  )
  second.onend({})
  assert.deepEqual(log.slice(-2), ['quiet', 'second spoken'])
})

test('an error reported while cancelling is not heard', () => {
  const { log, utterance, say } = rig({ errorOnCancel: true })
  say('first', utterance())
  say('second', utterance())

  assert.ok(!log.includes('first failed'), log.join(', '))
  assert.ok(!log.includes('second failed'), log.join(', '))
})

test('an error ends the utterance: its listener is told it was not spoken', () => {
  const { log, utterance, say } = rig()
  const one = utterance()
  say('one', one)
  one.onerror({ error: 'synthesis-failed' })
  one.onend({})

  assert.deepEqual(log, ['quiet', 'speaking', 'quiet', 'one failed'])
})

test('stopping lets go: the stopped utterance finishes nothing', () => {
  const { log, voice, utterance, say } = rig()
  const one = utterance()
  say('one', one)
  voice.stop()
  one.onend({})

  assert.ok(!log.includes('one spoken'), log.join(', '))
})
