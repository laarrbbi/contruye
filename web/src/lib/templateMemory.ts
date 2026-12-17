/**
 * The figures a student left in a template, kept in this browser under their
 * account (a convenience, never the record of anything): on a shared computer
 * the next student opens the template's example, not the last one's figures.
 * Storage can be missing or refuse (a private window, blocked site data): the
 * figures are then simply not remembered.
 *
 * Before, they were kept per device (`construye.template.<course>.<template>`);
 * those entries belong to no one we can tell and are removed on sight.
 */

type Store = Pick<Storage, 'getItem' | 'setItem' | 'removeItem' | 'key' | 'length'>

const PREFIX = 'construye.template.'

const keyOf = (userId: number, slug: string, template: string | number) => `${PREFIX}${userId}.${slug}.${template}`

/** The per-device entries of before: no account in their key. */
function forgetUnowned(store: Store): void {
  const unowned: string[] = []
  for (let index = 0; index < store.length; index++) {
    const key = store.key(index)
    if (key?.startsWith(PREFIX) && !/^\d+\./.test(key.slice(PREFIX.length))) unowned.push(key)
  }
  for (const key of unowned) store.removeItem(key)
}

export function readTemplateInputs(store: Store | undefined, userId: number | null | undefined, slug: string, template: string | number): Record<string, string> | null {
  if (!store || !userId) return null
  try {
    forgetUnowned(store)
    const raw = store.getItem(keyOf(userId, slug, template))
    const parsed: unknown = raw ? JSON.parse(raw) : null
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return null
    return Object.fromEntries(Object.entries(parsed).filter((entry): entry is [string, string] => typeof entry[1] === 'string'))
  } catch {
    return null
  }
}

export function keepTemplateInputs(store: Store | undefined, userId: number | null | undefined, slug: string, template: string | number, values: Record<string, string>): void {
  if (!store || !userId) return
  try {
    store.setItem(keyOf(userId, slug, template), JSON.stringify(values))
  } catch {
    // A private window: the figures are simply not remembered.
  }
}
