<?php

namespace Database\Seeders;

use App\Models\ContentBlock;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Module;
use App\Models\Quiz;
use App\Services\PricingService;
use App\Support\ContentValidation;
use App\Support\Course\CourseSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Installs the course from the instructor's package (curso/, version 5):
 * the 12 modules and Financials with their lessons, the course documents
 * (introduction, resources, annexes), the module quizzes and the final exam.
 * Run again over a course already installed, it brings the Spanish texts up
 * to the package in place (a new package from the instructor), so progress,
 * enrollments and orders keep their modules and lessons.
 *
 * Rules honoured here:
 * - Every text is stored as delivered, Markdown included (CourseSource says
 *   how a file is cut; CourseContentTest proves nothing is lost).
 * - A module is found by its number in the package (modules.number) and a
 *   lesson by its «1.3» (lessons.number), never by where the admin shows it.
 * - Nothing installed is deleted. When the package's modules or lessons are
 *   not the installed ones (one added, dropped or renumbered), the run stops
 *   before anything is written and names the difference: a new structure is a
 *   migration to write with the students' records in mind. A module or lesson
 *   the admin made (it has no number) is left as it is.
 * - One transaction: a run that stops leaves the course as it was.
 * - Whether the course is on sale is the owner's: set once, at install.
 * - English fields stay empty: the EN translation is a separate human pass,
 *   and the localized* accessors fall back to Spanish meanwhile.
 * - Passages containing "pendiente de validar…" would still be flagged for
 *   the admin's A VALIDAR badge; the delivered text has none.
 * - The checklists are ChecklistSeeder's; the province directory is
 *   ProvinceGuideSeeder's.
 */
class CurriculumV2Seeder extends Seeder
{
    public function run(): void
    {
        $source = CourseSource::fromConfig();
        $modules = $source->modules();
        self::checkNumbers($modules);
        $intro = $source->read('1_contenido/modulos/00_introduccion.md');

        // "## Promoción de viviendas de renta libre en España" and the
        // course's own one-paragraph answer to "Qué es este curso".
        preg_match('/^## (.+)$/m', $intro, $title);
        preg_match('/^> \*\*Qué es este curso\*\*\n> (.+)$/mu', $intro, $what);

        DB::transaction(function () use ($source, $modules, $title, $what) {
            $course = Course::query()->where('slug', CourseSource::COURSE_SLUG)->lockForUpdate()->first();

            if ($course === null && Course::query()->whereHas('modules', fn ($q) => $q->whereNotNull('number'))->exists()) {
                throw new RuntimeException('Another course holds the package\'s modules: the package\'s course is «'
                    .CourseSource::COURSE_SLUG.'». Nothing was changed.');
            }

            $installed = $course === null ? new Collection : $course->modules()->with('lessons')->get();
            $fromPackage = $installed->whereNotNull('number')->keyBy('number');

            if ($installed->isNotEmpty() && $fromPackage->isEmpty()) {
                throw new RuntimeException('The course «'.CourseSource::COURSE_SLUG.'» has modules that do not come from the package: '
                    .'nothing was changed.');
            }
            if ($fromPackage->isNotEmpty()) {
                self::assertSameStructure($fromPackage, $modules);
            }

            if ($course === null) {
                $course = Course::query()->create([
                    'slug' => CourseSource::COURSE_SLUG,
                    'title_es' => $title[1],
                    // No English yet: a human translation is a separate pass.
                    'title_en' => null,
                    'description_es' => $what[1],
                    // Whole euros, IVA included. Placeholders until the owner
                    // sets the launch prices.
                    'price_eur' => 499,
                    'module_discount_tiers' => PricingService::DEFAULT_TIERS,
                    'status' => 'published',
                ]);
            } else {
                $course->update(['title_es' => $title[1], 'description_es' => $what[1]]);
            }

            $this->seedDocuments($course, $source);

            if ($fromPackage->isEmpty()) {
                $this->install($course, $modules);
            } else {
                $this->refreshTexts($fromPackage, $modules);
                $this->leftAlone($installed);
            }

            $this->seedQuizzes($course, $source);
        });
    }

    /**
     * Every lesson of the package has a number of its own, under its module's
     * («1.3» in Module 1, «F.2» in Financials), and no two modules share one:
     * what installed rows are found by.
     *
     * @param  list<array<string, mixed>>  $modules
     */
    public static function checkNumbers(array $modules): void
    {
        $seen = [];
        foreach ($modules as $data) {
            if (isset($seen[$data['number']])) {
                throw new RuntimeException("Two modules of the package are number {$data['number']}.");
            }
            $seen[$data['number']] = true;

            $prefix = $data['kind'] === Module::KIND_FINANCIALS ? 'F' : (string) $data['number'];
            $numbers = [];
            foreach ($data['lessons'] as $lesson) {
                $number = CourseSource::lessonNumber($lesson['title']);
                if ($number === null || ! str_starts_with($number, "{$prefix}.") || in_array($number, $numbers, true)) {
                    throw new RuntimeException("{$data['file']}: «{$lesson['title']}» is not a lesson of its module with a number of its own.");
                }
                $numbers[] = $number;
            }
        }
    }

    /**
     * The installed modules and lessons from the package are the package's,
     * number for number, or nothing is written.
     *
     * @param  Collection<int, Module>  $installed  keyed by number
     * @param  list<array<string, mixed>>  $modules
     */
    private static function assertSameStructure(Collection $installed, array $modules): void
    {
        $differences = [];

        foreach ($modules as $data) {
            $module = $installed->get($data['number']);
            if ($module === null) {
                $differences[] = "Module {$data['number']} of the package is not installed.";

                continue;
            }
            if ($module->kind !== $data['kind']) {
                $differences[] = "Module {$data['number']} is installed as «{$module->kind}», the package has «{$data['kind']}».";
            }

            $package = array_map(fn (array $lesson) => CourseSource::lessonNumber($lesson['title']), $data['lessons']);
            $present = $module->lessons->whereNotNull('number')->pluck('number')->all();
            $missing = array_values(array_diff($package, $present));
            $extra = array_values(array_diff($present, $package));
            if ($missing !== []) {
                $differences[] = "Module {$data['number']}: lessons ".implode(', ', $missing).' of the package are not installed.';
            }
            if ($extra !== []) {
                $differences[] = "Module {$data['number']}: lessons ".implode(', ', $extra).' are installed but no longer in the package.';
            }
        }

        $gone = $installed->keys()->diff(array_column($modules, 'number'));
        foreach ($gone as $number) {
            $differences[] = "Module {$number} is installed but no longer in the package.";
        }

        if ($differences !== []) {
            throw new RuntimeException("The package's modules and lessons are not the installed course's, so nothing was changed:\n- "
                .implode("\n- ", $differences));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $modules
     */
    private function install(Course $course, array $modules): void
    {
        foreach ($modules as $index => $data) {
            $module = $course->modules()->create([
                'order' => $index + 1,
                'number' => $data['number'],
                'kind' => $data['kind'],
                'title_es' => $data['title'],
                'title_en' => null,
                'description_es' => $data['description'],
                'description_en' => null,
                // Financials is the extra at the end: no price until the owner sets one
                // (the admin's «Plantillas» page), and not on sale until then.
                'price_eur' => $data['kind'] === Module::KIND_FINANCIALS ? null : 55,
            ]);

            $order = 0;
            foreach ($data['overview'] as $body) {
                $this->block($module, 'overview', ++$order, $body);
            }
            foreach ($data['closing'] as $body) {
                $this->block($module, 'section', ++$order, $body);
            }

            foreach ($data['lessons'] as $lessonIndex => $lesson) {
                $module->lessons()->create([
                    'order' => $lessonIndex + 1,
                    'number' => CourseSource::lessonNumber($lesson['title']),
                    'title_es' => $lesson['title'],
                    'title_en' => null,
                    'content_es' => $lesson['content'],
                    'content_en' => null,
                    // The first two lessons of module 1 are open to everyone,
                    // as the course's plan has it.
                    'is_free_preview' => $data['number'] === 1 && $lessonIndex < 2,
                    'is_reflex_sheet' => false,
                    'duration_seconds' => 0,
                ]);
            }
        }

        $this->command?->info('Curriculum installed: '.count($modules).' modules, '
            .array_sum(array_map(fn (array $m) => count($m['lessons']), $modules)).' lessons.');
    }

    /**
     * The package's Spanish texts over an installed course, each module and
     * lesson into the row of its number. Its free preview, video, attachments
     * and everyone's progress stay with that row. Translations are
     * CourseTranslationSeeder's, which runs after this one.
     *
     * @param  Collection<int, Module>  $installed  keyed by number
     * @param  list<array<string, mixed>>  $modules
     */
    private function refreshTexts(Collection $installed, array $modules): void
    {
        foreach ($modules as $data) {
            /** @var Module $module */
            $module = $installed->get($data['number']);
            $module->update(['title_es' => $data['title'], 'description_es' => $data['description']]);

            // The module's own texts: overview first, then the closing sections.
            $bodies = [
                ...array_map(fn (string $body) => ['overview', $body], $data['overview']),
                ...array_map(fn (string $body) => ['section', $body], $data['closing']),
            ];
            $blocks = $module->contentBlocks()->whereNull('lesson_id')->whereIn('type', ['overview', 'section'])->orderBy('order')->get()->values();

            if ($blocks->count() === count($bodies)) {
                foreach ($bodies as $position => [$type, $body]) {
                    $blocks[$position]->update(['type' => $type, 'body_es' => $body, 'needs_validation' => ContentValidation::flags($body)]);
                }
            } else {
                $module->contentBlocks()->whereKey($blocks->modelKeys())->delete();
                foreach ($bodies as $position => [$type, $body]) {
                    $this->block($module, $type, $position + 1, $body);
                }
            }

            $lessons = $module->lessons->whereNotNull('number')->keyBy('number');
            foreach ($data['lessons'] as $lesson) {
                $lessons->get(CourseSource::lessonNumber($lesson['title']))
                    ->update(['title_es' => $lesson['title'], 'content_es' => $lesson['content']]);
            }
        }

        $this->command?->info('Curriculum already installed — Spanish texts brought up to the package in '.count($modules).' modules.');
    }

    /**
     * What the admin made beside the package is theirs: named, not touched.
     *
     * @param  Collection<int, Module>  $installed
     */
    private function leftAlone(Collection $installed): void
    {
        foreach ($installed as $module) {
            if ($module->number === null) {
                $this->command?->warn("Module «{$module->title_es}» is not the package's: left as it is.");

                continue;
            }
            foreach ($module->lessons->whereNull('number') as $lesson) {
                $this->command?->warn("Lesson «{$lesson->title_es}» of Module {$module->number} is not the package's: left as it is.");
            }
        }
    }

    private function block(Module $module, string $type, int $order, string $body): void
    {
        ContentBlock::create([
            'module_id' => $module->id,
            'type' => $type,
            'order' => $order,
            'body_es' => $body,
            'body_en' => null,
            'needs_validation' => ContentValidation::flags($body),
        ]);
    }

    /**
     * Course documents are texts, not structure: refreshed on every run.
     */
    private function seedDocuments(Course $course, CourseSource $source): void
    {
        $order = 0;
        foreach ($source->documents() as $slug => $document) {
            CourseDocument::query()->updateOrCreate(
                ['course_id' => $course->id, 'slug' => $slug],
                [
                    'order' => ++$order,
                    'title_es' => $document['title'],
                    'body_es' => $document['body'],
                    'access' => $document['access'],
                ],
            );
        }
    }

    /**
     * One quiz per module (the module of its number) and the final exam.
     * Refreshed in place, so attempts keep their quiz.
     */
    private function seedQuizzes(Course $course, CourseSource $source): void
    {
        $quizzes = $source->quizzes();
        $modules = $course->modules()->whereNotNull('number')->get()->keyBy('number');

        foreach ($source->modules() as $data) {
            $quiz = $quizzes[$data['section']] ?? null;
            $module = $modules->get($data['number']);

            if ($quiz === null || $module === null) {
                continue;
            }

            Quiz::query()->updateOrCreate(
                ['module_id' => $module->id],
                [
                    'course_id' => $course->id,
                    'kind' => 'module',
                    'title_es' => $quiz['titulo'],
                    'pass_mark' => CourseSource::passMark($quiz['minimo']),
                    'duration_minutes' => null,
                    'questions' => $quiz['preguntas'],
                ],
            );
        }

        $exam = $source->finalExam();
        Quiz::query()->updateOrCreate(
            ['course_id' => $course->id, 'kind' => 'final'],
            [
                'module_id' => null,
                'title_es' => $exam['titulo'],
                'pass_mark' => CourseSource::passMark($exam['minimo']),
                'duration_minutes' => (int) $exam['duracion_minutos'],
                'questions' => $exam['preguntas'],
            ],
        );
    }
}
