/**
 * The save, print and view-source shortcuts (ProtectedArea): Ctrl or ⌘ with
 * S, P or U, by the letter on a Latin layout or by the key it sits on, since
 * with a Russian, Ukrainian or Arabic layout `key` is «ы», «з», «г»… and the
 * browser still saves, prints or shows the source.
 */
export function refusedShortcut(event: { ctrlKey: boolean; metaKey: boolean; key: string; code: string }): boolean {
  if (!(event.ctrlKey || event.metaKey)) return false
  return ['s', 'p', 'u'].includes(event.key.toLowerCase()) || ['KeyS', 'KeyP', 'KeyU'].includes(event.code)
}
