/**
 * Showing the template's cells the way Excel shows them: each value through
 * its own number format from the original workbook ("#,##0.00", "0.00%",
 * "dd/mm/yy"…). A light reading of Excel's format codes — enough for the ones
 * PLANTILLA_LIBRE.xls uses.
 */

export function decodeAddress(address: string): { row: number; col: number } {
  const match = /^([A-Z]{1,3})(\d+)$/.exec(address)
  if (!match) return { row: 0, col: 0 }
  let col = 0
  for (const ch of match[1]) col = col * 26 + (ch.charCodeAt(0) - 64)
  return { row: Number(match[2]), col }
}

export function columnName(col: number): string {
  let name = ''
  let c = col
  while (c > 0) {
    const r = (c - 1) % 26
    name = String.fromCharCode(65 + r) + name
    c = Math.floor((c - 1) / 26)
  }
  return name
}

/** Excel's 1900 date system: serial 1 is 01/01/1900, with the fictitious 29/02/1900. */
export function serialToDate(serial: number): Date {
  return new Date(Date.UTC(1899, 11, 30) + Math.round(serial) * 86_400_000)
}

export function serialToIso(serial: number): string {
  return serialToDate(serial).toISOString().slice(0, 10)
}

function decimalsIn(section: string): number {
  const match = /0\.(0+)/.exec(section)
  return match ? match[1].length : 0
}

/** A format section without what only affects layout: quoted text, [locale] tags, escapes, padding. */
function cleanSection(section: string): string {
  return section
    .replace(/"[^"]*"/g, '')
    .replace(/\[[^\]]*\]/g, '')
    .replace(/_./g, '')
    .replace(/\*./g, '')
    .replace(/\\(.)/g, '$1')
}

/**
 * A number as its cell's format shows it. With `units`, the unit a format
 * writes after the number in quotes («#,##0.00\\ "m²t"») is shown too, as
 * Excel does: the small templates' calculator asks for it; the professional
 * template's sheets keep their old «Pts» suffixes out.
 */
export function formatCellValue(value: unknown, format: string | undefined, locale = 'es-ES', options: { units?: boolean } = {}): string {
  if (value === null || value === undefined) return ''
  if (typeof value === 'boolean') return value ? 'VERDADERO' : 'FALSO'
  if (typeof value === 'string') return value
  if (typeof value !== 'number' || !Number.isFinite(value)) return String(value)

  const nf = format ?? 'General'
  if (nf === 'General' || nf === '@') return value.toLocaleString(locale, { maximumFractionDigits: 4 })

  const sections = nf.split(';')
  // Accounting formats print zero as a dash in their third section.
  if (value === 0 && sections[2] !== undefined && /"-|\\-/.test(sections[2])) return '-'

  const rawSection = value < 0 && sections[1] ? sections[1] : sections[0]
  const section = cleanSection(rawSection)
  const lower = section.toLowerCase()

  // Dates: day, month and year codes, no digit placeholders.
  if (/[dmy]/.test(lower) && !/[0#]/.test(lower)) {
    if (value === 0) return ''
    const date = serialToDate(value)
    return lower.includes('d')
      ? date.toLocaleDateString(locale, { timeZone: 'UTC' })
      : date.toLocaleDateString(locale, { timeZone: 'UTC', month: 'short', year: 'numeric' })
  }

  const digits = decimalsIn(section)
  if (lower.includes('%')) {
    return `${(value * 100).toLocaleString(locale, { minimumFractionDigits: digits, maximumFractionDigits: digits })} %`
  }

  // "0000" pads account codes; "#,##0" groups thousands.
  const pad = /^0{2,}$/.exec(section.trim())
  if (pad) return String(Math.round(value)).padStart(pad[0].length, '0')

  const text = Math.abs(value).toLocaleString(locale, {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
    useGrouping: section.includes(','),
  })
  // A unit in quotes at the end of the format («\\ "€"», «" m²t/m²s"»), where asked for.
  const unit = options.units ? /(\\ )?"([^"]+)"\s*$/.exec(rawSection) : null
  // A currency written into the format («#,##0.00 €») is shown, as Excel does.
  const shown = unit
    ? `${text}${unit[1] || unit[2].startsWith(' ') ? ' ' : ''}${unit[2].trim()}`
    : section.includes('€') ? `${text} €` : text
  // "(1,234)" formats show negatives in brackets.
  if (value < 0) return sections[1] && sections[1].includes('(') ? `(${shown})` : `-${shown}`
  return shown
}

/** «1.250.000»: one to three digits, then groups of three after a point. */
const THOUSANDS = /^\d{1,3}(\.\d{3})+$/

/**
 * The digits of an Arabic or a Persian keyboard («١٢٥٠», «۱۲۵۰») as the
 * templates write them: the page is offered in Arabic, and a phone set to it
 * can type these in a field of figures.
 */
export function latinDigits(text: string): string {
  return text
    .replace(/[\u0660-\u0669]/g, (digit) => String(digit.charCodeAt(0) - 0x0660))
    .replace(/[\u06f0-\u06f9]/g, (digit) => String(digit.charCodeAt(0) - 0x06f0))
}

/**
 * A number as it is written in Spain, where the templates are from:
 * «1.250.000,50», «1250000,5», «800.000». The comma is the decimal sign and
 * the points before it group thousands.
 *
 * Without a comma, points in groups of three are thousands as well
 * («1.250.000»). One point alone is the doubtful case: «800.000» is eight
 * hundred thousand in a cell of amounts (`grouped`, the default), and a point
 * that groups nothing is a decimal sign there too («1586.49», «0.500»); in a
 * cell of small figures (a percentage, a ratio) a lone point is always the
 * decimal sign («4.125»). The English way is read where it cannot be
 * mistaken («1,250,000», «1,250,000.50»). A «€» or a «%» at the end is left
 * out, and Arabic digits are read with their own signs («١٬٢٥٠٫٥» is 1.250,5).
 *
 * Null when it is not a number («1.25.0», «1,250.5», «abc»): the field says
 * so instead of guessing. «800.000» was once read as 800, and a plot priced
 * at 800 € came out without a word.
 */
export function parseLocaleNumber(input: string, options: { grouped?: boolean } = {}): number | null {
  const grouped = options.grouped ?? true
  let text = latinDigits(input)
    .replace(/\u066b/g, ',')
    .replace(/\u066c/g, '.')
    .replace(/\s/g, '')
    .replace(/\u2212/g, '-')
    .replace(/[€%\u066a]$/, '')
  const negative = text.startsWith('-')
  if (/^[+-]/.test(text)) text = text.slice(1)
  if (!/^[\d.,]+$/.test(text) || !/\d/.test(text)) return null

  const commas = text.split(',').length - 1
  const points = text.split('.').length - 1
  let plain: string | null = null
  if (commas === 0) {
    if (points === 0) plain = text
    else if (THOUSANDS.test(text) && (points > 1 || (grouped && !/^0+\./.test(text)))) plain = text.replace(/\./g, '')
    else if (points === 1) plain = text
  } else if (commas === 1) {
    const [whole, decimals] = text.split(',')
    if (!whole.includes('.') || THOUSANDS.test(whole)) plain = `${whole.replace(/\./g, '')}.${decimals}`
  } else if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(text)) {
    plain = text.replace(/,/g, '')
  }
  if (plain === null) return null

  const number = Number(plain)
  if (!Number.isFinite(number)) return null
  return negative && number !== 0 ? -number : number
}

/**
 * A price in whole euros as it is typed in Spain: «1.250», «1250», «1.250,00»
 * and «1.250 €» are 1 250 €. Cents, a negative or what is not a number is
 * null, never rounded into another amount (a number field read «1.250» as
 * 1,25 and «1,5» as 15).
 */
export function readWholeEuros(input: string): number | null {
  const value = parseLocaleNumber(input, { grouped: true })
  return value !== null && Number.isInteger(value) && value >= 0 ? value : null
}

/**
 * A number as its field holds it while it is edited, the way Excel shows a
 * cell being typed in: no grouping, a decimal comma, never an exponent
 * («1250000,5»). parseLocaleNumber() reads it back the same in any cell.
 */
export function numberToInput(value: number): string {
  return value.toLocaleString('en-US', { useGrouping: false, maximumFractionDigits: 10 }).replace('.', ',')
}

/**
 * The same number as the field shows it once it is left, so that what was
 * understood is what is read: thousands grouped where the cell holds amounts
 * («1.250.000,5»), plain where it holds small figures («1,5»).
 */
export function formatInputNumber(value: number, grouped = true): string {
  return value.toLocaleString('es-ES', { useGrouping: grouped ? 'always' : false, maximumFractionDigits: 10 })
}

/** Whether a cell's own format groups thousands («#,##0.00 €» does, «0.00» and «0.0000" m²t/m²s"» do not). */
export function formatGroupsThousands(format: string | undefined): boolean {
  if (!format) return true
  return cleanSection(format.split(';')[0]).includes(',')
}

/**
 * What a figure's field holds once it is left (useNumberField): the number
 * understood, in its plain form, so «800.000» stays eight hundred thousand
 * whatever is typed after it; null when it holds that already or is not a
 * number (it stays as typed, and says so).
 */
export function valueOnLeave(value: string, grouped: boolean): string | null {
  const parsed = parseLocaleNumber(value, { grouped })
  return parsed !== null && numberToInput(parsed) !== value ? numberToInput(parsed) : null
}

/** What a figure's field shows: what is typed while it has the cursor (or is not a number), what was understood once left. */
export function fieldShown(value: string, grouped: boolean, focused: boolean): string {
  const parsed = parseLocaleNumber(value, { grouped })
  return focused || parsed === null ? value : formatInputNumber(parsed, grouped)
}
