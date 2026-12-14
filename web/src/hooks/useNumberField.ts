import { useLayoutEffect, useRef, useState } from 'react'
import { formatInputNumber, numberToInput, parseLocaleNumber } from '@/lib/sheet'

/**
 * A figure's field, edited the way Excel edits a cell. While it has the
 * cursor it holds what is typed; once left it shows what was understood,
 * grouped («1.250.000»), and keeps that number in its plain form
 * («1250000»), so «800.000» stays eight hundred thousand whatever is typed
 * after it. A field that holds something else (`enabled` false: a name) is
 * left as it is.
 *
 * `grouped`: whether the cell's figures group thousands (amounts do; a
 * percentage or a ratio does not), which decides how one point is read and
 * whether the figure is shown grouped.
 */
export function useNumberField({
  value,
  grouped,
  enabled = true,
  onChange,
}: {
  value: string
  grouped: boolean
  enabled?: boolean
  onChange: (value: string) => void
}) {
  const ref = useRef<HTMLInputElement>(null)
  const [focused, setFocused] = useState(false)
  const parsed = enabled ? parseLocaleNumber(value, { grouped }) : null

  // Entering the field changes what it shows («1.250.000» becomes «1250000»),
  // and a field whose text changes loses its selection. The figure is
  // selected on the way in (Tab, a click, a tap), as a cell is: typing
  // replaces it instead of being added to it («500000800.000»), and a second
  // click puts the cursor where it lands, to correct one digit.
  useLayoutEffect(() => {
    if (enabled && focused) ref.current?.select()
  }, [enabled, focused])

  return {
    ref,
    focused,
    /** The number read from the field, or null (empty, or not a number). */
    parsed,
    shown: !enabled || focused || parsed === null ? value : formatInputNumber(parsed, grouped),
    onFocus: () => setFocused(true),
    onBlur: () => {
      setFocused(false)
      if (parsed !== null && numberToInput(parsed) !== value) onChange(numberToInput(parsed))
    },
  }
}
