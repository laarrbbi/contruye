# Construye Academy Constitution

The rules below are not preferences. Each one exists because breaking it either misleads a buyer,
destroys a record someone is legally required to keep, or gives away something that was paid for.
They were learned from real defects in the codebase this platform was adapted from (Ebni Academy,
the Algerian edition) — several of which shipped before being caught. Construye Academy is the same
platform, adapted for Spain.

Anything not covered here is an ordinary engineering decision. Make it and move on.

## Core Principles

### I. Nothing on a public surface may be invented (NON-NEGOTIABLE)

Every figure, photograph, contact, review and counter shown to a visitor must trace to something
the instructor actually supplied or the database actually holds.

- Partner slots render the partners attached to that module, or a placeholder. **Never a plausible
  name, phone or address.** A fabricated notary is a person a student may actually call.
- Review counts, student counts and ratings come from approved rows. `rating` stays `null` until a
  real review lands — never a placeholder score.
- No countdown that resets, no "12 people are viewing this", no testimonial that was not written.
- No track record, biography, project photo or figure about the instructor appears until the
  instructor supplies it. The Spanish edition launched without one, on purpose: the sales page
  describes the course, not a career we cannot attribute.
- Project imagery is the instructor's own work. If provenance cannot be established, the image does
  not ship — and neither does a number describing a project we cannot attribute. The drawings on
  the page (`BlueprintBackdrop`) are illustrations, not projects.

A claim that cannot be verified is removed, not softened.

**Amendment (2026-10-09, owner's decision, inherited from Ebni).** The sales page presents the
complete payment offer planned for launch — bank card (Stripe), bank transfer and Bizum — before
every gateway is configured, because the gateways are added just before launch. The checkout still
offers only the methods that can take money, and the Course structured data offers a price only
while at least one of them can.

### II. The course content is the instructor's, not ours

The course is the instructor's package, version 4.1, kept unchanged in `curso/`: the module texts,
the quizzes and the exam, the province directory, the tax tables and the financial templates. Its
sequence of phases follows Nicolás Cabañas Yuste's «Fases para el desarrollo de una promoción de
viviendas».

- **Texts are integrated as written.** The seeders cut the files at their headings and store every
  piece as is, Markdown included; `CourseContentTest` rebuilds each module file from the database
  and compares it line by line. The only change of form: module titles in sentence case, as the
  instructor's own summary page writes them.
- **Never reword a legal figure.** Rates, deadlines, thresholds and every law and decree number
  are quoted, not paraphrased. A text that needs correcting is corrected in the package, by the
  instructor, and re-imported.
- **The financial templates are used as delivered: no formula, value or label is changed**, not
  in the corrected `PLANTILLA_LIBRE`, not in the five small templates, not in their exports, not in
  their engine. The platform writes only the input cells each template's own dictionary lists, and
  reads results. The one exception the package itself defines is the «Parámetros legales» sheet:
  its values are set by the admin, through the engine's `setParametros`, never by a user and never
  stored in a user's project. `npm test` in `curso/2_plantilla_financiera/motor` must keep passing.
- **Amendment (2026-11-09, package 4.1).** The package delivers the professional's template
  corrected cell by cell (`CAMBIOS.md`) with the taxes of 2002 moved to «Parámetros legales». The
  corrections are the package's, pending the professional's review: until he authorises it, the
  template is not sold (the admin switch ships off).
- **Amendment (2026-11-12, owner's decision).** Besides «Parámetros legales», the admin keeps two
  kinds of reference values up to date (`financials/valores_de_referencia.json`,
  `ReferenceValues`, `/admin/templates`). (1) The fixed values of the professional template that
  the package itself calls 2002 values to update (ESPECIFICACION_TECNICA.md §7): the OCT tariff,
  the ten-year insurance rates and surcharges, the guarantee costs, the fee tables and
  coefficients. 193 cells, each a plain number in the package, never a formula and never an
  input. Our wrapper (`financials/`) writes them before each calculation and restores the
  package's value after; `curso/` is not touched and its 39 checks still pass. (2) The value an
  input is presented with (loan rates, fees, ICIO…), which the student can still change. Every
  change keeps the package's value beside it and a history; the package's value is one click
  away. What sits inside a formula (notary and registry fees, fixed fees and costs, the peseta tranche
  limits) is not editable: it comes with a new package from the professional.
- **Amendment (2026-11-20, owner's decision, package 5.1).** The instructor sent corrections as
  messages and three Word documents instead of a package. At the owner's request they are applied in
  `curso/` by us, with the owner's own wording notes: only what the notes name, the documents'
  words as written (typos and the reader's person aside), every change, its place and its source in
  `curso/1_contenido/CAMBIOS.md`, with what is left for the instructor to confirm. A correction
  that contradicts a quiz's key moves the key with it (the pre-sales answer); one that touches
  passages the notes do not name is listed there, not spread. The instructor's next package starts
  from these files.
- **Amendment (2026-12-14, owner's decision).** Each value of the six included calculators
  (Plantilla 1 to 5 and the professional's «números gordos») has a «?» beside its name: what the
  value is, told to someone who has never built anything, and Nicolás's own figure for it with
  the lesson that tells it (`TemplateHelp`, `lang/*/template_help.php`, web `CellHelp`). The
  words are ours, written at the owner's request, and stand beside the template's label, never in
  its place: no label, formula or value of a template changes, and the Excel a student downloads
  carries none of them. An explanation states no rate and no amount of its own (a legal figure is
  the template's «Parámetros legales» or the lesson's); an example quotes only cells of Nicolás's
  run of the template and figures its lesson gives, each one checked against the lesson's text
  (`TemplateHelpTest`). In the other languages they are our translation, a draft like every
  translation here, with the Spanish figures, acronyms and sheet words kept; where a language
  does not yet explain every value of a template the card shows the Spanish and says so. They
  travel with the template, behind its module's gate (principle III): the public sample of
  Plantilla 1 carries none.
- **Amendment (2026-12-14, the same decision: the professional template).** The «?» also stands
  beside each input of the professional template (Financials, the extra) and each row of its cost
  summary, under the same rules: words of ours beside the template's label, no rate and no amount
  of their own, nothing of them in the Excel. That template has no Nicolás, so its examples are
  the package's own. An input's is the value the 24-home example gives its cell
  (`pruebas/escenario_24_viviendas.json`, the one the page loads), written as the form shows it,
  or, where that example leaves the cell alone, the template's value as the student sees it. A
  row of the summary is read with the professional's real example as Lesson F.3 tells it, every
  figure checked against the lesson's text. The notes the professional left on the cells of his
  feasibility guide that say how he sets a date or a term go with the «?» word for word, in his
  Spanish on a page of any language, on the cells he wrote them on (`TemplateHelpTest` reads
  them in the workbook). All of it is served with the template's inputs, behind the extra's gate.
- Passages marked "pendiente de validar / verificar / confirmar" (or "por validar…") keep an
  admin-only A VALIDAR badge and appear in `content-review.md`. **They are never deleted to tidy
  the text.** The delivered text has none.
- Marketing copy (`landing.*`) is ours to sharpen. Course content is not. When asked to make the
  writing punchier, that request applies to the sales page only.

### III. What was paid for stays behind the paywall

A module the student does not own must not leak through any surface.

- Lesson text, key points, content blocks, attachments, partner contacts and checklist items are
  withheld from non-owners. A locked module exposes titles, durations and **counts** only.
- A free preview makes one lesson playable. It does not unlock that module's attachments,
  partner contacts or written content.
- A module's quiz is its owners'; the final exam, the whole Anexo A and the course PDF are for
  full access; a small template is its module's owners'; the professional template and its files
  are for the buyers of the extra (the Financials module), which no plan and no full access
  includes. **Answers
  never leave the server before an attempt is submitted**, and the exam's answer key never does.
- **Amendment (2026-11-12, owner's decision, widened the same day).** Plantilla 1 · Compra del
  solar has a public sample on the sales page and on `/calculadora-precio-solar`, to show what the
  course's tools do: six of its seven inputs (community, price, who sells, buildable floor area,
  notary and registry share, due diligence; the plusvalía stays at the template's default) and
  its results but two (cost of the plot without VAT, land cost per m² of floor area, the ITP or
  AJD rate and amount, notary and registry), run by the package's engine with the legal
  parameters in force (`SolarTeaser`). The plusvalía, the VAT line, the money needed on the day
  and the Excel stay with the owners of Module 1; the sample names them, locked, and never sends
  their values (`SolarCalculatorTest`). The rates of every community it lists are the legal
  parameters the admin keeps, with their review date.
- Every new endpoint that reads course material states which of the two gates it uses —
  ownership, or ownership-or-preview — and has a test asserting the withholding half, not just
  the 403.

### IV. A financial record is immutable and self-explanatory

Orders, enrollments and invoices are the record of money that changed hands.

- **A catalogue edit must never destroy a payment record.** Courses, users and sold modules cannot
  be deleted while orders reference them; the database enforces it and the API explains it.
- An issued invoice is a snapshot. Corrections recompute from the **stored lines**, never from the
  live catalogue. Its number and date never change, and every correction keeps the previous values.
- An order carries the full breakdown that produced its price. Provenance must not depend on a
  coupon or campaign row that may later be edited or deleted.
- Numbering is gap-free per fiscal year, and the year is the **Madrid** calendar year
  (`app.business_timezone`).
- An invoice carries what the Reglamento de facturación (RD 1619/2012) requires: number and series,
  date, the issuer's name, NIF and address, the buyer's name and address (and NIF, which the
  admin fills in when the buyer is a business or asks for a full invoice), the taxable base, the
  VAT rate and amount. The issuer block refuses to issue until those are filled. Electronic invoicing
  requirements (VeriFactu) are the owner's to settle with an adviser before they apply.

### V. Secrets fail closed

A missing secret disables a capability. It never weakens a check.

- A blank webhook secret makes HMAC verification accept anything, because an empty key is one
  anyone can compute. Every signature check refuses a blank secret outright.
- `php artisan app:check-secrets --strict` gates a deploy. A blank value is a failure, not a default.
- Webhooks verify the signature, the amount, the currency, and that the gateway signing the event
  is the one the order was placed with.
- Logs record what traces a payment. They never record the buyer's name, e-mail or card metadata.

### VI. Demo data announces itself

Every seeded entity a human could mistake for real is prefixed `[DEMO]`. The showcase seeder is
opt-in and never wired into the default seed. Credentials stay placeholders until the explicit
final step of the project.

## Language

Spanish is the authored locale, served at the root URLs. English, French, Arabic, Russian and
Ukrainian are translations, under `/en`, `/fr`, `/ar`, `/ru` and `/uk`; the interface ships in all
six. Arabic is right to left.

- Course **material** has a column per locale (`title_es`, `title_ru`…). An empty column falls back
  to Spanish — a reader sees the authored text, never a blank — and the page says the text is
  still in Spanish.
- Course translations live in `traducciones/<locale>/`, beside the package, never inside `curso/`.
  They are checked against the Spanish before they are loaded: every number, law and article
  reference and acronym kept, the same sections, table rows and checklist items, the same right
  answers. **A legal figure is quoted, never reworded, in any language.**
- `config/locales.php` is the single source of truth for which locales exist and which are right
  to left. Middleware and validation read it; nothing hardcodes a locale list.
- Layout keeps logical properties (start/end), never physical left/right; text whose language
  differs from the page's carries its own `lang` and `dir`.
- Machine translation is a draft. Any locale not yet reviewed by a human is stated as such to the
  owner (traducciones/README.md) and to the reader (a line above every translated course text:
  the instructor's Spanish is the reference), not presented as finished.

## Quality Gates

A change is done when all of these hold — not when the code works.

1. `docker compose exec -T php php artisan test --parallel --processes=4` is green.
2. A new guard has a test that **fails when the guard is removed.** Write it, break the production
   code, watch it go red, restore. A test that passes with the body deleted is worse than none.
3. `docker compose exec -T php ./vendor/bin/pint` leaves no diff.
4. `npm run build` compiles and `npx eslint src` reports no errors.
5. `composer audit` reports no advisories.
6. Shared test fixtures live in `tests/Pest.php`. A helper declared inside a test file is invisible
   to the other parallel workers.
7. Anything observable in the browser was actually looked at. If it could not be verified, the
   report says so plainly instead of implying it was.

## Governance

This constitution supersedes habit and convenience. It does not supersede the owner: when they
decide differently, the decision is theirs, and the amendment is recorded here with its reason.

Amending it means changing this file in the same commit as the behaviour it permits, so the rule
and the code never disagree. A principle that is inconvenient is still in force; a principle that
turns out to be wrong is amended, not quietly ignored.

The four pipeline reports and the behavior inventory in `reports/` are the evidence behind these
rules. They were written about Ebni Academy, before the Spanish adaptation: their file paths and
behaviours still match, their Algerian specifics (dinars, Chargily, CCP, wilayas, French and
Arabic) do not. Read them before arguing with one.

**Version**: 2.5.0 (Spanish edition, course package 5.1) | **Ratified**: 2026-09-26 | **Last Amended**: 2026-12-14
