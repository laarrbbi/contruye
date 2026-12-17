# Translations of the course

The course is the instructor's package in `curso/`, in Spanish, and stays the reference. This folder
holds our translations of it, one folder per language. **They are drafts: no human translator has
reviewed them yet.** The platform says so to students (a line above every translated text: the
Spanish is the reference, above all for laws, figures and deadlines) and shows the Spanish, labelled
as such, wherever a piece is not translated.

## What is translated

| | en | fr | ar | ru | uk |
|---|---|---|---|---|---|
| Course title and description, document titles (`curso.json`) | ✓ | ✓ | ✓ | ✓ | ✓ |
| The 13 module titles and objectives | ✓ | ✓ | ✓ | ✓ | ✓ |
| The 60 lesson titles | ✓ | ✓ | ✓ | ✓ | ✓ |
| The 13 checklists (124 items) | ✓ | ✓ | ✓ | ✓ | ✓ |
| Modules 1 to 12 in full: the laws and where-to-go tables, the lessons (1.1 and 1.2 are the free preview), the closing sections | ✓ | ✓ | ✓ | ✓ | ✓ |
| Financials (module 13) in full: the template map and its 9 lessons (sheet and column names stay in Spanish, as the template and the platform show them) | ✓ | ✓ | ✓ | ✓ | ✓ |
| Quizzes (13) and final exam | ✓ | ✓ | ✓ | ✓ | ✓ |
| Introduction, resources, Anexo A preface, Anexo B (its table reads the same phrases as the province facts; community names and planning laws as written) | ✓ | ✓ | ✓ | ✓ | ✓ |
| Anexo A, the rows of each province on screen: the «what for» column and the facts (first occupation, cédula, taxes), 92 phrases (`datos/partners_por_provincia.json`) | ✓ | ✓ | ✓ | ✓ | ✓ |
| Anexo A, names of institutions and laws, and each province's full section | Spanish (official names) | Spanish | Spanish | Spanish | Spanish |

The interface (buttons, pages, e-mails, errors) is translated in full; that lives in
`web/src/i18n/` and `api/lang/`, not here. English is written in British spelling (*licence*,
*programme*), as the interface is.

The «?» beside each value of a calculator and of the professional template
(`api/lang/<locale>/template_help.php`) is ours, not the instructor's, and lives there too. Its
translations are drafts like the ones in this folder and are held to the same rule:
`TemplateHelpTest` refuses one that loses a figure, an acronym or a word of the Spanish sheet. The
professional's own notes on a cell stay in his Spanish in every language.

## How a file is laid out

`<locale>/modulos/<same name as in curso/1_contenido/modulos>.md` mirrors the Spanish file
section for section:

```markdown
# <module title, as the platform shows it>

> **<Objective>:** …
> **<Duration>:** 120 min · **<Result>:** …

## <one "## " section per Spanish section, in the same order>

<the translated text, or <!-- es --> while it is not translated>
```

- A body that is only `<!-- es -->` keeps the Spanish for that piece. Translating a lesson is
  replacing that line with its text.
- Lesson headings keep their number (`1.1`, `F.3`); checklists keep one `- [ ] ` line per item.
- `curso.json` holds the course title and description and the titles of the course documents.
  A translated document goes in `<locale>/modulos/00_introduccion.md` (etc.), whole.
- Quizzes and the exam go in `<locale>/evaluacion/quizzes_por_modulo.json` and
  `examen_final.json`, with the structure of the Spanish files: same `numero`, same `letra`, same
  `correcta`, only the words change.

## What is checked

`App\Support\Course\CourseTranslation` reads every file against its Spanish original and refuses
the import, naming the file and the section, when a translated piece:

- loses or adds a number of the Spanish — rates, deadlines, thresholds, law and article numbers
  (`Ley 5/2019`, `art. 17`, `10 días`): **a legal figure is quoted, never reworded**. Each
  figure is there as many times as in the Spanish, on the same line, and in a table in the same
  cell and order. Within a sentence the order is the language's, so a swap there («ITP 6 %,
  AJD 1,5 %» → «ITP 1,5 %, AJD 6 %») is for the human review to catch. A number glued to a
  capital is a word (`3D`), not a figure;
- loses an acronym of three letters or more (`LOE`, `IVA`, `TRLGDCU`, `SAREB`);
- has a different number of sections, lines, table rows, table cells or checklist items;
- renumbers a lesson, or (quizzes) moves a right answer.

`curso.json` is checked the same way: its title, description and document titles are public.

Keep Latin digits and the Spanish number format (`1.000 m²`) in every language, Arabic included.
Spanish names of procedures are worth keeping in brackets the first time they appear
(*licencia de obras*, *nota simple*): the reader will meet them in Spain.

## Loading them

`CourseTranslationSeeder` copies the files into the `_<locale>` columns (and each province's
translated rows into `province_guides.data_<locale>`, so it runs after `ProvinceGuideSeeder`);
`php artisan app:install` runs it every time, and `php artisan db:seed --class=CourseTranslationSeeder`
does it alone. For a
language with a folder, the files are the source of truth: a piece set back to `<!-- es -->` is
emptied on the next run. The Spanish columns are never written.

`php artisan app:check-translations` runs the checks without writing anything; `deploy/deploy.sh`
runs it before maintenance mode and loads the files after the migrations.

Because every deploy loads them again, a translation of the instructor's course is corrected here,
never in the admin: its course, module and lesson forms show a language with a folder read-only
(the API refuses a text for it, `Admin\Concerns\TranslatedFields`), and the Spanish stays the
admin's to edit. A course the admin builds is written in every language in the admin.
`tests/Feature/CourseTranslationTest.php` checks every file here on every test run.
