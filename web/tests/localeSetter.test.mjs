// The language switch when two choices cross, or a language cannot be had: `npm test`.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { localeSetter } from '../src/i18n/localeSetter.ts'

/** A switch whose loads finish when the test says, with what it did written down. */
function rig() {
  const log = []
  const pending = new Map()
  const setLocale = localeSetter({
    remember: (l) => log.push(`remember ${l}`),
    load: (l) => new Promise((resolve) => pending.set(l, resolve)),
    change: async (l) => log.push(`change ${l}`),
    direction: (l) => log.push(`direction ${l}`),
  })
  const arrive = async (l) => {
    pending.get(l)()
    await new Promise((resolve) => setTimeout(resolve, 0))
  }
  return { log, setLocale, arrive }
}

test('applies the last language chosen when an earlier one arrives after it', async () => {
  const { log, setLocale, arrive } = rig()
  const first = setLocale('ar')
  const second = setLocale('ru')
  await arrive('ru')
  await arrive('ar')
  await Promise.all([first, second])

  assert.deepEqual(log, ['remember ar', 'remember ru', 'change ru', 'direction ru'])
})

test('applies each choice when they do not cross', async () => {
  const { log, setLocale, arrive } = rig()
  const first = setLocale('fr')
  await arrive('fr')
  await first
  const second = setLocale('es')
  await arrive('es')
  await second

  assert.deepEqual(log, ['remember fr', 'change fr', 'direction fr', 'remember es', 'change es', 'direction es'])
})

test('leaves the direction to a choice made while the language was changing', async () => {
  const log = []
  let release
  const setLocale = localeSetter({
    remember: (l) => log.push(`remember ${l}`),
    load: async () => {},
    change: (l) => (l === 'ar' ? new Promise((resolve) => { release = resolve }) : Promise.resolve()).then(() => log.push(`change ${l}`)),
    direction: (l) => log.push(`direction ${l}`),
  })
  const first = setLocale('ar')
  await new Promise((resolve) => setTimeout(resolve, 0))
  const second = setLocale('en')
  await second
  release()
  await first

  assert.deepEqual(log, ['remember ar', 'remember en', 'change en', 'direction en', 'change ar'])
})

test('a language whose texts fail to arrive changes nothing on screen, and says so to the caller', async () => {
  const log = []
  const setLocale = localeSetter({
    remember: (l) => log.push(`remember ${l}`),
    load: async () => {
      throw new Error('chunk missing')
    },
    change: async (l) => log.push(`change ${l}`),
    direction: (l) => log.push(`direction ${l}`),
  })
  await assert.rejects(setLocale('ar'), /chunk missing/)
  // No right-to-left page around Spanish texts.
  assert.deepEqual(log.filter((step) => !step.startsWith('remember')), [])
})
