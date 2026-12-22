// What every page and dialog does when a request is slow or fails, read in the source: `npm test`.
import assert from 'node:assert/strict'
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { test } from 'node:test'

const SRC = new URL('../src/', import.meta.url).pathname

/** Every component, by its path under src/. */
const components = (() => {
  const files = []
  const walk = (dir) => {
    for (const name of readdirSync(dir)) {
      const path = join(dir, name)
      if (statSync(path).isDirectory()) walk(path)
      else if (name.endsWith('.tsx')) files.push([path.slice(SRC.length), readFileSync(path, 'utf8')])
    }
  }
  walk(SRC)
  return files
})()

/** The value of a JSX attribute, from its opening brace to the one that closes it. */
function attribute(source, from) {
  let depth = 0
  for (let i = from; i < source.length; i++) {
    if (source[i] === '{') depth++
    if (source[i] === '}' && --depth === 0) return source.slice(from, i + 1)
  }
  return source.slice(from)
}

test('an edit dialog stays open while its save is on its way, so its refusal is seen', () => {
  const handlers = components.flatMap(([file, source]) =>
    [...source.matchAll(/onOpenChange=\{/g)].map((match) => [file, attribute(source, match.index + 'onOpenChange='.length)]).filter(([, handler]) => handler.includes('requestClose(')),
  )
  assert.ok(handlers.length >= 13, `Only ${handlers.length} dialogs found: has the guard another name?`)
  for (const [file, handler] of handlers) assert.match(handler, /[pP]ending|\.busy/, `${file} closes during a save: ${handler}`)
})

test('what shows «loading» also says when it did not load', () => {
  // The sales page leaves its reviews out when they do not load: nothing is said that is not so.
  const silent = new Set(['components/reviews/ReviewsSection.tsx'])
  const queries = components.flatMap(([file, source]) => [...source.matchAll(/const \{([^}]*\bisLoading\b[^}]*)\} = use\w+/g)].map((match) => [file, match[1]]))
  assert.ok(queries.length > 15, `Only ${queries.length} queries found.`)
  for (const [file, taken] of queries) {
    if (silent.has(file)) continue
    assert.match(taken, /\bisError\b|\berror\b/, `${file} shows a load and not its failure: {${taken}}`)
  }
})

/** Every hook of src/api that reads something from the server. */
const readers = readdirSync(join(SRC, 'api')).flatMap((name) => {
  const source = readFileSync(join(SRC, 'api', name), 'utf8')
  const starts = [...source.matchAll(/export function (use\w+)/g)]
  return starts.filter((start, i) => source.slice(start.index, starts[i + 1]?.index).includes('return useQuery')).map((start) => start[1])
})

/**
 * What is left out without a word when it does not load: the page says nothing
 * that is not so, and works without it.
 */
const LEFT_OUT = {
  // Who is signed in: a protected page checks it before anything (ProtectedRoute); elsewhere the reader is a visitor.
  useUser: '*',
  // The owner's contact channels, and whether Nicolás IA is open: a button more, or none.
  useBusinessProfile: '*',
  usePublicAssistant: '*',
  // The 52 provinces in a picker: the choice waits, the one made is kept.
  useProvinces: '*',
  // Links: «Lección 4.2» in a text stays text, a module's 3D stays without its door.
  useWorldOverview: ['pages/PlayerPage.tsx'],
  useLearn: ['pages/World3DPage.tsx', 'pages/PartnersPage.tsx'],
  // A price on the button to Module 1, the course's name under a payment that failed, the companies at the foot of a 3D step.
  useCourse: ['pages/SolarCalculatorPage.tsx'],
  useOrder: ['pages/CheckoutFailurePage.tsx'],
  useLessonCompanies: ['components/world3d/hud/StepPanel.tsx'],
  // What is offered besides the page: nothing offered.
  useOffers: ['components/offers/OfferCard.tsx'],
  useExtra: ['components/extra/ExtraOffer.tsx'],
  // The tier's price on the sales page: the server's price is asked again at the checkout.
  useQuote: ['components/landing/s7/Programme.tsx'],
  // Said by another part of the same page: the list of orders, the module's introduction.
  useOrders: ['components/account/PaymentsSection.tsx'],
  useModuleContent: ['pages/PlayerPage.tsx'],
  // The seller's details in an order's invoice form: the server refuses the invoice and says why.
  useInvoicingSettings: ['pages/admin/InvoiceFormDialog.tsx'],
}

/** Whether a page looks at the failure of what it read: taken from the hook, on the variable, or on another made of it. */
function looksAtFailure(source, target) {
  if (target.startsWith('{')) return /\b(isError|error)\b/.test(target)
  const others = [...source.matchAll(new RegExp(`const (\\w+) = [^\\n]*\\b${target}\\b(?!\\.data)`, 'g'))].map((match) => match[1])
  return [target, ...others].some((name) => new RegExp(`\\b${name}\\.(isError|error)\\b`).test(source))
}

test('nothing a page reads is missing in silence: it says it did not load, or is listed here as left out', () => {
  assert.ok(readers.length > 50, `Only ${readers.length} hooks found.`)
  const missing = []
  for (const [file, source] of components) {
    for (const [, target, hook] of source.matchAll(/const (\w+|\{[^}]*\}) = (use\w+)(?:<[^>]*>)?\(/g)) {
      if (!readers.includes(hook) || LEFT_OUT[hook] === '*' || LEFT_OUT[hook]?.includes(file)) continue
      if (!looksAtFailure(source, target)) missing.push(`${file}: ${hook}`)
    }
  }
  assert.deepEqual(missing, [])

  // The list holds no place that has gone or reads something else now.
  for (const [hook, files] of Object.entries(LEFT_OUT)) {
    assert.ok(readers.includes(hook), `${hook} is not a hook that reads.`)
    for (const file of files === '*' ? [] : files) assert.ok(components.some(([name, source]) => name === file && source.includes(`${hook}(`)), `${file} does not use ${hook}.`)
  }
})
