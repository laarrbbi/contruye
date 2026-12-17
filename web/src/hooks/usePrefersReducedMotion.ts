import { useMediaNow } from './useMediaNow'

/**
 * Whether the visitor asked for reduced motion, known on the first render and
 * kept current. A page that lays itself out differently without motion needs
 * the answer before it paints, or the visitor who asked for calm gets a flash
 * of the moving layout first.
 */
export function usePrefersReducedMotion(): boolean {
  return useMediaNow('(prefers-reduced-motion: reduce)')
}
