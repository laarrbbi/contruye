# Construye Academy

Online course platform for CONSTRUYE, a Spanish real-estate development (promoción inmobiliaria)
course: 12 modules, one per phase of a housing development from the site to after-sales, plus
Financials, quizzes, a final exam and a directory of the 52 provinces. Laravel 12 API + React 18
SPA + a small Node.js service for the financial templates. Spanish (authored), English, French,
Arabic (right to left), Russian and Ukrainian.

It is the Ebni Academy platform (the Algerian edition, in the sibling `ebni` repository) adapted
for Spain: content, language, euros, Stripe / bank transfer / Bizum, the 52 provinces and Spanish
invoices. The functionality is the same; keep it that way unless asked.

## Read this first

**`.specify/memory/constitution.md`** — the rules that are not negotiable: nothing invented on a
public surface, course content is the instructor's, paid content stays behind the paywall,
financial records are immutable, secrets fail closed. Each one exists because of a real defect.
Read it before changing anything that a buyer, a student or a tax inspector would see.

`reports/` holds the evidence behind those rules: a behavior inventory of 128 IDs and four review
reports (code & schema, tests, performance, security) plus a motion audit. `06-go-live-pass.md`
says what has been closed since, and what is left for the owner. They were written about Ebni,
before the Spanish adaptation: the paths and behaviours still match, the Algerian specifics do not.

**`curso/`** is the instructor's package, version 5.1 (v5 as delivered plus his corrections of 19/11/2026; start with
`curso/LEEME.md`). Its texts are integrated as written and its financial templates are used as
delivered: no formula, value or label changes, ever; only the «Parámetros legales» sheet is set,
by the admin. Never edit anything under `curso/`; a correction comes as a new package from the
instructor (copied whole into `curso/`, then the curriculum, checklist, province guide and
translation seeders, in that order, which bring an installed course up to it in place; the legal
parameters follow it by themselves, at the deploy). The one
exception so far is package 5.1: the instructor's corrections of 19/11/2026 came as messages and
Word documents, and at the owner's request we applied them, with the owner's wording notes, in
`curso/1_contenido/` (each change, its source and what is left to confirm:
`curso/1_contenido/CAMBIOS.md`; constitution II, amendment 2026-11-20). A module or lesson cannot
be added by a package alone: CurriculumV2Seeder writes nothing when the package's structure is not
the installed course's (it says what differs); that change needs a migration that keeps progress.
So new text goes inside an existing lesson. No seeder deletes, and each writes all or nothing.
Templates the instructor sends outside a package go, unchanged, in **`materiales/`** (its
`LEEME.md` lists each file, where it is offered and its checksum); `CourseFiles` serves them to the
owners of their module (that module's «Plantilla» page) or, for the extra's material, to its buyers.
It holds one now: the instructor's Word index of the Libro del Edificio (Module 9, key `libro-edificio`,
also offered under Lesson 9.4); the three that came loose on 11/11/2026 are in package v5.

## Running it

Everything PHP goes through Docker. There is no local PHP. From a fresh clone, `make setup` does the
first run (settings, containers, `composer install`, the app key, the demo database, `npm install`);
`.github/workflows/setup.yml` runs those steps every week. Then:

```bash
docker compose up -d
docker compose exec -T php php artisan migrate --seed
docker compose exec -T php php artisan db:seed --class=DemoShowcaseSeeder   # opt-in demo data
npm --prefix web run dev
```

The default seed is dev-only: demo logins with the password `password`, invented paid orders,
public coupon codes. It refuses to run in production; a live database is filled with
`php artisan app:install` (the 52 provinces, the curriculum, one real admin).

| Task | Command |
|---|---|
| Tests | `docker compose exec -T php php artisan test --parallel --processes=4` |
| Format PHP | `docker compose exec -T php ./vendor/bin/pint` |
| Dependency audit | `docker compose exec -T php composer audit` |
| Secrets gate (before deploy) | `docker compose exec -T php php artisan app:check-secrets --strict` |
| Course translations: check / load | `docker compose exec -T php php artisan app:check-translations` · `… db:seed --class=CourseTranslationSeeder` |
| Deploy / backups | `deploy/README.md` — `deploy/deploy.sh`, `deploy/backup.sh`, `deploy/restore-drill.sh` |
| Benchmark | `docker compose exec -T php php artisan bench:endpoints` |
| Nicolás IA: search check (free) / evaluation rehearsed on a scratch database (real model, costs) | `docker compose exec -T php php artisan assistant:retrieval` · `deploy/assistant-rehearsal.sh` (needs `ANTHROPIC_API_KEY` in the environment; never take a key through chat) |
| Company directory: import | `docker compose exec -T php php artisan directory:import <file.xlsx>…` (Orbis export; see README «Directorio de empresas» on data rights) |
| Front-end build / lint / tests | `npm --prefix web run build` · `npm --prefix web run lint` · `npm --prefix web test` (Node's runner, no browser: the pages' rules, kept in `web/src/lib`, and what a page does when a request fails) |
| Financial templates (engine = Excel; service) | `npm --prefix curso/2_plantilla_financiera/motor test` (the package's 44 checks) · `npm --prefix financials test` |

Tests run against `mysql-test`. `--parallel` gives each worker its own database; the grant that
makes that work lives in `docker/mysql-test/`.

## Shape of the code

- `api/app/Services/` holds the rules worth isolating — `PricingService` (tiers, coupons,
  campaigns, "best price wins"), `InvoiceBuilder`, `SpanishNumberSpeller` (the amount in words on
  invoices), `PaymentMethods` and `StripeService`.
- `api/app/Http/Controllers/Api/Concerns/AuthorizesCourseAccess.php` is the access gate. Every
  route that serves course material goes through it.
- An order opens access only through `Order::markPaidAndEnroll` (Stripe once the session is paid,
  an admin's approval or grant) and closes it only through `Order::markRefunded` (a Stripe full
  refund or lost dispute, or the admin's «Registrar un reembolso»); an access another paid order
  of the buyer also paid for passes to that order. `ProcessPaymentEvent` lists the Stripe events.
- `web/src/i18n/` — `es.json` is authored; `en`, `fr`, `ar`, `ru` and `uk.json` are translations,
  each with its own plural forms (Russian/Ukrainian one/few/many, Arabic zero…many). Course
  *material* lives in the database with a column per locale (`_es`, `_ru`…) and falls back to
  Spanish, which the player says. The UI calls the unit "módulo", as the course text does; "fase"
  is the phase of a real promotion.
- `traducciones/` — our translations of the course, one folder per locale, files mirroring
  `curso/` section for section (`<!-- es -->` = not translated yet). `CourseTranslation` checks each
  piece against the Spanish (every figure, law number and acronym kept) and
  `CourseTranslationSeeder` loads them, at every deploy: the admin shows those languages of the
  instructor's course read-only, and a correction goes in the file. Drafts until a human reviews
  them: see its README.
- `api/app/Support/Course/CourseSource.php` reads `curso/` and cuts each module file at its
  headings (overview sections, lessons, checklist, closing sections) without changing a word;
  `CurriculumV2Seeder`, `ChecklistSeeder` and `ProvinceGuideSeeder` store the pieces, and
  `tests/Feature/CourseContentTest.php` rebuilds every file from the database to prove it.
- The sales page (`web/src/pages/SalesPage.tsx`, sections in `web/src/components/landing/s1`…`s9`)
  and the sign-in screens (`web/src/pages/auth/`) are Hani Oulhadj's design for Ebni, kept as is
  and filled with CONSTRUYE's copy (`landing.*` keys). Every picture on it is a licensed
  illustration, none an instructor's project: sources, licences and scripts in
  `docs/credits-photos.md`.
- Course text is Markdown, rendered on the server by `App\Support\Markdown` (raw HTML stripped).
- Modules have a `kind`: `phase` (numbered "Módulo N") or `financials`. Course-level texts are
  `CourseDocument`s (introduction, resources, annexes); Anexo A is one `ProvinceGuide` per province.
- A module is its number in the package (`modules.number`: 1–12, 13 for Financials,
  `Module::FINANCIALS_NUMBER`) and a lesson its «1.3» (`lessons.number`); `order` is only where it
  is shown. Every gate, template, 3D script, the assistant's index and the seeders find them by
  number, never by position (`PackageStructureTest`). The package's structure is the instructor's:
  the admin cannot move, delete or add its modules or lessons, nor change the course's slug (the
  seeders find the course by it). A course the admin builds keeps the builder, but a module sold or
  learned in, or a lesson with progress, is not deleted.
- The company directory (`Company`, `config/directory.php`) maps each company's CNAE code to a kind
  and each kind to the modules it serves. `CompanyDirectoryController` serves it behind the module
  gate; `/admin/companies` decides which companies students see. The data is never committed.
- The three offers (`Offer`, `OfferService`, `/admin/offers`): after the purchase (24–48 h), at the
  first milestone, at the end. A student's moment is stored once with its real time
  (`user_offers`), so a deadline never moves; `offers:send` (scheduler, every 10 min) e-mails them.
  The slots ship empty and off: nothing is offered until the owner writes it. Opening an e-mail's
  link changes nothing, since mail scanners open every link: the unsubscribe link asks, and only its
  button (or the mail client's one-click POST) opts out; the offer's link counts the click from its
  page's script (`/api/offers/click.js`), then goes on to the offer.
- Every law the course names links to its official text (`config/legal.php`, `Support/Legal`):
  added when the Markdown is rendered, never written into the text. A new law in a new package
  needs its entry (`LegalLinksTest` fails until it has one); `docs/fuentes-oficiales.md` says how
  each link was checked. Only official sites, https. The app's own copy that names a law (the FAQ)
  is linked in the browser from `web/src/content/legal-links.json`: `php artisan legal:export-web`.
- Quizzes and the final exam are graded in `QuizController`; answers never go out before a
  submission, the exam's key never does: its sheet comes back as a score only, a new attempt
  waits `curso.exam_retry_hours` (24) from the last start, and none once passed. A sheet sent
  again (its answer lost on the way, another tab) is refused with 409 carrying the grading on
  record (`gradedSheet`; the exam's, again, as a score only). The page keeps the student's letters
  on the device until the attempt is graded (`web/src/lib/quiz.ts`), and the exam's sheet, closed
  at 0:00, is sent again while the connection fails, within the server's grace.
- The course text never leaves in one response: `/learn` is the outline, each lesson's and
  module's text comes from `LearnContentController`, metered per student (`MeterCourseContent`,
  alias `content`, on every route that serves material) and marked with the reader's invisible
  fingerprint (`ContentFingerprint`, `php artisan content:trace`). The player column is a
  `ProtectedArea` (no select/copy/print, the reader's e-mail as a faint pattern). Two devices per
  account (`DeviceSessions`). All of it: `docs/proteccion-contenido.md`.
- The solar calculator (`SolarTeaser`, `SolarCalculatorController`, public): a sample of Plantilla 1
  (6 of 7 inputs, its results but the VAT line and the money on the day, which stay with Module 1;
  constitution III, amendment 2026-11-12) on its own page `/calculadora-precio-solar`, «Valorador de
  solares» in the menu, not on the sales page (the owner's call)
  (`SolarCalculatorPage`; server-rendered for search engines by `SeoPageController::solarCalculator`,
  with the ITP/AJD of every community, an FAQ and its structured data, in the sitemap). What it
  takes for the notary's rate and the due diligence is the reference values' `max`, sent to the
  page with its options (`limits`).
- The menu (`components/layout/Header.tsx`): a signed-in user's places (Mis cursos, Partners; Mi
  cuenta and Administración in the account menu) and, for everyone, the sections Valorador de
  solares, Noticias, Empleo, Obras, Nicolás IA («Pronto» until launched) and Data centers (tagged
  «Pronto»). Below 1280px they move into a
  menu (the account menu once signed in).
- Nicolás IA (`/nicolas-ia`, `AssistantPage`, «Pronto» in the menu until it opens;
  `app/Services/Assistant`, `config/assistant.php`, `docs/asistente-ia.md`): the course's AI
  assistant on the Claude API (official PHP SDK). A cascade of three models, the cheapest that can
  answer first: Haiku 5.5 (1 credit), Sonnet 5.5 (3), Opus 5.5 (5); the `Router` picks where a
  question enters (almost all at the small one), a model hands a question up with
  `consultar_al_experto`, the student pays only the model that answered, and each tier has its own
  budget of history, tool rounds and output (`assistant.models`). What a question costs and why:
  the doc's «Lo que cuesta una respuesta». RAG over the course index (`assistant:index`; never
  quizzes or the exam), BM25 (`Retriever`, `Tokenizer`, `Chunker`) filtered by the player's gate
  (`Scope`; a lesson's pieces by the lesson as it is now, `LessonAccess`); the index also holds the seven templates (`TemplateKnowledge`: cells, every formula,
  Nicolás's worked example from `config/assistant_examples.php`, whose figures
  `AssistantIndexTest` finds in the lessons) behind their module's gate, the professional template
  (inputs, results, the 24-home example) behind the extra's, the Anexo A offices of each province,
  which reach only that province's students, the glossary and each lesson's official websites.
  `assistant:retrieval` checks the search on `resources/assistant/retrieval.json` with no model
  (both deploys run it; `AssistantCourseSearchTest` runs it on the real course and checks the
  whole course is indexed in the six languages): a question the search answers badly becomes a
  case there. Tools with the student's rights only (search, a template's cells and its calculation
  for owned modules, legal parameters); a guard on both sides; monthly credits in an append-only
  ledger, never charged below zero; a frequent-question cache keyed by scope and version; a daily
  budget; one question at a time per student, within a deadline under the web server's limit
  (`assistant.deadline`: each call to the model gets at most the time left and is sent again only
  while there is time; the SDK enforces no timeout itself, `AnthropicLlm::transport` does); a trace for every
  question (`/admin/assistant`, with the cost and tokens of each route). Students get a version
  only when `ASSISTANT_ENABLED`, the key, and `assistant:eval` passed for it (the search check
  first, then every model of the cascade answering its own cases); a version is the prompt, the
  tools, the models and their budgets, the router, the search settings and the index. Admins can
  try it once the key is set. The key is sent only to the address the app names
  (`assistant.anthropic.base_url`), never to the machine's `ANTHROPIC_BASE_URL`. Tests use
  `Tests\Support\FakeLlm`, never the network.
- Aprendizaje 3D (`/learn/<slug>/mundo-3d`, `World3DPage`, `components/world3d/`,
  `config/course_world.php`, `CourseWorldController`, `docs/aprendizaje-3d.md`): a three.js town
  with the institutions the course sends the promoter to and, in the middle, the plot where the
  course's own example (B+5, 18 homes) is built module after module. A module's script (steps with
  the lesson's verbatim words, papers, taxes at the rates in force, checklist, place, what gets
  built) is served behind the module's gate and metered; the geometry is in the bundle. A step can
  also show, in the course's words, its «Dónde ir» row, the student's own office (Anexo A), the
  lesson's websites and «Errores típicos» (`where`, `offices`, `links`, `warning`; `CourseTables`
  reads the tables, and the modules are named by the introduction's «Las 12 fases»). The step lives
  in the address (`?paso=`) and this browser remembers each module's (`hud/memory.ts`), so the
  lesson and its video are left and come back to. The works are films (`kit.ts` `film`,
  `siteWorks.ts`, `siteFitout.ts`): a piece is built part after part, and a step can stop it where
  the lesson does (`site.facade.2@0.72`: the three layers up, no joinery yet), show itself in X-ray
  (`cutaway`) or with the second floor opened from above (`plan`). While something is built a
  subtitle names the stage and the operation, and a tap on a part names it, in the module's own
  words (`terms`, by module, served with the script; `terms.ts` has the keys); what the course does
  not name is drawn and left unnamed. `CourseWorldTest` checks every quote, name and term is the
  course's, every piece/place/term exists in the engine and no film is left half-way. A module can
  have a second script on other works of the town (`tracks`): «La obra del Banco» (`?obra=banco`,
  41 steps) is Module 6 again on the bank's tower (`bank*.ts`: diaphragm walls, two basements,
  piles and a raft, steel round a concrete core, a ventilated façade, a floor and the garage opened
  from above), the pilot for showing how a building is built. It is chosen in the module's card;
  the course's building stays the default and the page says the tower is an illustration (the
  course's example and figures are its own building's). A track is served by
  `…/modules/{module}/world/{track}` behind the module's gate and the meter; its steps name a view
  (`BANK_VIEWS`: a box the scene fits into the room the panels leave) and, for a plan, the floor to
  open (`level`). Modules 1 and 6 are scripted; the others have their end states (the «whole
  promotion» tour) and wait for theirs: their storyboard drafts, quotes checked against the course,
  are in `docs/aprendizaje-3d/`.
- Data centers (`/data-centers`, `DataCentersPage`, `SeoPageController::dataCenters`): the next
  course, announced and nothing more (no programme, price or date until there is one); a sign-up to
  the newsletter with the source `datacenters`, so the owner counts who is waiting for it.
- The news (`NewsPost`, `NewsController`, `/admin/news`): pieces the owner writes, Spanish required,
  the other languages optional (Spanish shows where one is missing), a date (shown from that day)
  and a picture on the local disk. `/noticias` and `/noticias/<slug>` are public pages, rendered
  for search engines with `NewsArticle` data and listed in the sitemap once a piece is out. The
  table ships empty: nothing is published that nobody wrote.
- Empleo and Obras are **Construye Fichaje**, a separate site with its own accounts and payments
  (github.com/laarrbbi/contruye_fichaje, Vercel project `construye-fichaje`): the menu links to its
  `/empleo` and `/obras` in a new tab (`lib/fichaje.ts`, `VITE_FICHAJE_URL`). Nothing of it runs here.
- Lesson videos: Bunny Stream on the real server (set per lesson in the admin; its player has its
  own speed and captions). Where Bunny is not configured (the Vercel preview, `VIDEO_FILES_BASE`) a
  video is a file: the build copies the package's films (`curso/4_videos`, as delivered: H.264 with
  AAC 48 kHz for iPhones, a cover .jpg and subtitles .vtt) into the site under names drawn for that
  deploy and lists them for the function (`deploy/vercel/films.mjs`, `VIDEO_FILES_NAMES`);
  `PlaybackController` hands a name out only behind the lesson's gate, so no film is at an address
  anyone can guess, and a name handed out stops working at the next deploy. `web/public` holds no
  lesson film (`LessonFilmsTest`). Played by `VideoPlayer` with a speed selector (0.75–2×) and a
  subtitles switch, both remembered on the device. Where the student is comes from the player
  (`hooks/useWatchPosition`, `lib/watchPosition.ts`; Bunny's embed through player.js): stored
  every 30 s while it plays, on pause, on leaving the page, 0 at the end, nothing while it stands
  still, and the lesson resumes there. `PreviewVideoSeeder` puts each film of the
  package's index (`videos.json`; Modules 1 and 2: 1.1–1.4 and 2.1–2.5) on the lesson its heading
  names; the lesson stores the film's name in the package (`CONSTRUYE_M1_L1.1`).
- The newsletter (`NewsletterSubscriber`, `NewsletterController`): double opt-in (the e-mail's link
  confirms on `/newsletter`, a click unsubscribes), the same answer whoever signs up, a honeypot;
  sections on the sales page (`landing/s8/Boletin`) and the calculator's page. `/admin/newsletter`
  lists them and exports the confirmed ones with each one's unsubscribe link, for the owner's
  mailing tool (nothing is sent from here but the confirmation).
- The account page (`/account/:section`, `AccountController`): details, invoice details (they
  pre-fill the owner's invoice form; `FiscalId` checks a NIF/NIE/CIF), invoices, orders and payment
  methods, password and devices, a JSON copy of the student's own data.
- `financials/` wraps the package's engine (`curso/2_plantilla_financiera/motor`) in an HTTP
  service: the professional template, the five small ones and the professional's «números gordos
  del solar» (no legal sheet: it gets no parameters). `App\Services\TemplateEngine` is the
  only caller; `FinancialsController` (the professional template, the extra) and
  `SmallTemplateController` (Plantilla 1–5, each in its module: 1, 2, 5, 7, 8, by number; the
  «números gordos», Module 1, by its id `numeros_gordos_solar`) check access first. The service
  checks every value before the engine sees it, and a student's text enters as text, never as a
  formula, a figure or a boolean (`calculadora.js` `comoEntrada`: one name used to break a template
  for everyone); an engine that fails is replaced before the answer, and `/salud` calculates with
  every template. A value the service refuses comes back as a 422 naming its cell (it answers
  `{error, campo, celda, hoja}`, `TemplateEngine::refused`); anything else, or no answer in time, is
  a 503 with `Retry-After`, logged with the template, the user and the calculation's id, which the
  service logs too (`X-Request-Id`).
  `TemplateCatalog` holds inputs to each template's dictionary (a date from 1 March 1900 to
  31 December 9999, Excel's); `XlsxFiller` writes a user's inputs and the parameters into a copy of
  the package's `.xlsx` for download, and refuses itself what a workbook cannot hold (a control
  character, a number that is not finite), never left to libxml's setting of the moment.
- A figure typed in a calculator is read as it is written in Spain (`web/src/lib/sheet.ts`
  `parseLocaleNumber`, `hooks/useNumberField`; cases in `web/tests/sheet.test.mjs`): a comma for
  decimals, points for thousands («1.250.000,50»); one lone point is thousands in a cell of amounts
  and the decimal sign in a percentage or a ratio (the cell's own number format says which). The
  field holds what is typed while it has the cursor and shows what was understood once left; what
  is not a number is said under the field and nothing is calculated with it. In the small templates
  an emptied figure is 0 and an emptied name is empty, in the sheet and in its Excel
  (`TemplateCatalog::inputs`, `XlsxFiller`), as in Excel; in the professional template an empty
  field keeps the template's value or formula, which the field shows. Results that are not those of
  the figures on screen (a cell that is not a number, a calculation that failed, data changed since
  «Calcular») are dimmed and the page says so. A calculation refused for coming too fast (429) is
  asked again when `Retry-After` says (exposed to the browser in `config/cors.php`). The digits of
  an Arabic keyboard («١٢٥٠») are read too. A template's sheet is Spanish and is laid out left to
  right in every language (`lang="es" dir="ltr"`, as the player does with a Spanish lesson); the
  page's own messages inside it keep the page's direction.
- The «?» beside each value of the six included calculators (`TemplateHelp`,
  `config/template_help.php`: cell → lesson; `lang/<locale>/template_help.php`; web `CellHelp`):
  what the value is, for someone who has never built anything, and Nicolás's figure for it. Ours,
  shown beside the template's label, never in its place (constitution II, amendment 2026-12-14).
  `what` carries no rate and no amount; `example` takes `{B5}` from Nicolás's run of the template
  (`config/assistant_examples.php`) and any other figure from its lesson: `TemplateHelpTest` checks
  each against the lesson's text, every value of every sheet for its «?», and every language
  against the Spanish (figures, acronyms, the sheet's own words). Served inside
  `SmallTemplateController::show` (`ayuda`), behind the module's gate; a language that lacks one
  text falls back to Spanish for that template, and the card says so. A row's «?» is keyed by its
  value cell (B5; C5 in the «números gordos»), a table column's by its heading cell (Plantilla 4:
  A4 to G4).
- The professional template has its «?» too (`TemplateHelp::professional`, served as `ayuda` by
  `FinancialsController::inputs`, behind the extra's gate): one beside each of its 275 inputs and
  each row of the cost summary. It has no Nicolás. An input is explained by one or more texts read
  in order (`template_help.professional.inputs`: sheet → cell → the lesson of its block, then the
  texts' keys; 98 texts for 275 cells) and its example is written by the code from the package's
  24-home example, the value as the form shows it («0,04 (4 %)», «01/10/2027»); a cell that example
  leaves alone tells the template's value as the student sees it (`ReferenceValues::presented`),
  its formula, or nothing (a text value is isolated, U+2066…U+2069, in a language written right to
  left: without it Arabic draws the last dot of «Cooperativa, s. Coop.» before its first letter).
  A summary row is keyed by the name the engine gives it (`resumenCoste`)
  and read with the professional's real example of Lesson F.3. `notes` are the professional's own,
  from the comments of his guide's cells, word for word and in Spanish. `TemplateHelpTest` holds
  all of it: every input and row, the figures against the lesson, the notes against the workbook,
  the six languages.
- Request limits: `throttle:20,1` on a route counts that route's requests only, per person
  (`App\Http\Middleware\ThrottlePerRoute`, the `throttle` alias). Laravel's own counts every such
  limit of a person on one counter: typing twenty figures in a template refused its Excel, reading
  the provinces six times refused the newsletter (`RequestLimitsTest`). Named limiters
  (`throttle:api`, the whole API at 120 a minute; `auth`, `checkout`, `assistant`) keep their own
  keys. The language is read before anything can refuse a request (`SetLocale`, first in the
  middleware priority), so a 429 or a 404 is worded in the reader's language (`ErrorMessageTest`).
  What Laravel words itself (a guest's 401, an unknown address, a method a route does not take,
  an expired form's 419, maintenance, a file over the server's limit, «Server Error») becomes a
  generic message in the reader's language (`App\Support\ErrorMessages`, the language read again
  for what is refused before `SetLocale`); the app's own messages pass untouched. The SPA retries a
  419 once with a new token, and a 401 shows the reader signed out: a protected page sends them to
  the sign-in page, which says the session ended, and back (`web/src/lib/session.ts`). A page whose
  data did not load says so with «Reintentar» (`components/LoadFailed`), and says the server's
  refusal instead when it is one (a 403 or 404, `lib/refusal.ts`), which trying again does not change:
  `web/tests/requests.test.mjs` fails for a page that reads something and shows nothing, or an empty
  list, when it does not come (what is left out is listed there, with the reason).
- The 7 templates included (package v5, `plantillas_pequenas/indice.json`): the 5 of CONSTRUYE and
  the professional's 2 in Module 1, on its «Plantilla» page under Plantilla 1: the «números gordos»
  (calculator and Excel) and the land management database (`base_datos_suelo.xlsx`, a download,
  `CourseFiles`). The extra adds the professional's feasibility guide
  (`Guia_Analisis_de_Viabilidad_corregida.xlsx`, served with the legal parameters in force written
  in) and, in its calculator, «Cargar el ejemplo de la guía del profesional»
  (`pruebas/escenario_guia_profesional.json` without D133 and D154). Every calculation of the
  professional template returns Datos de Partida E79, the calendar warning shown beside month zero
  (D79): «AVISO…» when a payment falls outside the 48 months of the cash flow.
- Under each lesson's text (`LessonResources` in the player, `config/lesson_resources.php`): first,
  when the lesson names a template of its module (`templates`: 1.1, 1.4, 2.3), that module's
  templates; then the websites the lesson names, each at its checked official address
  (`docs/enlaces-de-las-lecciones.md`; `mention` must be the lesson's own words,
  `LessonResourcesTest`), then the «empresas potenciales» it calls on (the owner's word for
  partners): the academy's own (`Partner` categories, `inmobiliaria` included) and the directory's
  companies of those kinds (`/lessons/{lesson}/companies`, the module's gate). Then the module's
  introduction (objective, where to go), below the lesson: the owner wants the lesson read first.
  After the module's last lesson, in the owner's order: its summary (a «## Resumen…» section, role
  `summary`), the checklist, then the laws and the province's institutions and companies together,
  labelled as reference material (`ModuleReference`), and the quiz last. Every part of the page is
  under one title, the form of the module summary's heading (`SectionTitle`; in a lesson's text its
  «### » titles, drawn the same: `.md-content.leccion h3`).
- «Lección 4.2», «Módulo 9» in a course text (any of the six languages) link to that place in the
  player (`Course\CourseReferenceLinker`, web `CourseReferencesProvider`); plain text where there is
  no outline, and never inside a short field such as a checklist step (`Markdown::inline`).
- Legal parameters (`LegalParameters`, tables `legal_parameters`, `legal_region_rates`,
  `legal_parameter_changes`): seeded from the package, edited in `/admin/templates` with a history
  (a review covers every value in force: one sent without some of them is refused), and sent with
  every calculation. A project never stores them. The engine reads the package's
  `parametros_legales.json` itself and refuses a code or a community it does not hold, so
  `LegalParametersSeeder` brings the tables up to the package at every deploy: the admin's values
  stay, a rate the package adds (or brings back) comes with its value and the review date becomes
  the package's, one it no longer has is retired (`retired_at`, left out of every query), never
  deleted; all or nothing.
- Reference values (`ReferenceValues`, `financials/valores_de_referencia.json`, tables
  `template_reference_values` and `_changes`): the 2002 tariffs of the professional template (OCT,
  ten-year insurance, guarantees, fee tables; 193 plain-value cells, the wrapper's whitelist) and
  the values 30 inputs are presented with, kept up to date in `/admin/templates` beside the
  package's values (constitution II, amendment 2026-11-12), each up to its `max`. What sits inside
  formulas comes with a new package. The analysis: `docs/valores-de-referencia.md`.
- Financials is the extra (`FinancialsExtra`): outside every plan and full access
  (`Course::includedModules()`), bought on its own (checkout scope `extra`), on sale only once the
  admin switches it on with a price. Offered on the final exam once passed, on the dashboard of a
  student who finished, and in Financials itself.
- `.claude/skills/` — Laravel and design skills used by review passes, vendored from
  [ECC](https://github.com/affaan-m/ecc) and [emilkowalski/skills](https://github.com/emilkowalski/skills).

## Conventions worth knowing

- Money is whole euros on orders and courses, **cents** on invoices. The suffix says which:
  `total_gross_c` is cents. Invoices hold net (base imponible), `iva_c` and gross amounts.
- `config/locales.php` is the only list of supported locales. Nothing hardcodes one, but a
  migration: it creates the columns of the languages of its day, whatever the config says later
  (a new language comes with its own migration).
- Demo data is prefixed `[DEMO]`.
- The API's fields are English snake_case, but the templates' and the quizzes' payloads, which keep
  the package's own keys (`datos`, `hojas`, `entradas`, `ayuda`, `numero`, `pregunta`, `opciones`,
  `letra`): they mirror the instructor's files and the engine, so nothing is renamed on the way.
- A state that refuses a request (an order already approved, a sold module, an exam whose time is
  over) answers 409 with its `message`; a field the request got wrong, 422 with `errors`. A delete
  answers 204 (a body only where it tells something, such as the sessions it closed), a request
  whose work goes on in the queue (an e-mail) 202 with no body, a create 201 with `Location` where
  the new thing has its own address.
- What an admin changes and its `AuditLog` entry are written in one transaction, a payment notice's
  and `assistant:credits`' too: neither exists without the other (a news picture alone has no
  entry). `AuditTrailTest` calls every admin route with the log failing and compares the rows, so a
  new route needs its call there.
- A list reads `page` and `per_page` by one rule (`Controller::perPage`): whole numbers from 1,
  `per_page` up to the list's maximum, 422 otherwise. Its `meta` is `current_page`, `last_page`,
  `per_page` and `total`, and its order ends on a unique key, so no row is shown twice or skipped.
- An e-mail is stored and looked up in lower case (`User::normalizeEmail`), a coupon code in capitals
  (`Coupon::normalizeCode`): MySQL compares them without case, the preview's SQLite does not.
- The business calendar is `Europe/Madrid` (`app.business_timezone`); instants are stored in UTC,
  and the MySQL session speaks UTC (`'timezone' => '+00:00'`), whatever the server's own zone.
- Payment credentials are placeholders. Wiring the real ones is the last step of the project.
- Phones: a list built with `components/ui/table.tsx` becomes cards under 640px (each value under
  its column's name; `stack={false}` opts out); fields are 16px on a touch screen (iOS zooms
  under that); bars pinned to the bottom pad themselves with `env(safe-area-inset-bottom)`;
  heights use `dvh`/`svh`, never `vh`; a control is at least 40px to a finger. The rules close
  `web/src/index.css`. Emulation does not show zoom, tap delay or safe areas: check on a phone.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. When the answer is under a Markdown heading, `graphify section "<heading>"` prints that section's text, so the .md need not be opened. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.
- Here the graph is code only (`.graphifyignore` keeps out the course texts, translations, docs, reports and vendored code) and is not committed. The cloud environment's setup script installs graphify (`uv tool install graphifyy`) and builds it at the start of each session; by hand: `graphify extract . --code-only && graphify cluster-only . --no-label --no-viz`.
