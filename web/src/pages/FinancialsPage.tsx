import { useMemo, useState, type ReactNode } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { isAxiosError } from 'axios'
import { CalendarClock, Calculator, Download, Lock, Save, Trash2 } from 'lucide-react'
import { courseFileUrl, useLearn } from '@/api/learn'
import {
  TEMPLATE_SHEETS,
  useCalculate,
  useDeleteScenario,
  useSaveScenario,
  useScenarios,
  useTemplateInputs,
  type CalculationResult,
  type InputValues,
  type TemplateInput,
} from '@/api/financials'
import { useNumberField } from '@/hooks/useNumberField'
import { usePageTitle } from '@/hooks/usePageTitle'
import { PlayerShell } from '@/components/player/PlayerShell'
import { PlayerSkeleton } from '@/components/player/PlayerSkeleton'
import { SheetGrid } from '@/components/financials/SheetGrid'
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from '@/components/ui/accordion'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { formatCellValue, numberToInput, parseLocaleNumber, serialToIso } from '@/lib/sheet'
import { cn } from '@/lib/utils'
import { downloadWorkbook, type CellHelpText } from '@/api/templates'
import { ExtraOffer } from '@/components/extra/ExtraOffer'
import { LoadFailed, PageLoadFailed } from '@/components/LoadFailed'
import { refusal, serverMessage } from '@/lib/refusal'
import { CellHelp, WithHelp } from '@/components/templates/CellHelp'
import { LegalParametersPanel } from '@/components/templates/LegalParametersPanel'

/** The summary sheet: it is the simplified template, cell for cell. */
const SUMMARY_SHEET = '3ª Coste Total Promoción'

const keyOf = (input: Pick<TemplateInput, 'hoja' | 'celda'>) => `${input.hoja}!${input.celda}`

const isNumeric = (input: TemplateInput) => input.tipo === 'numero' || input.tipo === 'porcentaje'

/**
 * A figure as it is written in Spain. The template's amounts, areas and
 * counts group thousands («1.250.000»); its percentages are fractions
 * («0,05»), where a point can only be the decimal sign.
 */
const readNumber = (input: TemplateInput, raw: string) => parseLocaleNumber(raw, { grouped: input.tipo === 'numero' })

/** What the form shows for a value of the template (or of a saved scenario). */
function toRaw(input: TemplateInput, value: number | string | null | undefined): string {
  if (value === null || value === undefined) return ''
  // No date (0) where the template's own default is no date: the field stays empty, and means the same.
  if (input.tipo === 'fecha' && value === 0 && input.defecto === 0) return ''
  if (input.tipo === 'fecha' && typeof value === 'number') return serialToIso(value)
  if (typeof value === 'number') return numberToInput(value)
  return value
}

function defaultLabel(input: TemplateInput, formulaLabel: string): string {
  if (input.defecto_es_formula) return formulaLabel
  if (input.defecto === null || input.defecto === '') return ''
  if (input.tipo === 'fecha' && typeof input.defecto === 'number') {
    return input.defecto === 0 ? '' : formatCellValue(input.defecto, 'dd/mm/yyyy')
  }
  return typeof input.defecto === 'number' ? formatCellValue(input.defecto, undefined) : String(input.defecto)
}

/** The calendar warning of Datos de Partida E79, as the template writes it: «AVISO…» or «Calendario O.K.…». */
function CalendarNotice({ text }: { text: string }) {
  const warning = text.startsWith('AVISO')
  return (
    <p className={cn('flex items-start gap-1.5 text-[11px] leading-snug rtl:justify-end', warning ? 'font-medium text-or-fonce' : 'text-muted-foreground')} lang="es" dir="ltr">
      <CalendarClock className="mt-px h-3.5 w-3.5 shrink-0" aria-hidden />
      <span>
        {text} <span className="font-mono text-[10px] opacity-70">E79</span>
      </span>
    </p>
  )
}

/** The «?» of an input: its explanation, what the 24-home example gives it and, where he left one, the professional's note. */
interface FieldHelp {
  text: CellHelpText
  note?: string
  /** The language the explanation is in. */
  language: string
}

/**
 * A field's name with its «?». The «?» is a button, so it cannot go inside
 * the <label>: the name is the field's label in two pieces, and the «?» keeps
 * beside the last word, never on a line of its own.
 */
function FieldName({ id, text, children }: { id: string; text: string; children?: ReactNode }) {
  const cut = text.trimEnd().lastIndexOf(' ')
  return (
    <span className="min-w-0">
      {cut >= 0 && <label htmlFor={id}>{text.slice(0, cut + 1)}</label>}
      <span className="whitespace-nowrap">
        <label htmlFor={id}>{text.slice(cut + 1)}</label>
        {children}
      </span>
    </span>
  )
}

function Field({
  input,
  value,
  invalid,
  onChange,
  onEditing,
  notice,
  help,
}: {
  input: TemplateInput
  value: string
  invalid: boolean
  onChange: (value: string) => void
  /** The cursor enters the field (true) or leaves it (false). */
  onEditing: (editing: boolean) => void
  /** The template's own word on this value, after a calculation (the calendar beside month zero). */
  notice?: string | null
  help?: FieldHelp
}) {
  const { t, i18n } = useTranslation()
  const id = `in-${input.hoja}-${input.celda}`.replace(/[^a-zA-Z0-9-]/g, '_')
  const placeholder = defaultLabel(input, t('financials.formulaDefault'))
  // While it is typed in, what is typed; once left, what was understood («1.250.000»).
  const field = useNumberField({ value, grouped: input.tipo === 'numero', enabled: isNumeric(input), onChange })
  const percent = input.tipo === 'porcentaje' ? field.parsed : null
  // Not called wrong while it is being typed («1.250.» on its way to «1.250.000»).
  const flagged = invalid && !field.focused

  let control
  if (input.tipo === 'SI/NO' || input.tipo.startsWith('lista:')) {
    const options = input.tipo === 'SI/NO' ? ['SI', 'NO'] : (input.opciones ?? input.tipo.slice(6).trim().split('/'))
    control = (
      <Select dir="ltr" value={value === '' ? undefined : value} onValueChange={onChange}>
        <SelectTrigger id={id} className="h-9">
          <SelectValue placeholder={placeholder || '—'} />
        </SelectTrigger>
        <SelectContent>
          {options.map((option) => (
            <SelectItem key={option} value={option}>
              {option}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    )
  } else if (input.tipo === 'fecha') {
    // The days the template can count: from 1 March 1900 (its calendar's first) to the last of 9999.
    control = <Input id={id} type="date" min="1900-03-01" max="9999-12-31" className="h-9" value={value} onChange={(e) => onChange(e.target.value)} />
  } else {
    control = (
      <Input
        id={id}
        className={cn('h-9', flagged && 'border-destructive')}
        inputMode={input.tipo === 'texto' ? 'text' : 'decimal'}
        ref={field.ref}
        autoComplete="off"
        value={field.shown}
        placeholder={placeholder}
        aria-invalid={flagged}
        onFocus={() => {
          field.onFocus()
          onEditing(true)
        }}
        onBlur={() => {
          field.onBlur()
          onEditing(false)
        }}
        onChange={(e) => onChange(e.target.value)}
      />
    )
  }

  return (
    <div className="space-y-1">
      <div className="flex items-baseline justify-between gap-2 text-xs font-medium">
        <FieldName id={id} text={input.etiqueta}>
          {help && (
            <CellHelp
              label={input.etiqueta}
              help={help.text}
              language={help.language}
              exampleTitle={t('financials.help.example')}
              lessonWith="explanation"
              note={help.note}
            />
          )}
        </FieldName>
        <span className="shrink-0 font-mono text-[10px] text-muted-foreground">{input.celda}</span>
      </div>
      {control}
      <p className="text-[11px] leading-snug text-muted-foreground">
        {[input.unidad, percent !== null ? `= ${formatCellValue(percent, '0.00%')}` : null, input.nota].filter(Boolean).join(' · ')}
      </p>
      {flagged && (
        <p role="alert" lang={i18n.language} dir={i18n.dir()} className="text-[11px] text-destructive">
          {t('financials.notANumber')}
        </p>
      )}
      {notice && <CalendarNotice text={notice} />}
    </div>
  )
}

/**
 * Financials: the professional template (the corrected PLANTILLA_LIBRE), the
 * extra at the end of the course, calculated by the platform with its own
 * formulas and the legal parameters in force. The form is the template's
 * input cells, by section, as its dictionary describes them; whatever is left
 * empty keeps the template's own default. Results are the template's sheets.
 * A student without the extra sees its offer instead.
 */
export function FinancialsPage() {
  const { slug } = useParams<{ slug: string }>()
  const { t } = useTranslation()
  usePageTitle(t('financials.title'))
  const learn = useLearn(slug)
  const inputs = useTemplateInputs(slug)
  const calculate = useCalculate(slug)
  const scenarios = useScenarios(slug)
  const saveScenario = useSaveScenario(slug)
  const deleteScenario = useDeleteScenario(slug)

  const [values, setValues] = useState<Record<string, string>>({})
  const [scenarioId, setScenarioId] = useState<number | null>(null)
  const [scenarioName, setScenarioName] = useState('')
  const [result, setResult] = useState<CalculationResult | null>(null)
  /** The field with the cursor: what is typed in it is not called wrong until it is left. */
  const [editing, setEditing] = useState<string | null>(null)
  /** The inputs the results on the page were calculated with. */
  const [calculated, setCalculated] = useState<string | null>(null)
  const [sheetName, setSheetName] = useState<string>('6ª Cash-flow')
  const [downloading, setDownloading] = useState(false)
  const [downloadError, setDownloadError] = useState(false)
  /** Why the last save or delete of a scenario did not happen. */
  const [scenarioError, setScenarioError] = useState<string | null>(null)
  /** The name and inputs last saved: «Guardado» only while the form still holds them. */
  const [savedKey, setSavedKey] = useState<string | null>(null)

  const sections = useMemo(() => {
    const groups = new Map<string, TemplateInput[]>()
    for (const input of inputs.data?.entradas ?? []) {
      groups.set(input.seccion, [...(groups.get(input.seccion) ?? []), input])
    }
    return [...groups.entries()]
  }, [inputs.data])

  /** The «?» of each input, by «sheet!cell»: its explanations joined, one to a line. */
  const help = inputs.data?.ayuda ?? null
  const fieldHelp = useMemo(() => {
    const byCell = new Map<string, FieldHelp>()
    for (const [key, cell] of Object.entries(help?.celdas ?? {})) {
      const que = cell.que.map((text) => help?.textos[text] ?? '').filter((text) => text !== '')
      if (que.length > 0) {
        byCell.set(key, { text: { que: que.join('\n'), ejemplo: cell.ejemplo, leccion: cell.leccion }, note: cell.nota, language: help?.idioma ?? 'es' })
      }
    }
    return byCell
  }, [help])

  const invalid = useMemo(() => {
    const bad = new Set<string>()
    for (const input of inputs.data?.entradas ?? []) {
      const raw = values[keyOf(input)] ?? ''
      if (isNumeric(input) && raw.trim() !== '' && readNumber(input, raw) === null) {
        bad.add(keyOf(input))
      }
    }
    return bad
  }, [inputs.data, values])

  /** Only what was filled in: the rest keeps the template's defaults. */
  const datos = useMemo<InputValues>(() => {
    const out: InputValues = {}
    for (const input of inputs.data?.entradas ?? []) {
      const raw = (values[keyOf(input)] ?? '').trim()
      if (raw === '') continue
      const value = isNumeric(input) ? readNumber(input, raw) : raw
      if (value === null) continue
      out[input.hoja] = { ...(out[input.hoja] ?? {}), [input.celda]: value }
    }
    return out
  }, [inputs.data, values])

  const load = (data: InputValues) => {
    const next: Record<string, string> = {}
    for (const input of inputs.data?.entradas ?? []) {
      const value = data[input.hoja]?.[input.celda]
      if (value !== undefined) next[keyOf(input)] = toRaw(input, value)
    }
    setValues(next)
    setResult(null)
    setSavedKey(null)
    setScenarioError(null)
  }

  // The results are those of the last «Calcular»: once an input changes they are of other figures, and the page says so.
  const datosKey = useMemo(() => JSON.stringify(datos), [datos])
  const outdated = result !== null && calculated !== null && calculated !== datosKey
  const scenarioKey = JSON.stringify([scenarioName.trim(), datosKey])

  const forgetScenario = () => {
    setScenarioId(null)
    setScenarioName('')
  }

  const save = () => {
    const key = scenarioKey
    const updating = scenarioId !== null
    // «Guardado» speaks of the last save or delete: until this one is done, nothing is said.
    setSavedKey(null)
    setScenarioError(null)
    saveScenario.mutate(
      { id: scenarioId ?? undefined, name: scenarioName.trim(), inputs: datos },
      {
        onSuccess: (saved) => {
          setScenarioId(saved.id)
          setSavedKey(key)
        },
        onError: (error) => {
          // Deleted meanwhile (in another window): the next save keeps it as a new one.
          if (updating && isAxiosError(error) && error.response?.status === 404) {
            setScenarioId(null)
            setScenarioError(t('financials.scenarioGone'))
            return
          }
          setScenarioError(serverMessage(error, ['name', 'inputs']) ?? t('financials.saveFailed'))
        },
      },
    )
  }

  const remove = (id: number) => {
    setSavedKey(null)
    setScenarioError(null)
    deleteScenario.mutate(id, {
      onSuccess: forgetScenario,
      onError: (error) => {
        // Already deleted (in another window): it is gone, as asked.
        if (isAxiosError(error) && error.response?.status === 404) return forgetScenario()
        setScenarioError(serverMessage(error) ?? t('financials.deleteFailed'))
      },
    })
  }

  const run = (sheet = sheetName) =>
    calculate.mutate(
      { datos, hojas: [SUMMARY_SHEET, sheet].filter((name, i, all) => all.indexOf(name) === i) },
      {
        onSuccess: (data) => {
          setResult(data)
          setCalculated(datosKey)
        },
      },
    )

  if (learn.isLoading || inputs.isLoading) return <PlayerSkeleton />

  const status = isAxiosError(inputs.error) ? inputs.error.response?.status : undefined

  // Not bought: the module stays closed, with the extra's offer.
  if (learn.data && slug && status === 403) {
    return (
      <PlayerShell data={learn.data} location={{ financials: true }}>
        <header className="space-y-2">
          <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
            <Lock className="h-4 w-4" />
            {t('player.financialsLabel')} · {t('extra.badge')}
          </p>
          <h1 className="titre text-[clamp(1.75rem,1.3rem+1.6vw,2.75rem)]">{t('financials.title')}</h1>
          <p className="text-sm text-muted-foreground">{t('financials.locked')}</p>
        </header>
        <ExtraOffer slug={slug} />
      </PlayerShell>
    )
  }

  // Only a page that never loaded is an error page; anything but a refusal
  // can be tried again.
  if (!learn.data || !inputs.data) {
    return (
      <PageLoadFailed
        title={refusal(learn.error) ? t('player.notEnrolled') : undefined}
        error={learn.data ? inputs.error : learn.error}
        onRetry={() => {
          if (!learn.data) void learn.refetch()
          if (!inputs.data) void inputs.refetch()
        }}
        retrying={learn.isFetching || inputs.isFetching}
      >
        <Button asChild variant="outline">
          <Link to={slug ? `/learn/${slug}` : '/dashboard'}>{t('common.back')}</Link>
        </Button>
      </PageLoadFailed>
    )
  }

  const data = learn.data
  const lessonF8 = data.modules.flatMap((m) => m.lessons).find((lesson) => lesson.title.startsWith('Lección F.8'))
  // In the server's words where it gave some (a value refused, too many in a row, the service down); otherwise ours.
  const calcError = calculate.isError ? (serverMessage(calculate.error, ['datos', 'hojas']) ?? t('templates.error')) : null
  const files = data.course.files.filter((file) => file.access === 'financials' && !file.is_locked)
  const community = values['Datos de Partida!D93'] || String(inputs.data.entradas.find((input) => input.celda === 'D93')?.defecto ?? '')
  const example = inputs.data.ejemplos.find((e) => e.key === '24-viviendas') ?? inputs.data.ejemplos[0]
  const guideExample = inputs.data.ejemplos.find((e) => e.key === 'guia-profesional')
  // The first cell that is not a number (the one being typed in aside): nothing is calculated while there is one.
  const wrong = inputs.data.entradas.find((input) => invalid.has(keyOf(input)) && keyOf(input) !== editing)
  // Beside month zero (Datos de Partida D79): whether every payment falls inside the 48 months of the cash flow.
  const calendar = typeof result?.calendario === 'string' && result.calendario !== '' ? result.calendario : null

  return (
    <PlayerShell data={data} location={{ financials: true }}>
      <header className="space-y-2">
        <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
          <Calculator className="h-4 w-4 text-primary" />
          {t('player.financialsLabel')}
        </p>
        <h1 className="titre text-[clamp(1.75rem,1.3rem+1.6vw,2.75rem)]">{t('financials.title')}</h1>
        <p className="text-sm text-muted-foreground">{t('financials.lead')}</p>
        <p className="text-xs leading-relaxed text-muted-foreground">
          {t('financials.paramsNotice')}{' '}
          {lessonF8 && (
            <Link to={`/learn/${data.course.slug}/lessons/${lessonF8.id}`} className="font-medium underline underline-offset-2">
              {lessonF8.title}
            </Link>
          )}
        </p>
      </header>

      <LegalParametersPanel legal={inputs.data.legal} community={community} />

      {/* Scenarios */}
      <section className="space-y-3 rounded-lg border p-4">
        <div className="flex flex-wrap items-center gap-2">
          <Select
            value={scenarioId === null ? undefined : String(scenarioId)}
            onValueChange={(value) => {
              const scenario = scenarios.data?.find((s) => s.id === Number(value))
              if (!scenario) return
              setScenarioId(scenario.id)
              setScenarioName(scenario.name)
              load(scenario.inputs)
            }}
          >
            <SelectTrigger className="h-9 w-full sm:w-[240px]" aria-label={t('financials.scenarios')}>
              <SelectValue placeholder={t('financials.scenarios')} />
            </SelectTrigger>
            <SelectContent>
              {(scenarios.data ?? []).map((scenario) => (
                <SelectItem key={scenario.id} value={String(scenario.id)}>
                  {scenario.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Button
            variant="outline"
            size="sm"
            onClick={() => {
              forgetScenario()
              load(example?.datos ?? {})
            }}
          >
            {t('financials.loadExample')}
          </Button>
          {guideExample && (
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                forgetScenario()
                load(guideExample.datos)
              }}
            >
              {t('financials.loadGuideExample')}
            </Button>
          )}
          <Button
            variant="ghost"
            size="sm"
            onClick={() => {
              forgetScenario()
              load({})
            }}
          >
            {t('financials.reset')}
          </Button>
        </div>
        {/* An empty list would tell a student their saved work is gone. */}
        {scenarios.isError && !scenarios.data && (
          <LoadFailed error={scenarios.error} onRetry={() => void scenarios.refetch()} retrying={scenarios.isFetching} />
        )}
        <div className="flex flex-wrap items-center gap-2">
          <Input
            className="h-9 w-full sm:w-[240px]"
            value={scenarioName}
            placeholder={t('financials.scenarioName')}
            maxLength={120}
            onChange={(e) => setScenarioName(e.target.value)}
          />
          <Button
            size="sm"
            variant="outline"
            disabled={scenarioName.trim() === '' || saveScenario.isPending || invalid.size > 0}
            onClick={save}
          >
            <Save className="h-4 w-4" />
            {scenarioId ? t('financials.update') : t('financials.save')}
          </Button>
          {scenarioId !== null && (
            <Button size="sm" variant="ghost" disabled={deleteScenario.isPending} onClick={() => remove(scenarioId)}>
              <Trash2 className="h-4 w-4" />
              {t('financials.delete')}
            </Button>
          )}
          {savedKey === scenarioKey && (
            <span role="status" className="text-xs text-success">
              {t('financials.saved')}
            </span>
          )}
        </div>
        {scenarioError && (
          <p role="alert" className="text-sm text-destructive">
            {scenarioError}
          </p>
        )}
      </section>

      {/* The template's input cells, section by section */}
      <section className="space-y-2">
        <h2 className="text-base font-semibold">{t('financials.inputsTitle')}</h2>
        {fieldHelp.size > 0 && <p className="text-sm text-muted-foreground">{t('financials.help.hint')}</p>}
        <p className="text-xs text-muted-foreground">
          <bdi lang="es">{inputs.data.porcentajes}</bdi> · {t('financials.emptyKeepsDefault')}
        </p>
        {/* The template's cells are Spanish: named, laid out and read left to right, on an Arabic page too. */}
        <div lang="es" dir="ltr">
          <Accordion type="multiple" dir="ltr" defaultValue={sections.slice(0, 2).map(([name]) => name)} className="rounded-lg border">
            {sections.map(([name, fields]) => (
              <AccordionItem key={name} value={name} className="px-4">
                <AccordionTrigger className="text-sm">
                  {name} <span className="ms-2 text-xs font-normal text-muted-foreground">({fields.length})</span>
                </AccordionTrigger>
                <AccordionContent>
                  <div className="grid gap-x-4 gap-y-3 pb-2 sm:grid-cols-2 lg:grid-cols-3">
                    {fields.map((field) => (
                      <Field
                        key={keyOf(field)}
                        input={field}
                        value={values[keyOf(field)] ?? ''}
                        invalid={invalid.has(keyOf(field))}
                        onChange={(value) => setValues((prev) => ({ ...prev, [keyOf(field)]: value }))}
                        onEditing={(on) => setEditing((current) => (on ? keyOf(field) : current === keyOf(field) ? null : current))}
                        notice={keyOf(field) === 'Datos de Partida!D79' ? calendar : null}
                        help={fieldHelp.get(keyOf(field))}
                      />
                    ))}
                  </div>
                </AccordionContent>
              </AccordionItem>
            ))}
          </Accordion>
        </div>
      </section>

      <div className="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-3 border-t bg-background/95 px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur sm:-mx-6 sm:px-6">
        <Button onClick={() => run()} disabled={calculate.isPending || invalid.size > 0}>
          <Calculator className="h-4 w-4" />
          {calculate.isPending ? t('financials.calculating') : t('financials.calculate')}
        </Button>
        {/* Why the button is off, with the cell's name: it may be in a section that is folded away. */}
        {wrong ? (
          <span role="status" className="text-xs font-medium text-destructive">
            {/* The cell's Spanish name, set apart from the sentence: inside an Arabic one its brackets changed sides. */}
            {t('financials.fixToCalculate', { field: `\u2068${wrong.etiqueta}\u2069`, section: `\u2068${wrong.seccion}\u2069` })}
          </span>
        ) : outdated ? (
          <span role="status" className="text-xs font-medium text-or-fonce">
            {t('financials.outdated')}
          </span>
        ) : (
          result && (
            <span className="text-xs text-muted-foreground">
              {result.calculo.convergido
                ? t('financials.converged', { count: result.calculo.iteraciones })
                : t('financials.notConverged', { count: result.calculo.iteraciones })}
            </span>
          )
        )}
        {calcError && <p className="w-full text-sm text-destructive">{calcError}</p>}
        {/* Where the form is folded away: the same warning, so a payment left out of the cash flow is never missed. */}
        {calendar?.startsWith('AVISO') && (
          <div className="w-full">
            <CalendarNotice text={calendar} />
          </div>
        )}
      </div>

      {result && (
        <Tabs defaultValue="summary" className={cn('space-y-3 transition-opacity', outdated && 'opacity-50')}>
          <TabsList>
            <TabsTrigger value="summary">{t('financials.tabSummary')}</TabsTrigger>
            <TabsTrigger value="simplified">{t('financials.tabSimplified')}</TabsTrigger>
            <TabsTrigger value="sheets">{t('financials.tabSheets')}</TabsTrigger>
          </TabsList>

          <TabsContent value="summary">
            <div className="md-content">
              <table>
                <thead>
                  <tr>
                    <th>{t('financials.chapter')}</th>
                    {/* Amounts keep to the right edge in every language, their heading with them. */}
                    <th className="text-right">{t('financials.net')}</th>
                    <th className="text-right">{t('financials.withVat')}</th>
                    <th className="text-right">{t('financials.vat')}</th>
                    <th className="text-right">%</th>
                  </tr>
                </thead>
                <tbody>
                  {result.resumen.map((row) => {
                    const isCoefficient = row.concepto === 'Coeficiente de paso'
                    const rowHelp = help?.resumen[row.concepto]
                    return (
                      <tr key={row.concepto} className={row.concepto === 'TOTAL' ? 'font-semibold' : undefined}>
                        {/* The template's chapters are Spanish and its amounts read left to right: «1.250,00 €» in every language. */}
                        <td lang="es" dir="ltr" className="rtl:text-end">
                          {help && rowHelp ? (
                            <WithHelp text={row.concepto}>
                              <CellHelp label={row.concepto} help={rowHelp} language={help.idioma} exampleTitle={t('financials.help.summaryExample')} />
                            </WithHelp>
                          ) : (
                            row.concepto
                          )}
                        </td>
                        <td dir="ltr" className="text-right tabular-nums">{formatCellValue(row.neto, isCoefficient ? '0.0000' : '#,##0.00 €')}</td>
                        <td dir="ltr" className="text-right tabular-nums">{formatCellValue(row.con_iva, '#,##0.00 €')}</td>
                        <td dir="ltr" className="text-right tabular-nums">{formatCellValue(row.iva, '#,##0.00 €')}</td>
                        <td dir="ltr" className="text-right tabular-nums">{formatCellValue(row.pct, '0.0%')}</td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          </TabsContent>

          <TabsContent value="simplified" className="space-y-2">
            <p className="text-xs text-muted-foreground">{t('financials.simplifiedHint')}</p>
            {result.hojas[SUMMARY_SHEET] && <SheetGrid sheet={result.hojas[SUMMARY_SHEET]} />}
          </TabsContent>

          <TabsContent value="sheets" className="space-y-2">
            <Select
              value={sheetName}
              onValueChange={(name) => {
                setSheetName(name)
                run(name)
              }}
            >
              <SelectTrigger className="h-9 w-full sm:w-[280px]" aria-label={t('financials.sheet')}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {TEMPLATE_SHEETS.map((name) => (
                  <SelectItem key={name} value={name}>
                    {name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {calculate.isPending ? (
              <p className="text-sm text-muted-foreground">{t('financials.calculating')}</p>
            ) : (
              result.hojas[sheetName] && <SheetGrid sheet={result.hojas[sheetName]} />
            )}
          </TabsContent>
        </Tabs>
      )}

      <section className="rounded-lg border">
        <h2 className="border-b px-4 py-3 text-sm font-semibold">{t('financials.originals')}</h2>
        <ul className="divide-y">
          {/* The template in Excel with these inputs and the legal parameters in force. */}
          <li className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
            <span className="min-w-0 flex-1">
              <span className="block truncate">PLANTILLA_LIBRE_corregida.xlsx</span>
              <span className="block text-xs text-muted-foreground">{t('financials.mineNote')}</span>
            </span>
            <Button
              size="sm"
              variant="outline"
              disabled={invalid.size > 0 || downloading}
              onClick={async () => {
                setDownloading(true)
                setDownloadError(false)
                try {
                  await downloadWorkbook(`/courses/${data.course.slug}/financials/excel`, datos, 'PLANTILLA_LIBRE_corregida.xlsx')
                } catch {
                  setDownloadError(true)
                } finally {
                  setDownloading(false)
                }
              }}
            >
              <Download className="h-4 w-4" />
              {t('player.download')}
            </Button>
          </li>
          {files.map((file) => (
            <li key={file.key} className="flex items-center gap-3 px-4 py-3 text-sm">
              <span className="min-w-0 flex-1">
                <span className="block">{t(`documents.files.${file.key}`)}</span>
                <span className="block truncate text-xs text-muted-foreground" dir="ltr">
                  {file.name}
                </span>
              </span>
              <Button asChild size="sm" variant="outline">
                <a href={courseFileUrl(data.course.slug, file.key)}>
                  <Download className="h-4 w-4" />
                  {t('player.download')}
                </a>
              </Button>
            </li>
          ))}
        </ul>
        {downloadError && <p className="border-t px-4 py-3 text-sm text-destructive">{t('templates.downloadError')}</p>}
        <p className="border-t px-4 py-3 text-xs text-muted-foreground">{t('financials.originalsNote')}</p>
      </section>
    </PlayerShell>
  )
}
