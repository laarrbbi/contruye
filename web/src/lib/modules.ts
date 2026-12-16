import type { TFunction } from 'i18next'

/**
 * A module's number in the instructor's package (Módulo 3 is 3 wherever it is
 * shown); a module the admin made has none and is called by its place.
 */
export function moduleNumber(module: { order: number; number?: number | null }): number {
  return module.number ?? module.order
}

/**
 * "Módulo 3" for a phase of the promotion, "Financials" for the financial
 * section, which is sold and played like a module but is not a phase.
 */
export function moduleLabel(module: { kind?: string; order: number; number?: number | null }, t: TFunction): string {
  return module.kind === 'financials' ? t('player.financialsLabel') : t('player.moduleLabel', { number: moduleNumber(module) })
}

/** The phases of the promotion only: what "12 módulos" counts. */
export function phaseModules<T extends { kind?: string }>(modules: T[]): T[] {
  return modules.filter((module) => module.kind !== 'financials')
}
