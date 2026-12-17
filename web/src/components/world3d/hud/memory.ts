/**
 * Where the student left a module's 3D steps, kept in this browser only (a
 * convenience, never the record of anything) and under their account, so a
 * shared computer does not hand one student's place to another: the step, the
 * steps they have seen, and the lesson it belongs to, so the lesson's «Ver en
 * 3D» card can offer to carry on. A track of the module (the bank's works)
 * has its own place, apart from the module's. Every access is wrapped: private
 * windows and blocked storage simply start from the beginning.
 */
export interface WorldMemory {
  /** 1-based step, or 0 for the module's end. */
  paso: number
  visited: number[]
  lessonId: number | null
  lesson: string | null
  total: number
  title: string
}

const key = (userId: number, slug: string, moduleId: number, track: string | null | undefined) => `construye.w3d.${userId}.${slug}.${moduleId}${track ? `.${track}` : ''}`

export function readMemory(userId: number | null | undefined, slug: string | undefined, moduleId: number | null | undefined, track?: string | null): WorldMemory | null {
  if (!userId || !slug || !moduleId) return null
  try {
    const raw = window.localStorage.getItem(key(userId, slug, moduleId, track))
    if (!raw) return null
    const value = JSON.parse(raw) as Partial<WorldMemory>
    if (typeof value.paso !== 'number' || !Array.isArray(value.visited)) return null
    return {
      paso: value.paso,
      visited: value.visited.filter((n): n is number => typeof n === 'number'),
      lessonId: typeof value.lessonId === 'number' ? value.lessonId : null,
      lesson: typeof value.lesson === 'string' ? value.lesson : null,
      total: typeof value.total === 'number' ? value.total : 0,
      title: typeof value.title === 'string' ? value.title : '',
    }
  } catch {
    return null
  }
}

/**
 * The step to carry on from, as an index: the stored one if it is still in the
 * lesson it was in (a new script renumbers the steps), else none. The page's
 * own restore and its «Continuar en el paso N» both ask this.
 */
export function resumeStep(memory: WorldMemory | null, steps: readonly { lesson?: { id: number } | null }[]): number | null {
  if (!memory) return null
  // A step the script no longer has, or the module's end (0), is in no lesson.
  const index = memory.paso - 1
  return steps[index]?.lesson?.id === memory.lessonId ? index : null
}

export function writeMemory(userId: number | null | undefined, slug: string | undefined, moduleId: number | null | undefined, track: string | null | undefined, memory: WorldMemory): void {
  if (!userId || !slug || !moduleId) return
  try {
    window.localStorage.setItem(key(userId, slug, moduleId, track), JSON.stringify(memory))
  } catch {
    // Storage full or blocked: the URL still keeps the step.
  }
}

/** A flag kept once on this browser (the «Cómo funciona» card, seen). */
export function readFlag(name: string): boolean {
  try {
    return window.localStorage.getItem(`construye.w3d.${name}`) === '1'
  } catch {
    return false
  }
}

export function writeFlag(name: string): void {
  try {
    window.localStorage.setItem(`construye.w3d.${name}`, '1')
  } catch {
    // Nothing to do: the card shows again next time.
  }
}
