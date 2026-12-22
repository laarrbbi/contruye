import { useEffect, useId, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowRight, Lock } from 'lucide-react'
import { useSolarCalculation, useSolarOptions, type SolarInput, type SolarResult } from '@/api/solar'
import { LoadFailed } from '@/components/LoadFailed'
import { retryAfterSeconds } from '@/lib/refusal'
import { solarBounds } from '@/lib/solarBounds'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { latinDigits } from '@/lib/sheet'
import { cn, intlLocale } from '@/lib/utils'

export interface SolarUnlock {
  to: string
  state?: { from: string }
  /** The button's words: «Desbloquear…» with Module 1's price, or «Abrir…» for its owner. */
  label: string
}

const FIELD =
  'h-12 w-full rounded-xl border bg-white pe-14 ps-4 text-start text-[1.0625rem] font-medium tabular-nums text-plume outline-none transition-colors focus-visible:ring-2'
const FIELD_OK = 'border-plume/15 focus-visible:border-plume/40 focus-visible:ring-or/40'
const FIELD_WRONG = 'border-[#B42318] focus-visible:ring-[#B42318]/30'

/** What the template's sample accepts (SolarCalculatorController): beyond it the server answers nothing. */
/** The most digits of the price and of the buildable area. The other two bounds are the server's (solarBounds). */
const LIMITS = { price: 9, buildable: 7 } as const

/** The decimal sign of a language: «,» in Spanish, «.» in English. */
function decimalSign(locale: string): string {
  return new Intl.NumberFormat(locale).formatToParts(1.5).find((part) => part.type === 'decimal')?.value ?? ','
}

/**
 * "500.000" while typing in Spanish, "500,000" in English: grouped as the
 * reader writes it. What comes after the decimal sign is the decimals, kept
 * where the figure has them (the m² of a plot) and left out where it has not
 * (euros): «350.000,00» is three hundred and fifty thousand, not thirty-five million.
 */
function NumberField({
  id,
  value,
  onChange,
  suffix,
  locale,
  maxDigits,
  decimals = 0,
}: {
  id: string
  value: number
  onChange(value: number): void
  suffix: string
  locale: string
  /** The most digits before the decimal sign. */
  maxDigits: number
  decimals?: 0 | 2
}) {
  const decimal = decimalSign(locale)
  // Four digits are grouped too («3.000»): beside «500.000», «3000» reads as another kind of figure.
  const group = (n: number, digits = 0) => new Intl.NumberFormat(locale, { maximumFractionDigits: digits, useGrouping: 'always' }).format(n)
  /** What is being typed, while the field has the cursor: it can end in a decimal sign, which the number cannot hold. */
  const [text, setText] = useState<string | null>(null)
  // Left to right in every language, the unit after the number: as amounts read everywhere.
  return (
    <div dir="ltr" className="relative">
      <input
        id={id}
        dir="ltr"
        inputMode={decimals > 0 ? 'decimal' : 'numeric'}
        autoComplete="off"
        value={text ?? (value > 0 ? group(value, decimals) : '')}
        onFocus={() => setText(value > 0 ? group(value, decimals) : '')}
        onBlur={() => setText(null)}
        onChange={(event) => {
          // An Arabic keyboard's digits and decimal sign («١٢٥٠٫٥») are read as the page writes them.
          const [whole, ...rest] = latinDigits(event.target.value).replace(/\u066b/g, decimal).split(decimal)
          const digits = whole.replace(/\D/g, '').slice(0, maxDigits)
          const fraction = rest.join('').replace(/\D/g, '').slice(0, decimals)
          const shown = digits === '' && rest.length === 0 ? '' : group(Number(digits))
          setText(rest.length > 0 ? `${shown}${decimal}${fraction}` : shown)
          onChange(Number(`${digits || '0'}.${fraction || '0'}`))
        }}
        className={cn(FIELD, FIELD_OK)}
      />
      <span className="pointer-events-none absolute inset-y-0 end-4 flex items-center text-sm text-plume/55">{suffix}</span>
    </div>
  )
}

/**
 * A share typed as people write it, «0,5» for 0.5 %, kept as a fraction.
 * Empty is 0 %; what is not a share the sample takes (0 to 5 %) is NaN, and
 * the field says so: the result once stayed at the last rate it understood.
 */
function PercentField({ id, value, onChange, locale, hint, max }: { id: string; value: number; onChange(value: number): void; locale: string; hint: string; max: number }) {
  const comma = decimalSign(locale) === ','
  const [text, setText] = useState(() => String(Math.round(value * 10000) / 100).replace('.', comma ? ',' : '.'))
  const wrong = Number.isNaN(value)
  return (
    <>
      <div dir="ltr" className="relative">
        <input
          id={id}
          dir="ltr"
          inputMode="decimal"
          autoComplete="off"
          value={text}
          aria-invalid={wrong}
          aria-describedby={wrong ? `${id}-hint` : undefined}
          onChange={(event) => {
            const typed = latinDigits(event.target.value).replace(/\u066b/g, comma ? ',' : '.').replace(/[^\d.,]/g, '').slice(0, 6)
            setText(typed)
            // A lone sign is a share being typed («,5»), not a wrong one.
            const number = typed === '' || typed === ',' || typed === '.' ? 0 : Number(typed.replace(',', '.'))
            onChange(Number.isFinite(number) && number <= max ? number / 100 : Number.NaN)
          }}
          className={cn(FIELD, wrong ? FIELD_WRONG : FIELD_OK)}
        />
        <span className="pointer-events-none absolute inset-y-0 end-4 flex items-center text-sm text-plume/55">%</span>
      </div>
      {wrong && (
        <p id={`${id}-hint`} role="alert" className="text-xs text-[#B42318]">
          {hint}
        </p>
      )}
    </>
  )
}

/** The parts of the cost of the plot, as a bar and its legend. */
function Breakdown({ result, money }: { result: SolarResult; money(value: number): string }) {
  const { t } = useTranslation()
  const parts = [
    { key: 'price', label: t('solar.result.price'), value: result.price, color: 'bg-creme-100' },
    { key: 'tax', label: result.tax, value: result.tax_amount, color: 'bg-or' },
    { key: 'notary', label: t('solar.result.notary'), value: result.notary, color: 'bg-[#7FA7D9]' },
    { key: 'dd', label: t('solar.result.dueDiligence'), value: result.due_diligence, color: 'bg-creme-100/40' },
  ]
  const total = parts.reduce((sum, part) => sum + part.value, 0) || 1
  return (
    <div className="mt-5 border-t border-creme-100/10 pt-4">
      <p className="text-[0.8125rem] text-creme-100/70">{t('solar.result.breakdown')}</p>
      <div aria-hidden className="mt-2.5 flex h-2.5 overflow-hidden rounded-full bg-creme-100/10">
        {parts.map((part) => (
          <span key={part.key} className={cn('h-full transition-[width] duration-300 ease-out-strong', part.color)} style={{ width: `${(part.value / total) * 100}%` }} />
        ))}
      </div>
      <dl className="mt-3 grid gap-x-6 gap-y-1.5 text-sm min-[420px]:grid-cols-2">
        {parts.map((part) => (
          <div key={part.key} className="flex items-center justify-between gap-3">
            <dt className="flex min-w-0 items-center gap-2 text-creme-100/75">
              <span aria-hidden className={cn('h-2 w-2 shrink-0 rounded-full', part.color)} />
              <span className="truncate">{part.label}</span>
            </dt>
            <dd className="shrink-0 font-medium tabular-nums">{money(part.value)}</dd>
          </div>
        ))}
      </dl>
    </div>
  )
}

/**
 * The public sample of Plantilla 1 · Compra del solar: six of its seven
 * inputs and its results but the VAT line and the money needed on the day,
 * calculated by the package's engine on the server as the visitor types.
 * What the full template adds is listed, locked, with the way to Module 1.
 */
export function SolarCalculator({ unlock, className }: { unlock: SolarUnlock; className?: string }) {
  const { t, i18n } = useTranslation()
  const locale = intlLocale(i18n.language)
  const ids = useId()
  const options = useSolarOptions()
  const calculation = useSolarCalculation()
  const [input, setInput] = useState<SolarInput | null>(null)
  const [result, setResult] = useState<SolarResult | null>(null)
  /** Counts the times a calculation refused for coming too fast is asked again. */
  const [attempt, setAttempt] = useState(0)
  const latest = useRef(0)

  // The template's own defaults, once they arrive.
  useEffect(() => {
    if (options.data && input === null) setInput({ ...options.data.defaults })
  }, [options.data, input])

  // What the sample can calculate: a price, a buildable area and a share for the notary it takes.
  const sized = input !== null && input.price >= 1 && input.buildable_m2 >= 1
  const bounds = solarBounds(options.data?.limits)
  const notaryMax = new Intl.NumberFormat(locale).format(bounds.notaryMax)
  const shared = input !== null && Number.isFinite(input.notary_rate) && input.notary_rate >= 0 && input.notary_rate <= bounds.notaryMax / 100
  const complete = sized && shared

  // Calculated a moment after the last keystroke; an older answer never replaces a newer one.
  // The figures on the page are always those of the inputs beside them: where
  // there is nothing to calculate, or the calculation fails, they go («—»)
  // instead of staying as the answer to what was typed before.
  const { mutate } = calculation
  useEffect(() => {
    if (!input) return
    const ticket = ++latest.current
    if (!complete) {
      setResult(null)
      return
    }
    let again: number | undefined
    const timer = window.setTimeout(() => {
      mutate(input, {
        onSuccess: (data) => ticket === latest.current && setResult(data),
        onError: (error) => {
          if (ticket !== latest.current) return
          setResult(null)
          // Too many in a row (429): asked again by itself when the server says it may.
          const wait = retryAfterSeconds(error)
          if (wait !== null) again = window.setTimeout(() => setAttempt((n) => n + 1), wait * 1000 + 500)
        },
      })
    }, 350)
    return () => {
      window.clearTimeout(timer)
      window.clearTimeout(again)
    }
  }, [input, complete, mutate, attempt])

  // Grouped from four digits on («7.000 €»): Spanish leaves them ungrouped by default, beside «500.000 €».
  const money = (value: number, digits = 0) =>
    new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR', minimumFractionDigits: digits, maximumFractionDigits: digits, useGrouping: 'always' }).format(value)
  const percent = (value: number) => new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 2 }).format(value)

  const edit = (patch: Partial<SolarInput>) => setInput((current) => (current ? { ...current, ...patch } : current))
  const defaulted = options.data?.defaulted ?? []
  // The package's word on the community's rate («ITP progresivo 8–10 %: se usa el 8 %»), when it is about the tax applied.
  const regionNote = options.data?.regions.find((region) => region.name === input?.community)?.note ?? null
  const appliedTax = result?.tax ?? (input?.seller_company ? 'AJD' : 'ITP')
  const rateNote = regionNote !== null && !(appliedTax === 'AJD' ? /^ITP\b/ : /^AJD\b/).test(regionNote) ? regionNote : null
  const waiting = complete && result === null && !calculation.isError
  const label = 'block text-[0.8125rem] font-medium text-plume/70'
  const card = cn(
    'overflow-hidden rounded-[1.5rem] bg-[linear-gradient(165deg,#FFFDF8,#F6F0E4)] text-plume ring-1 ring-plume/[0.08]',
    'shadow-[0_1px_1px_rgb(7_15_28/0.12),0_30px_60px_-30px_rgb(7_15_28/0.45)]',
    className,
  )

  // Without its communities and values the form takes nothing: said, never shown as an empty form.
  if (options.isError && !options.data) {
    return (
      <div className={card}>
        <LoadFailed error={options.error} onRetry={() => void options.refetch()} retrying={options.isFetching} className="p-5 sm:p-7" />
      </div>
    )
  }

  return (
    <div className={card}>
      {/* The four inputs. */}
      <div className="grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
        <div className="space-y-2 sm:col-span-2">
          <label htmlFor={`${ids}-community`} className={label}>
            {t('solar.form.community')}
          </label>
          {/* Remounted with the list: Radix shows the value only when its item exists. */}
          <Select
            key={options.data ? 'ready' : 'loading'}
            value={input?.community}
            onValueChange={(community) => community !== '' && edit({ community })}
          >
            <SelectTrigger id={`${ids}-community`} className="h-12 rounded-xl border-plume/15 bg-white text-[1.0625rem] font-medium">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {(options.data?.communities ?? []).map((community) => (
                <SelectItem key={community} value={community}>
                  {community}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        <fieldset className="space-y-2 sm:col-span-2">
          <legend className={label}>{t('solar.form.seller')}</legend>
          <div role="radiogroup" className="grid grid-cols-2 gap-1 rounded-xl bg-plume/[0.06] p-1">
            {[
              { company: false, text: t('solar.form.sellerPerson') },
              { company: true, text: t('solar.form.sellerCompany') },
            ].map(({ company, text }) => (
              <button
                key={String(company)}
                type="button"
                role="radio"
                aria-checked={input?.seller_company === company}
                onClick={() => edit({ seller_company: company })}
                className={cn(
                  'rounded-lg px-3 py-2.5 text-sm font-medium transition-colors duration-150',
                  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-or/50',
                  input?.seller_company === company ? 'bg-white text-plume shadow-sm' : 'text-plume/60 hover:text-plume',
                )}
              >
                {text}
              </button>
            ))}
          </div>
        </fieldset>

        <div className="space-y-2">
          <label htmlFor={`${ids}-price`} className={label}>
            {t('solar.form.price')}
          </label>
          <NumberField id={`${ids}-price`} value={input?.price ?? 0} onChange={(price) => edit({ price })} suffix="€" locale={locale} maxDigits={LIMITS.price} />
        </div>
        <div className="space-y-2">
          <label htmlFor={`${ids}-buildable`} className={label}>
            {t('solar.form.buildable')}
          </label>
          <NumberField
            id={`${ids}-buildable`}
            value={input?.buildable_m2 ?? 0}
            onChange={(buildable_m2) => edit({ buildable_m2 })}
            suffix="m²"
            locale={locale}
            maxDigits={LIMITS.buildable}
            decimals={2}
          />
        </div>
        <div className="space-y-2">
          <label htmlFor={`${ids}-notary`} className={label}>
            {t('solar.form.notary')}
          </label>
          {input && (
            <PercentField
              id={`${ids}-notary`}
              value={input.notary_rate}
              onChange={(notary_rate) => edit({ notary_rate })}
              locale={locale}
              hint={t('solar.form.notaryRange', { max: notaryMax })}
              max={bounds.notaryMax}
            />
          )}
        </div>
        <div className="space-y-2">
          <label htmlFor={`${ids}-dd`} className={label}>
            {t('solar.form.dueDiligence')}
          </label>
          <NumberField
            id={`${ids}-dd`}
            value={input?.due_diligence ?? 0}
            onChange={(due_diligence) => edit({ due_diligence })}
            suffix="€"
            locale={locale}
            maxDigits={bounds.dueDiligenceDigits}
          />
        </div>
      </div>

      {/* The three results: the night panel of the page, so they read first. */}
      <div aria-live="polite" className="theme-night mx-3 rounded-[1.125rem] bg-[linear-gradient(160deg,#16294A,#0B1A2E_60%,#070F1C)] p-5 text-creme-100 sm:mx-4 sm:p-6">
        <p className="text-[0.8125rem] font-medium text-creme-100/70">{t('solar.result.landCost')}</p>
        <p className={cn('mt-1 text-[clamp(2rem,1.5rem+2vw,2.75rem)] font-semibold tabular-nums tracking-tight transition-opacity duration-200', (calculation.isPending || waiting) && 'opacity-60')}>
          {result ? money(result.land_cost) : '—'}
        </p>
        {input !== null && !complete && (
          <p className="mt-1 text-sm text-creme-100/75">{sized ? t('solar.result.notaryWrong', { max: notaryMax }) : t('solar.result.missing')}</p>
        )}
        <div className="mt-4 grid gap-4 border-t border-creme-100/10 pt-4 sm:grid-cols-2">
          <div>
            <p className="text-[0.8125rem] text-creme-100/70">{t('solar.result.perM2')}</p>
            <p className="mt-0.5 text-lg font-semibold tabular-nums">
              {result ? (
                <>
                  {money(result.per_m2, 2)} <span className="text-sm font-normal text-creme-100/60">/ m²</span>
                </>
              ) : (
                '—'
              )}
            </p>
          </div>
          <div>
            <p className="text-[0.8125rem] text-creme-100/70">{t('solar.result.taxRate', { tax: appliedTax })}</p>
            <p className="mt-0.5 text-lg font-semibold tabular-nums">{result ? percent(result.tax_rate) : '—'}</p>
            {/* The package's notes are Spanish, whatever the page's language. */}
            {result && rateNote && (
              <p lang="es" dir="ltr" className="mt-1 text-xs leading-snug text-creme-100/65 rtl:text-end">
                {rateNote}
              </p>
            )}
          </div>
        </div>
        {result && <Breakdown result={result} money={(value) => money(value)} />}
        {complete && calculation.isError && !calculation.isPending && (
          <p role="alert" className="mt-4 text-sm text-creme-100/80">
            {t('solar.result.error')}
          </p>
        )}
      </div>

      {/* What the full template adds: named, not shown. */}
      <div className="p-5 sm:p-7">
        <p className="flex items-center gap-2 text-sm font-semibold">
          <Lock className="h-4 w-4 text-or-fonce" aria-hidden />
          {t('solar.locked.title')}
        </p>
        <ul className="mt-3 divide-y divide-plume/[0.07]">
          {[t('solar.locked.iva'), t('solar.locked.cashDay'), t('solar.locked.plusvalia'), t('solar.locked.excel')].map((item) => (
            <li key={item} className="flex items-center justify-between gap-4 py-2.5 text-sm text-plume/75">
              <span>{item}</span>
              <span aria-hidden className="h-2.5 w-20 shrink-0 rounded-full bg-plume/[0.08]" />
            </li>
          ))}
        </ul>
        <Link
          to={unlock.to}
          state={unlock.state}
          className="group mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-or px-5 py-3.5 text-[0.9375rem] font-semibold text-plume transition-[filter,transform] duration-150 hover:brightness-105 active:scale-[0.99]"
        >
          {unlock.label}
          <ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-0.5 rtl:-scale-x-100 rtl:group-hover:-translate-x-0.5" aria-hidden />
        </Link>
        {defaulted.length === 1 && (
          <p className="mt-4 text-xs leading-relaxed text-plume/55">{t('solar.defaultsNote', { plusvalia: money(defaulted[0].value) })}</p>
        )}
      </div>
    </div>
  )
}
