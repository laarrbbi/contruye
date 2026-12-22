<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\ProvinceGuide;
use App\Models\Quiz;
use App\Support\Course\CourseSource;
use App\Support\Course\CourseTranslation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the translations in traducciones/<locale>/ into the `_<locale>`
 * columns of the course, its documents, modules, overview and closing
 * blocks, lessons, checklists, quizzes and Anexo A's rows. CourseTranslation checks each
 * piece against the Spanish first; one mismatch, in any language, and nothing
 * is written.
 *
 * For a locale with a folder, the files are the source of truth and are
 * re-read on every run: a piece left `<!-- es -->` or a file not written yet
 * empties its column, and the student reads the Spanish. A locale with no
 * folder is not touched. The Spanish columns never are.
 *
 * A module's translation goes to the module of its number in the package
 * (modules.number) and a lesson's to the lesson of its «1.3»
 * (lessons.number), never by where they are shown: a module or lesson the
 * admin made has no translation here.
 */
class CourseTranslationSeeder extends Seeder
{
    public function run(): void
    {
        $course = Course::query()->where('slug', CourseSource::COURSE_SLUG)->first();

        if ($course === null) {
            $this->command?->error('Seed the curriculum first (CurriculumV2Seeder).');

            return;
        }

        // The package's modules, by position as the translations come: their numbers.
        $package = CourseSource::fromConfig()->modules();

        // Read and check everything, in every language, before writing anything.
        $translations = [];
        foreach (CourseTranslation::available() as $locale) {
            $translation = CourseTranslation::fromConfig($locale);
            $translations[$locale] = [
                'meta' => $translation->course(),
                'documents' => $translation->documents(),
                'modules' => $translation->modules(),
                'assessments' => $translation->assessments(),
                'phrases' => $translation->provincePhrases(),
            ];
        }

        // All of it or nothing: a run that stops half-way leaves the course as
        // it was, never a title in the new words over lessons in the old.
        $report = DB::transaction(fn () => collect($translations)
            ->map(fn (array $translation, string $locale) => $this->load($course, $package, $locale, $translation)));

        $report->each(fn (string $line) => $this->command?->info($line));
    }

    /**
     * One language, written: what it has of the course, in one line.
     *
     * @param  list<array<string, mixed>>  $package
     * @param  array{meta: array{title: ?string, description: ?string, documents: array<string, string>}, documents: array<string, string>, modules: array<int, array<string, mixed>>, assessments: array{quizzes: array<string, array<string, mixed>>, exam: ?array<string, mixed>}, phrases: array<string, string>}  $translation
     */
    private function load(Course $course, array $package, string $locale, array $translation): string
    {
        ['meta' => $meta, 'documents' => $documents, 'modules' => $modules, 'assessments' => $assessments, 'phrases' => $phrases] = $translation;

        $course->update([
            "title_{$locale}" => $meta['title'],
            "description_{$locale}" => $meta['description'],
        ]);

        foreach ($course->documents()->get() as $document) {
            $document->update([
                "title_{$locale}" => $meta['documents'][$document->slug] ?? null,
                "body_{$locale}" => $documents[$document->slug] ?? null,
            ]);
        }

        // The translated module and its lessons, by their numbers in the package.
        $byNumber = $lessonsByNumber = [];
        foreach ($package as $index => $spanish) {
            $byNumber[$spanish['number']] = $modules[$index] ?? null;
            foreach ($spanish['lessons'] as $l => $lesson) {
                $lessonsByNumber[CourseSource::lessonNumber($lesson['title'])] = $modules[$index]['lessons'][$l] ?? null;
            }
        }

        $pieces = 0;
        foreach ($course->modules()->orderBy('order')->get() as $module) {
            $data = $module->number === null ? null : ($byNumber[$module->number] ?? null);

            $module->update([
                "title_{$locale}" => $data['title'] ?? null,
                "description_{$locale}" => $data['description'] ?? null,
            ]);

            // CurriculumV2Seeder stores the overview sections, then the
            // closing ones, in order.
            $blocks = $data === null ? [] : [...$data['overview'], ...$data['closing']];
            foreach ($module->contentBlocks()->whereNull('lesson_id')->orderBy('order')->get()->values() as $b => $block) {
                $block->update(["body_{$locale}" => $blocks[$b] ?? null]);
            }

            foreach ($module->lessons()->orderBy('order')->get() as $lesson) {
                $translated = $data === null || $lesson->number === null ? null : ($lessonsByNumber[$lesson->number] ?? null);
                $lesson->update([
                    "title_{$locale}" => $translated['title'] ?? null,
                    "content_{$locale}" => $translated['content'] ?? null,
                ]);
                $pieces += isset($translated['content']) ? 1 : 0;
            }

            foreach ($module->checklistItems()->orderBy('order')->get()->values() as $c => $item) {
                $item->update(["text_{$locale}" => $data['checklist'][$c] ?? null]);
            }
        }

        $this->assessments($course, $locale, $assessments);

        // Anexo A's rows and facts, the phrases translated in every province.
        foreach (ProvinceGuide::query()->get() as $guide) {
            $guide->update(["data_{$locale}" => $phrases === [] ? null : CourseTranslation::translateProvince($guide->data, $phrases)]);
        }

        return sprintf(
            '%s: %d of %d modules, %d lessons translated in full, %d quizzes%s, %d documents, Anexo A rows %s.',
            $locale, count($modules), $course->modules()->count(), $pieces,
            count($assessments['quizzes']), $assessments['exam'] ? ' and the exam' : '',
            count($documents), $phrases === [] ? 'in Spanish' : 'translated',
        );
    }

    /**
     * @param  array{quizzes: array<string, array<string, mixed>>, exam: ?array<string, mixed>}  $assessments
     */
    private function assessments(Course $course, string $locale, array $assessments): void
    {
        $sections = array_column(CourseSource::fromConfig()->modules(), 'section', 'number');
        $modules = $course->modules()->whereNotNull('number')->pluck('id', 'number');

        foreach ($sections as $number => $section) {
            $quiz = Quiz::query()->where('module_id', $modules[$number] ?? 0)->first();
            $quiz?->update([
                "title_{$locale}" => $assessments['quizzes'][$section]['titulo'] ?? null,
                "questions_{$locale}" => $assessments['quizzes'][$section]['preguntas'] ?? null,
            ]);
        }

        Quiz::query()->where('course_id', $course->id)->where('kind', 'final')->first()?->update([
            "title_{$locale}" => $assessments['exam']['titulo'] ?? null,
            "questions_{$locale}" => $assessments['exam']['preguntas'] ?? null,
        ]);
    }
}
