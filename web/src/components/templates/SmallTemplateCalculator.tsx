import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { isAxiosError } from 'axios'
import { Download, RefreshCw, RotateCcw } from 'lucide-react'
import { useUser } from '@/api/auth'
import type { InputValues } from '@/api/financials'
import {
  downloadWorkbook,
  useCalculateSmallTemplate,
  useSmallTemplate,
  type SmallTemplateInput,
  type SmallTemplateResult,
  type TemplateKey,
} from '@/api/templates'
import { CellHelp, WithHelp } from '@/components/templates/CellHelp'
import { LegalParametersPanel } from '@/components/templates/LegalParametersPanel'
import { Button } from '@/components/ui/button'
import { useNumberField } from '@/hooks/useNumberField'
import { decodeAddress, formatCellValue as formatCell, formatGroupsThousands, numberToInput, parseLocaleNumber } from '@/lib/sheet'
import { keepTemplateInputs, readTemplateInputs } from '@/lib/templateMemory'
import { cn } from '@/lib/utils'

/** Rows 1 and 2 of each template are its title and its instructions: the page says both. */
const FIRST_ROW = 3

const COMMUNITIES = 'lista: comunidades'

/** A result as its template formats it, with the unit its format writes after the number. */
const formatCellValue = (value: unknown, nf: string | undefined) => formatCell(value, nf, 'es-ES', { units: true })

const isNumeric = (input: SmallTemplateInput) => input.tipo === 'numero' || input.tipo === 'porcentaje'
const isYesNo = (input: SmallTemplateInput) => input.tipo === 'SI/NO'
const isList = (input: SmallTemplateInput) => input.tipo.startsWith('lista')
const optionsOf = (input: SmallTemplateInput) => (isYesNo(input) ? ['SI', 'NO'] : (input.opciones ?? []))

/** What the form holds for a value: percentages as a percentage, decimals with a comma. */
function toRaw(input: SmallTemplateInput, value: number | string | null): string {
  if (value === null || value === undefined) return ''
  if (typeof value !== 'number') return String(value)
  return numberToInput(input.tipo === 'porcentaje' ? Math.round(value * 100 * 1e8) / 1e8 : value)
}

/** This browser's storage, or none where it is blocked. */
function browserStore(): Storage | undefined {
  try {
    return window.localStorage
  } catch {
    return undefined
  }
}

/** The seconds a 429 asks to wait, or null for any other failure. */
function retryAfter(error: unknown): number | null {
  if (!isAxiosError(error) || error.response?.status !== 429) return null
  const seconds = Number(error.response.headers?.['retry-after'])
  return Number.isFinite(seconds) && seconds > 0 ? Math.min(seconds, 60) : 30
}

function InputCell({
  input,
  value,
  grouped,
  invalid,
  unit,
  compact = false,
  wide = false,
  onChange,
  onEditing,
}: {
  input: SmallTemplateInput
  value: string
  /** Whether the cell's own format groups thousands: it decides how «800.000» is read and shown. */
  grouped: boolean
  invalid: boolean
  /** The unit the dictionary gives the cell («€», «m²t»), written after the number. */
  unit?: string
  /** One of several cells in its row (a table of chapters): narrower, so the table fits. */
  compact?: boolean
  /** Alone on its line (a phone): as wide as the line. */
  wide?: boolean
  onChange: (value: string) => void
  onEditing: (editing: boolean) => void
}) {
  const { t, i18n } = useTranslation()
  const numeric = isNumeric(input)
  // While it is typed in, what is typed; once left, what was understood («1.250.000»).
  const field = useNumberField({ value, grouped, enabled: numeric, onChange })
  const base =
    'h-9 w-full rounded-md border border-or/50 bg-or/[0.08] px-2 text-sm text-foreground outline-none transition-colors focus:border-or focus:ring-2 focus:ring-or/30'

  if (isYesNo(input) || isList(input)) {
    return (
      <select
        className={cn(base, 'pe-7', !wide && (isYesNo(input) ? 'min-w-[5.5rem]' : 'min-w-[8rem] sm:min-w-[10rem]'))}
        value={value}
        aria-label={input.etiqueta}
        onChange={(e) => onChange(e.target.value)}
      >
        {optionsOf(input).map((option) => (
          <option key={option} value={option}>
            {option}
          </option>
        ))}
      </select>
    )
  }

  const suffix = input.tipo === 'porcentaje' ? '%' : unit
  // Not called wrong while it is being typed («1.250.» on its way to «1.250.000»).
  const flagged = invalid && !field.focused
  return (
    <span className="block">
      {/* The field and its unit on one line of their own: a message under them does not move the unit. */}
      <span className="relative block">
        <input
          className={cn(
            base,
            numeric ? 'text-end tabular-nums' : compact ? 'min-w-[9rem] sm:min-w-[10rem]' : 'min-w-[10rem] sm:min-w-[12rem]',
            numeric && (compact ? 'min-w-[5.5rem]' : 'min-w-[7.5rem]'),
            flagged && 'border-destructive focus:ring-destructive/30',
          )}
          // Room for the unit, whatever its length («€», «m²t/m²s»).
          style={suffix ? { paddingInlineEnd: `${1 + suffix.length * 0.5}rem` } : undefined}
          ref={field.ref}
          inputMode={numeric ? 'decimal' : 'text'}
          autoComplete="off"
          value={field.shown}
          placeholder={numeric ? '0' : undefined}
          aria-label={input.etiqueta}
          aria-invalid={flagged}
          title={input.nota || undefined}
          maxLength={numeric ? 24 : 120}
          onFocus={() => {
            field.onFocus()
            onEditing(true)
          }}
          onBlur={() => {
            field.onBlur()
            onEditing(false)
          }}
          // Enter closes the cell, as in Excel.
          onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()}
          onChange={(e) => onChange(e.target.value)}
        />
        {suffix && (
          <span aria-hidden className="pointer-events-none absolute inset-y-0 end-2.5 flex items-center text-xs text-muted-foreground">
            {suffix}
          </span>
        )}
      </span>
      {flagged && (
        // The sheet is Spanish (its table says so); this message is the page's.
        <span role="alert" lang={i18n.language} dir={i18n.dir()} className="mt-1 block text-start text-[11px] leading-tight text-destructive">
          {t('templates.notANumber')}
        </span>
      )}
    </span>
  )
}

/**
 * One of the small templates of the course (by its number), or the
 * professional's «números gordos» (by its id), on the platform: its own
 * sheet, laid out as in Excel, with its input cells to fill (highlighted) and
 * everything else calculated by the template's formulas on the server, with
 * the legal parameters in force where the template has them. Recalculates as
 * the student types, and downloads the same template in Excel with their inputs.
 *
 * A cell is read as Excel reads it: a figure as it is written in Spain
 * («1.250.000,50»), shown back grouped once the cell is left, and an emptied
 * cell as empty (zero for a figure), never as the example it replaced.
 *
 * Beside the name of each value, a «?» (CellHelp): what the value is, for
 * someone who has never seen it, and Nicolás's figure for it. In a table (the
 * chapters of Plantilla 4) the «?» is on each column's heading.
 */
interface CalculatorProps {
  slug: string
  templateKey: TemplateKey
  /** Whether to say what the «?» are for: once a page, above its first sheet. */
  helpHint?: boolean
}

export function SmallTemplateCalculator(props: CalculatorProps) {
  const { data: user, isPending } = useUser()
  // Known already on a signed-in page; the sheet's own placeholder meanwhile.
  if (isPending) return <div className="h-64 animate-pulse rounded-2xl border border-foreground/[0.08] bg-card" />
  const userId = user?.id ?? null
  // One instance per template and account. The sidebar moves from one module's
  // «Plantilla» to another's on the same page: the instance was kept, and the
  // previous template's figures filled the new one and were saved over its own.
  // Another account signed in on this browser (in another tab) opens its own
  // figures here, and the previous student's are not saved under its name.
  return <Calculator key={`${userId ?? 'guest'}/${props.slug}/${props.templateKey}`} userId={userId} {...props} />
}

function Calculator({ slug, templateKey, helpHint = true, userId }: CalculatorProps & { userId: number | null }) {
  const { t } = useTranslation()
  const template = useSmallTemplate(slug, templateKey)
  const calculate = useCalculateSmallTemplate(slug, templateKey)
  const [values, setValues] = useState<Record<string, string> | null>(null)
  const [result, setResult] = useState<SmallTemplateResult | null>(null)
  /** The cell being typed in: it is not called wrong before it is left. */
  const [editing, setEditing] = useState<string | null>(null)
  /** Counts the times a failed calculation is tried again. */
  const [attempt, setAttempt] = useState(0)
  const [downloading, setDownloading] = useState(false)
  const [downloadError, setDownloadError] = useState(false)

  const inputs = useMemo(() => new Map((template.data?.entradas ?? []).map((input) => [input.celda, input])), [template.data])
  const defaults = useMemo(() => {
    const out: Record<string, string> = {}
    for (const input of template.data?.entradas ?? []) out[input.celda] = toRaw(input, input.defecto)
    return out
  }, [template.data])

  // The example of the template, or what this student left last time.
  useEffect(() => {
    if (!template.data || values !== null) return
    const saved = readTemplateInputs(browserStore(), userId, slug, templateKey) ?? {}
    const next = { ...defaults }
    for (const input of template.data.entradas) {
      const kept = saved[input.celda]
      if (typeof kept !== 'string') continue
      // A choice the list no longer has (a community renamed), or a figure that is
      // not read as a number, goes back to the template's: the sheet is drawn from
      // its first calculation, and nothing is calculated while a cell is wrong.
      if ((isYesNo(input) || isList(input)) && !optionsOf(input).includes(kept)) continue
      if (isNumeric(input) && kept.trim() !== '' && parseLocaleNumber(kept) === null) continue
      next[input.celda] = kept
    }
    setValues(next)
  }, [template.data, defaults, values, slug, templateKey, userId])

  /** Whether a cell's figures are grouped, by its own format in the template (known with the first result). */
  const grouped = useMemo(() => {
    const out: Record<string, boolean> = {}
    for (const input of template.data?.entradas ?? []) {
      out[input.celda] = input.tipo === 'numero' && formatGroupsThousands(result?.hoja.celdas[input.celda]?.nf)
    }
    return out
  }, [template.data, result])

  const invalid = useMemo(() => {
    const bad = new Set<string>()
    for (const input of template.data?.entradas ?? []) {
      const raw = (values?.[input.celda] ?? '').trim()
      if (isNumeric(input) && raw !== '' && parseLocaleNumber(raw, { grouped: grouped[input.celda] }) === null) bad.add(input.celda)
    }
    return bad
  }, [template.data, values, grouped])

  /**
   * What the template receives: every input cell as the form shows it,
   * percentages as a fraction. An emptied figure is zero and an emptied name
   * is empty, as the cell would be in Excel: left out, the server would put
   * the example's value back, and the sheet would count what the form does not show.
   */
  const datos = useMemo<InputValues>(() => {
    const cells: Record<string, number | string> = {}
    for (const input of template.data?.entradas ?? []) {
      const raw = (values?.[input.celda] ?? '').trim()
      if (invalid.has(input.celda)) continue
      if (isNumeric(input)) {
        const number = raw === '' ? 0 : (parseLocaleNumber(raw, { grouped: grouped[input.celda] }) as number)
        cells[input.celda] = input.tipo === 'porcentaje' ? Math.round((number / 100) * 1e10) / 1e10 : number
      } else {
        cells[input.celda] = raw
      }
    }
    return { [template.data?.entradas[0]?.hoja ?? 'Calculadora']: cells }
  }, [template.data, values, invalid, grouped])

  // Recalculate a moment after the last keystroke. A calculation refused for
  // coming too fast (429) is tried again by itself when the server says it may.
  const datosKey = JSON.stringify(datos)
  const { mutate } = calculate
  const latest = useRef(0)
  const ready = values !== null
  useEffect(() => {
    if (!ready || invalid.size > 0) return
    const ticket = ++latest.current
    let again: number | undefined
    const timer = window.setTimeout(() => {
      mutate(JSON.parse(datosKey) as InputValues, {
        onSuccess: (data) => ticket === latest.current && setResult(data),
        onError: (error) => {
          const wait = retryAfter(error)
          if (ticket === latest.current && wait !== null) again = window.setTimeout(() => setAttempt((n) => n + 1), wait * 1000 + 500)
        },
      })
    }, 350)
    return () => {
      window.clearTimeout(timer)
      window.clearTimeout(again)
    }
    // datosKey is `datos`: retyping a figure another way calculates nothing. `attempt` asks for it again.
  }, [datosKey, ready, invalid.size, mutate, attempt])

  // Remembered in this browser, under the student's account, while every cell reads as what it is.
  useEffect(() => {
    if (values !== null && invalid.size === 0) keepTemplateInputs(browserStore(), userId, slug, templateKey, values)
  }, [values, invalid.size, slug, templateKey, userId])

  const grid = useMemo(() => {
    if (!result) return null
    let maxRow = 0
    // The column of the names: A in the five small templates, B in the professional's.
    let minCol = Infinity
    const cells = new Map<string, { address: string; value: unknown; nf?: string }>()
    const used = new Set<number>()
    // The columns of figures: where a cell is typed in or a number comes out.
    const figures = new Set<number>()
    for (const [address, cell] of Object.entries(result.hoja.celdas)) {
      const { row, col } = decodeAddress(address)
      if (row < FIRST_ROW) continue
      cells.set(`${row}:${col}`, { address, value: cell.v, nf: cell.nf })
      if (formatCellValue(cell.v, cell.nf) === '') continue
      used.add(col)
      if (typeof cell.v === 'number') figures.add(col)
      maxRow = Math.max(maxRow, row)
      minCol = Math.min(minCol, col)
    }
    for (const input of inputs.values()) {
      const { row, col } = decodeAddress(input.celda)
      used.add(col)
      figures.add(col)
      maxRow = Math.max(maxRow, row)
      minCol = Math.min(minCol, col)
    }
    const first = Number.isFinite(minCol) ? minCol : 1
    figures.delete(first)
    const cols = [...used].sort((a, b) => a - b)
    const lastFigure = Math.max(first, ...figures)
    // A column of texts the sheet sets apart from its figures by an empty
    // column is an aside of its author (the professional lists his example's
    // floors there): not the explanation of the row it happens to share.
    const asides = new Set(cols.filter((col) => col > lastFigure + 1 && !used.has(col - 1)))
    const rows = Array.from({ length: Math.max(0, maxRow - FIRST_ROW + 1) }, (_, i) => i + FIRST_ROW)
    const asideTexts = rows.flatMap((row) =>
      [...asides].map((col) => cells.get(`${row}:${col}`)).flatMap((cell) => (cell && formatCellValue(cell.value, cell.nf) !== '' ? [formatCellValue(cell.value, cell.nf)] : [])),
    )
    // A table of several columns of figures (the chapters of Plantilla 4): its cells are narrower, so it fits its card.
    return { cells, first, rows, cols, figures, asides, asideTexts, wide: figures.size > 2 }
  }, [result, inputs])

  if (template.isError) {
    const status = isAxiosError(template.error) ? template.error.response?.status : undefined
    return <p className="text-sm text-muted-foreground">{status === 403 ? t('templates.locked') : t('common.error')}</p>
  }

  const communityInput = template.data?.entradas.find((input) => input.tipo === COMMUNITIES)
  const community = communityInput ? (values?.[communityInput.celda] ?? null) : null
  // What went wrong, in the server's own words where they are meant for the student
  // (a value out of place, too many calculations in a row); otherwise ours.
  const failure = !calculate.isError
    ? null
    : isAxiosError(calculate.error) && [422, 429].includes(calculate.error.response?.status ?? 0)
      ? (calculate.error.response?.data?.errors?.datos?.[0] ?? calculate.error.response?.data?.message ?? t('templates.error'))
      : t('templates.error')
  // A cell that is not a number, once it has been left: the results wait for it.
  const flagged = [...invalid].filter((cell) => cell !== editing)
  const stale = failure !== null || flagged.length > 0
  const retry = () => setAttempt((n) => n + 1)
  const help = template.data?.ayuda ?? null
  const edit = (address: string) => (value: string) => setValues((prev) => ({ ...(prev ?? {}), [address]: value }))
  const editingOf = (address: string) => (on: boolean) => setEditing((current) => (on ? address : current === address ? null : current))

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-3">
        <Button
          variant="outline"
          size="sm"
          disabled={!template.data || invalid.size > 0 || downloading}
          onClick={async () => {
            if (!template.data) return
            setDownloading(true)
            setDownloadError(false)
            try {
              await downloadWorkbook(`/courses/${slug}/templates/${templateKey}/excel`, datos, template.data.excel)
            } catch {
              setDownloadError(true)
            } finally {
              setDownloading(false)
            }
          }}
        >
          <Download className="h-4 w-4" />
          {t('templates.download')}
        </Button>
        <Button variant="ghost" size="sm" disabled={!template.data} onClick={() => setValues({ ...defaults })}>
          <RotateCcw className="h-4 w-4" />
          {t('templates.reset')}
        </Button>
        <span className="text-xs text-muted-foreground" aria-live="polite">
          {calculate.isPending ? t('templates.calculating') : ''}
        </span>
      </div>
      {downloadError && <p className="text-sm text-destructive">{t('templates.downloadError')}</p>}
      {help && helpHint && <p className="text-sm text-muted-foreground">{t('templates.help.hint')}</p>}

      {/* The sheet is Spanish and is laid out as its Excel, left to right, on an Arabic page too: mirrored, its
          «¿…?» and the «€» after a figure changed sides. */}
      <div
        dir={grid && values !== null ? 'ltr' : undefined}
        className={cn('overflow-x-auto rounded-2xl border border-foreground/[0.08] bg-card transition-opacity', calculate.isPending && 'opacity-80')}
      >
        {!grid || values === null ? (
          failure !== null && !calculate.isPending ? (
            // The first calculation failed: say so and offer it again, instead of a table that never comes.
            <div role="alert" className="flex min-h-64 flex-col items-center justify-center gap-4 p-6 text-center">
              <p className="max-w-md text-sm text-muted-foreground">{failure}</p>
              <Button variant="outline" size="sm" onClick={retry}>
                <RefreshCw className="h-4 w-4" />
                {t('common.retry')}
              </Button>
            </div>
          ) : (
            <div className="h-64 animate-pulse" />
          )
        ) : (
          <table className="w-full border-separate border-spacing-0 text-sm" lang="es">
            <tbody>
              {grid.rows.map((row) => {
                const present = grid.cols.map((col) => ({ col, cell: grid.cells.get(`${row}:${col}`) })).filter((x) => x.cell && formatCellValue(x.cell.value, x.cell.nf) !== '')
                const rowInputs = grid.cols.filter((col) => inputs.has(`${String.fromCharCode(64 + col)}${row}`))
                if (present.length === 0 && rowInputs.length === 0) {
                  return <tr key={row} aria-hidden><td colSpan={grid.cols.length} className="h-3" /></tr>
                }
                // A row with one text and nothing else is a heading («RESULTADO»),
                // or, when it is a sentence, a note («Cifras sin IVA…»).
                if (rowInputs.length === 0 && present.length === 1 && present[0].col === grid.first && typeof present[0].cell?.value === 'string') {
                  const text = String(present[0].cell?.value)
                  if (text.length > 40) {
                    return (
                      <tr key={row}>
                        <td colSpan={grid.cols.length} className="px-4 pb-3 pt-4 text-xs leading-relaxed text-muted-foreground">
                          {text}
                        </td>
                      </tr>
                    )
                  }
                  return (
                    <tr key={row}>
                      <th colSpan={grid.cols.length} scope="colgroup" className="etiquette border-b border-foreground/[0.08] px-4 pb-2 pt-4 text-start text-or-fonce">
                        {String(present[0].cell?.value)}
                      </th>
                    </tr>
                  )
                }
                // Labels over two or more columns of figures are the header of a table
                // (Capítulo, Presupuesto…). One text where a figure goes is a result in
                // words («¿Cumple el margen objetivo?» · «SÍ»), not a header.
                const header =
                  rowInputs.length === 0 &&
                  present.every((x) => typeof x.cell?.value === 'string') &&
                  present.filter((x) => grid.figures.has(x.col)).length > 1
                // The explanation beside a figure («Decide el ITP…»): on a phone it goes
                // under the row's name instead of a third column cut off at the screen's edge.
                const noteCol = header
                  ? null
                  : (present.find((x) => x.col > grid.first && !grid.figures.has(x.col) && !grid.asides.has(x.col) && typeof x.cell?.value === 'string')?.col ?? null)
                const noteCell = noteCol === null ? undefined : grid.cells.get(`${row}:${noteCol}`)
                const note = noteCell ? formatCellValue(noteCell.value, noteCell.nf) : ''
                const compact = grid.wide || rowInputs.length > 1
                const only = rowInputs.length === 1 ? inputs.get(`${String.fromCharCode(64 + rowInputs[0])}${row}`) : undefined
                // A long choice (a community's name) gets its own line on a phone: in its
                // column it was cut to «Comunidad», Madrid's or Navarra's.
                const stacked = only && isList(only) && !isYesNo(only) ? only : undefined
                const label = grid.cells.get(`${row}:${grid.first}`)
                // The row's «?» is that of its value: the first cell after the name that has one
                // (B5; C5 in the «números gordos»). A chapter of Plantilla 4 has none: its columns do.
                const helped = header
                  ? undefined
                  : grid.cols
                      .filter((col) => col > grid.first)
                      .map((col) => help?.celdas[`${String.fromCharCode(64 + col)}${row}`])
                      .find(Boolean)
                const cellsOfRow = (
                  <tr key={row} className={cn('align-middle', stacked && 'max-sm:hidden')}>
                    {grid.cols.map((col) => {
                      const address = `${String.fromCharCode(64 + col)}${row}`
                      const input = inputs.get(address)
                      const cell = grid.cells.get(`${row}:${col}`)
                      const text = cell ? formatCellValue(cell.value, cell.nf) : ''
                      const figure = grid.figures.has(col)
                      const aside = grid.asides.has(col)
                      const Tag = header ? 'th' : 'td'
                      const cellHelp = header ? help?.celdas[address] : col === grid.first ? helped : undefined
                      return (
                        <Tag
                          key={col}
                          scope={header ? 'col' : undefined}
                          className={cn(
                            'border-b border-foreground/[0.06] py-2',
                            grid.wide ? 'px-1.5' : 'px-2',
                            // On a phone the names take the room the explanations left,
                            // and stay in view when a wide table scrolls sideways.
                            col === grid.first && 'min-w-[8.5rem] ps-4 max-sm:sticky max-sm:start-0 max-sm:z-[1] max-sm:w-full max-sm:bg-card sm:min-w-[10rem]',
                            header && 'align-bottom text-xs font-medium leading-snug text-muted-foreground',
                            header && (figure ? 'text-end' : 'text-start'),
                            // A result: a number, or a word where the figure goes.
                            !header && !input && figure && text !== '' && 'text-end font-medium tabular-nums transition-opacity',
                            !header && !input && figure && typeof cell?.value === 'number' && 'whitespace-nowrap',
                            !header && !input && figure && stale && 'opacity-40',
                            !header && !input && !figure && col > grid.first && text !== '' && 'min-w-[10rem] text-xs text-muted-foreground',
                            (col === noteCol || aside || (!input && text === '' && col > grid.first)) && 'max-sm:min-w-0 max-sm:p-0',
                          )}
                        >
                          {col === noteCol || aside ? (
                            <span className="max-sm:hidden">{text}</span>
                          ) : input ? (
                            <InputCell
                              input={input}
                              value={values[address] ?? ''}
                              grouped={grouped[address] ?? false}
                              invalid={invalid.has(address)}
                              unit={!compact && input.tipo === 'numero' && input.unidad ? input.unidad : undefined}
                              compact={compact}
                              onChange={edit(address)}
                              onEditing={editingOf(address)}
                            />
                          ) : help && cellHelp && text !== '' ? (
                            <WithHelp text={text}>
                              <CellHelp label={text} help={cellHelp} language={help.idioma} />
                            </WithHelp>
                          ) : (
                            text
                          )}
                          {col === grid.first && note && (
                            <span className="mt-1 block text-xs font-normal leading-snug text-muted-foreground sm:hidden">{note}</span>
                          )}
                        </Tag>
                      )
                    })}
                  </tr>
                )
                if (!stacked) return cellsOfRow
                const address = stacked.celda
                return (
                  <Fragment key={row}>
                    {cellsOfRow}
                    <tr className="sm:hidden">
                      <td colSpan={grid.cols.length} className="border-b border-foreground/[0.06] px-4 py-2">
                        <span className="block">
                          {help && helped ? (
                            <WithHelp text={label ? formatCellValue(label.value, label.nf) : stacked.etiqueta}>
                              <CellHelp label={label ? formatCellValue(label.value, label.nf) : stacked.etiqueta} help={helped} language={help.idioma} />
                            </WithHelp>
                          ) : label ? (
                            formatCellValue(label.value, label.nf)
                          ) : (
                            stacked.etiqueta
                          )}
                        </span>
                        {note && <span className="mt-1 block text-xs leading-snug text-muted-foreground">{note}</span>}
                        <span className="mt-2 block">
                          <InputCell
                            input={stacked}
                            value={values[address] ?? ''}
                            grouped={false}
                            invalid={false}
                            wide
                            onChange={edit(address)}
                            onEditing={editingOf(address)}
                          />
                        </span>
                      </td>
                    </tr>
                  </Fragment>
                )
              })}
            </tbody>
          </table>
        )}
      </div>
      {/* What keeps the results from being today's: said under the sheet and kept in view at the bottom of the
          screen, so that the row being typed in does not move under the cursor. */}
      {grid && stale && (
        <div
          role={failure !== null ? 'alert' : 'status'}
          className="sticky bottom-3 z-10 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-destructive/30 bg-background/95 px-4 py-3 text-sm text-destructive shadow-lg backdrop-blur max-sm:bottom-[max(0.75rem,env(safe-area-inset-bottom))]"
        >
          <span className="min-w-0 flex-1 basis-64">{failure !== null ? `${failure} ${t('templates.staleResults')}` : t('templates.fixToCalculate')}</span>
          {failure !== null && (
            <Button variant="outline" size="sm" className="text-foreground" disabled={calculate.isPending} onClick={retry}>
              <RefreshCw className="h-4 w-4" />
              {t('common.retry')}
            </Button>
          )}
        </div>
      )}
      {/* The sheet's asides, after it on a phone: beside the rows there is no room, and they are not about them. */}
      {grid && grid.asideTexts.length > 0 && (
        <ul className="space-y-0.5 text-xs leading-snug text-muted-foreground sm:hidden rtl:text-end" lang="es" dir="ltr">
          {grid.asideTexts.map((text) => (
            <li key={text}>{text}</li>
          ))}
        </ul>
      )}
      {/* The «números gordos» carry no taxes: no word about the ones in force. */}
      <p className="text-xs text-muted-foreground">{t(template.data && !template.data.legal ? 'templates.howToNoTaxes' : 'templates.howTo')}</p>

      {template.data?.legal && <LegalParametersPanel legal={template.data.legal} community={community} />}
    </div>
  )
}
