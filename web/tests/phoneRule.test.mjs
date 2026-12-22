// The sign-up form's phone rule is the API's, written twice: `npm test`.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

test('the sign-up form cleans and checks a phone number exactly as the server does', () => {
  const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')
  const form = read('../src/pages/auth/RegisterForm.tsx')
  const api = read('../../api/app/Http/Requests/Auth/RegisterRequest.php')

  // The accepted numbers: one pattern, written twice.
  assert.equal(form.match(/const PHONE_PATTERN = \/(.+)\/\n/)[1], api.match(/const PHONE_PATTERN = '\/(.+)\/D';/)[1])

  // The characters taken out first: PHP writes them \x{A0}, JavaScript \u00A0, so what each set matches is compared.
  const inForm = new RegExp(form.match(/\.replace\(\/(\[\\t.+\])\/g, ''\)/)[1])
  const inApi = new RegExp(api.match(/'\/(\[\\t.+\])\/u'/)[1].replace(/\\x\{([0-9A-F]+)\}/g, (_, hex) => `\\u${hex.padStart(4, '0')}`))
  const differ = []
  for (let code = 0; code <= 0xffff; code++) {
    const char = String.fromCharCode(code)
    if (inForm.test(char) !== inApi.test(char)) differ.push(`U+${code.toString(16).padStart(4, '0')}`)
  }
  assert.deepEqual(differ, [])
  assert.ok(inForm.test(' ') && inForm.test('\u200e') && !inForm.test('6') && !inForm.test('+'))
})
