// How the calculators read and show a number: `npm test` (Node's own runner,
// no dependency; Node 22 reads the TypeScript source as it is).
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { fieldShown, formatCellValue, formatGroupsThousands, formatInputNumber, latinDigits, numberToInput, parseLocaleNumber, valueOnLeave } from '../src/lib/sheet.ts'

const amount = (text) => parseLocaleNumber(text)
const small = (text) => parseLocaleNumber(text, { grouped: false })

test('reads an amount as it is written in Spain', () => {
  assert.equal(amount('500000'), 500000)
  assert.equal(amount('1.250.000'), 1250000)
  assert.equal(amount('1.250.000,50'), 1250000.5)
  assert.equal(amount('1250000,5'), 1250000.5)
  assert.equal(amount('1 250 000'), 1250000)
  assert.equal(amount('1\u00a0250\u00a0000,5'), 1250000.5)
  assert.equal(amount('0,5'), 0.5)
  assert.equal(amount(',5'), 0.5)
  assert.equal(amount('12,'), 12)
  assert.equal(amount('-3000'), -3000)
  assert.equal(amount('\u22123.000'), -3000)
  assert.equal(amount('500.000 €'), 500000)
})

// The defect this file is for: «800.000» was 800, and «1.250.000» was "not a number".
test('one point before three digits is a thousands point in a cell of amounts', () => {
  assert.equal(amount('800.000'), 800000)
  assert.equal(amount('1.250'), 1250)
  assert.equal(amount('999.999'), 999999)
})

test('a point that groups nothing is a decimal sign', () => {
  assert.equal(amount('1586.49'), 1586.49)
  assert.equal(amount('1.5'), 1.5)
  assert.equal(amount('0.500'), 0.5)
  assert.equal(amount('1250000.5'), 1250000.5)
  assert.equal(amount('12.2500'), 12.25)
})

test('in a cell of small figures a lone point is always the decimal sign', () => {
  assert.equal(small('4.125'), 4.125)
  assert.equal(small('1.500'), 1.5)
  assert.equal(small('7,5'), 7.5)
  assert.equal(small('0.5'), 0.5)
  assert.equal(small('150'), 150)
  assert.equal(small('5%'), 5)
  // Two points can only be thousands, there as anywhere.
  assert.equal(small('1.250.000'), 1250000)
})

test('reads the English way only where it cannot be mistaken', () => {
  assert.equal(amount('1,250,000'), 1250000)
  assert.equal(amount('1,250,000.50'), 1250000.5)
  // One comma is the Spanish decimal sign.
  assert.equal(amount('1,250'), 1.25)
  assert.equal(amount('1,250.50'), null)
})

// The page is offered in Arabic: a phone set to it can type its own digits.
test('reads the digits of an Arabic or a Persian keyboard', () => {
  assert.equal(latinDigits('\u0661\u0662\u0665\u0660'), '1250')
  assert.equal(latinDigits('\u06f1\u06f2\u06f5\u06f0'), '1250')
  assert.equal(latinDigits('1.250,5 m²'), '1.250,5 m²')
  assert.equal(amount('\u0665\u0660\u0660\u0660\u0660\u0660'), 500000)
  // «١٬٢٥٠٬٠٠٠٫٥»: their thousands sign and their decimal sign.
  assert.equal(amount('\u0661\u066c\u0662\u0665\u0660\u066c\u0660\u0660\u0660\u066b\u0665'), 1250000.5)
  assert.equal(amount('\u0668\u0660\u0660.\u0660\u0660\u0660'), 800000)
  assert.equal(small('\u0661\u066b\u0665'), 1.5)
  assert.equal(small('\u0665\u066a'), 5)
  assert.equal(amount('\u06f1\u06f2\u06f5\u06f0'), 1250)
})

test('says so when it is not a number, instead of guessing', () => {
  for (const text of ['', '   ', 'abc', '1.25.0', '1.250.00', '1.2.3', '1,2,3', '12,5,', '1e5', '0x10', '--5', '5-', '.', ',', '-', '€', '1.250,5.5', '12..5', 'Infinity', 'NaN']) {
    assert.equal(amount(text), null, `«${text}»`)
    assert.equal(small(text), null, `«${text}» (small figures)`)
  }
})

test('a field holds a plain number while it is edited, and reads it back the same', () => {
  assert.equal(numberToInput(1250000.5), '1250000,5')
  assert.equal(numberToInput(800000), '800000')
  assert.equal(numberToInput(0.0000001), '0,0000001')
  assert.equal(numberToInput(1e21), '1000000000000000000000')
  assert.equal(numberToInput(-3000), '-3000')
  assert.equal(numberToInput(1586.49), '1586,49')
  for (const value of [0, 0.5, 1.5, 7.5, 800, 800000, 1250, 1250000.5, 1586.49, -3000, 0.0375, 123456789.12, 1e12]) {
    assert.equal(parseLocaleNumber(numberToInput(value)), value, `${value} as an amount`)
    assert.equal(parseLocaleNumber(numberToInput(value), { grouped: false }), value, `${value} as a small figure`)
  }
})

test('a field shows what was understood once it is left', () => {
  assert.equal(formatInputNumber(1250000.5), '1.250.000,5')
  assert.equal(formatInputNumber(800000), '800.000')
  // Four digits are grouped too: «2000» beside «500.000» reads as another kind of figure.
  assert.equal(formatInputNumber(2000), '2.000')
  assert.equal(formatInputNumber(1.5, false), '1,5')
  assert.equal(formatInputNumber(1500, false), '1500')
  assert.equal(formatInputNumber(0), '0')
})

test('knows from a cell\'s format whether its figures are grouped', () => {
  assert.equal(formatGroupsThousands('#,##0.00 €'), true)
  assert.equal(formatGroupsThousands('#,##0'), true)
  assert.equal(formatGroupsThousands('#,##0.00\\ "m²t"'), true)
  assert.equal(formatGroupsThousands('0.00'), false)
  assert.equal(formatGroupsThousands('0.0000" m²t/m²s"'), false)
  assert.equal(formatGroupsThousands('0.00%'), false)
  assert.equal(formatGroupsThousands(undefined), true)
})

test('shows a result as its cell formats it', () => {
  assert.equal(formatCellValue(512500, '#,##0.00 €'), '512.500,00 €')
  assert.equal(formatCellValue(7000, '#,##0.00 €'), '7.000,00 €')
  assert.equal(formatCellValue(0.014, '0.00%'), '1,40 %')
  assert.equal(formatCellValue(1586.49, '#,##0.00\\ "m²t"', 'es-ES', { units: true }), '1.586,49 m²t')
  assert.equal(formatCellValue('SÍ', undefined), 'SÍ')
})

test('a figure left in its field is kept as the number understood, so «800.000» stays eight hundred thousand', () => {
  assert.equal(valueOnLeave('800.000', true), '800000')
  assert.equal(valueOnLeave('1.250.000,50', true), '1250000,5')
  assert.equal(valueOnLeave('4.125', false), '4,125')
  assert.equal(valueOnLeave('١٢٥٠', true), '1250')
  // Already plain, or not a number: left as typed.
  assert.equal(valueOnLeave('1250000,5', true), null)
  assert.equal(valueOnLeave('1.25.0', true), null)
  assert.equal(valueOnLeave('', true), null)
})

test('a figure\'s field shows what is typed while it has the cursor, and what was understood once left', () => {
  assert.equal(fieldShown('800000', true, true), '800000')
  assert.equal(fieldShown('800000', true, false), '800.000')
  assert.equal(fieldShown('1,5', false, false), '1,5')
  assert.equal(fieldShown('abc', true, false), 'abc')
})
