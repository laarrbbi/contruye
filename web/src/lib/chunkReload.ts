/**
 * A page chunk that no longer exists after a deploy (main.tsx,
 * `vite:preloadError`): the page reloads once to get the new release, and not
 * again within ten seconds, so a chunk missing for another reason never loops.
 */
export function reloadForMissingChunk(lastReloadAt: number, now: number): boolean {
  return now - lastReloadAt >= 10_000
}
