<?php

use App\Models\AssistantChunk;
use App\Models\ChecklistItem;
use App\Models\Course;
use App\Models\CustomTask;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Order;
use App\Models\OrderModule;
use App\Models\Province;
use App\Models\ProvinceGuide;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Assistant\Indexer;
use App\Services\Assistant\Scope;
use App\Services\Assistant\Tools;
use App\Support\Course\CourseSource;
use App\Support\Course\CourseTranslation;
use Database\Seeders\ChecklistSeeder;
use Database\Seeders\CourseTranslationSeeder;
use Database\Seeders\CurriculumV2Seeder;
use Database\Seeders\PreviewVideoSeeder;
use Database\Seeders\ProvinceGuideSeeder;
use Database\Seeders\ProvinceSeeder;
use Illuminate\Support\Facades\DB;

/*
 * The course's structure is the instructor's package. A module is its number
 * in the package (modules.number: 1–12 and 13 for Financials) and a lesson
 * its «1.3» (lessons.number), wherever the admin shows them: the gates, the
 * 3D scripts, the templates and the seeders find them by it. Nothing in the
 * admin moves, deletes or adds a module or lesson of the package, nor changes
 * the course's address; a seeder run never deletes, and writes nothing when
 * the package's structure is not the installed one. A course the admin builds
 * keeps its builder, without losing what was sold or learned in it.
 */

beforeEach(function () {
    $this->seed(CurriculumV2Seeder::class);
    $this->course = Course::query()->where('slug', CourseSource::COURSE_SLUG)->firstOrFail();
    $this->admin = User::factory()->admin()->create();
});

function structureModule(int $number): Module
{
    return Course::query()->where('slug', CourseSource::COURSE_SLUG)->firstOrFail()
        ->modules()->where('number', $number)->firstOrFail();
}

function structureLesson(string $number): Lesson
{
    $module = strtok($number, '.');

    return structureModule($module === 'F' ? Module::FINANCIALS_NUMBER : (int) $module)
        ->lessons()->where('number', $number)->firstOrFail();
}

/** Two rows trade places straight in the database, as a drag in the admin did until now. */
function structureSwap(Module|Lesson $a, Module|Lesson $b): void
{
    [$first, $second] = [$a->fresh()->order, $b->fresh()->order];
    DB::table($a->getTable())->where('id', $a->id)->update(['order' => 10000]);
    DB::table($b->getTable())->where('id', $b->id)->update(['order' => $first]);
    DB::table($a->getTable())->where('id', $a->id)->update(['order' => $second]);
}

function structureOwner(Course $course, Module $module): User
{
    $user = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module->id]);

    return $user;
}

it('lets the admin move, delete or add none of the package\'s modules and lessons', function () {
    $modules = fn () => $this->course->modules()->orderBy('order')->pluck('id')->all();
    $one = structureModule(1);
    $lessons = fn () => $one->lessons()->orderBy('order')->pluck('id')->all();
    [$beforeModules, $beforeLessons] = [$modules(), $lessons()];

    // Modules 1 and 2 swapped, as a drag in the admin asks; the lessons of Module 1 reversed.
    $this->actingAs($this->admin)->putJson("/api/admin/courses/{$this->course->id}/modules/reorder", ['module_ids' => [$beforeModules[1], $beforeModules[0], ...array_slice($beforeModules, 2)]])
        ->assertConflict()->assertJsonPath('message', __('The order of this course\'s modules is the instructor\'s package\'s.'));
    $this->actingAs($this->admin)->putJson("/api/admin/modules/{$one->id}/lessons/reorder", ['lesson_ids' => array_reverse($beforeLessons)])
        ->assertConflict()->assertJsonPath('message', __('The order of this module\'s lessons is the instructor\'s package\'s.'));
    $this->actingAs($this->admin)->deleteJson("/api/admin/modules/{$one->id}")
        ->assertConflict()->assertJsonPath('message', __('This module comes from the instructor\'s package and cannot be deleted.'));
    $this->actingAs($this->admin)->deleteJson('/api/admin/lessons/'.structureLesson('1.3')->id)
        ->assertConflict()->assertJsonPath('message', __('This lesson comes from the instructor\'s package and cannot be deleted.'));
    $this->actingAs($this->admin)->postJson("/api/admin/courses/{$this->course->id}/modules", ['title_es' => 'Módulo 14 — Otro'])
        ->assertConflict()->assertJsonPath('message', __('This course\'s modules come from the instructor\'s package: a new module comes with a new package.'));
    $this->actingAs($this->admin)->postJson("/api/admin/modules/{$one->id}/lessons", ['title_es' => 'Lección 1.5 — Otra'])
        ->assertConflict()->assertJsonPath('message', __('This module\'s lessons come from the instructor\'s package: a new lesson comes with a new package.'));
    // Nor all of them at once, with the course (unsold here).
    $this->actingAs($this->admin)->deleteJson("/api/admin/courses/{$this->course->id}")
        ->assertConflict()->assertJsonPath('message', __('This is the instructor\'s package\'s course: it cannot be deleted. Unpublish it instead.'));

    expect($modules())->toBe($beforeModules)
        ->and($lessons())->toBe($beforeLessons)
        ->and(Module::query()->count())->toBe(13)
        ->and(Lesson::query()->count())->toBe(60);

    // What stays the admin's: a module's title and price, a lesson's video and free preview.
    $this->actingAs($this->admin)->putJson("/api/admin/modules/{$one->id}", ['title_es' => $one->title_es, 'price_eur' => 59])->assertOk();
    $lesson = structureLesson('1.3');
    $this->actingAs($this->admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => $lesson->title_es, 'bunny_video_id' => 'vid-13'])->assertOk();
    expect($one->fresh()->price_eur)->toBe(59)
        ->and($lesson->fresh()->bunny_video_id)->toBe('vid-13');

    // The admin's page is told, to show none of those controls.
    $this->actingAs($this->admin)->getJson("/api/admin/courses/{$this->course->id}")->assertOk()
        ->assertJsonPath('data.from_package', true)
        ->assertJsonPath('data.modules.0.number', 1)
        ->assertJsonPath('data.modules.0.lessons.2.number', '1.3');
});

it('keeps each module\'s material with its own owners, whatever position it is shown in', function () {
    $one = structureModule(1);
    $two = structureModule(2);
    // Shown in each other's place: the second in the list is Module 1.
    structureSwap($one, $two);
    $first = structureOwner($this->course, $one);
    $second = structureOwner($this->course, $two);
    $slug = $this->course->slug;

    // Module 1's download (the land database), its calculator (Plantilla 1) and its 3D script.
    $this->actingAs($first)->get("/api/courses/{$slug}/files/base-datos-suelo")->assertOk();
    $this->actingAs($second)->get("/api/courses/{$slug}/files/base-datos-suelo")->assertForbidden();
    $this->actingAs($first)->getJson("/api/courses/{$slug}/templates/1")->assertOk()->assertJsonPath('data.module_id', $one->id);
    $this->actingAs($second)->getJson("/api/courses/{$slug}/templates/1")->assertForbidden();
    $this->actingAs($second)->getJson("/api/courses/{$slug}/templates/2")->assertOk()->assertJsonPath('data.module_id', $two->id);
    $script = $this->actingAs($first)->getJson("/api/courses/{$slug}/modules/{$one->id}/world")->assertOk()->json('data');
    expect($script['steps'])->toHaveCount(count(config('course_world.steps')[1]))
        ->and($script['module']['number'])->toBe(1);
    $this->actingAs($second)->getJson("/api/courses/{$slug}/modules/{$two->id}/world")->assertNotFound();

    // The outline says the same: Plantilla 1 and the land database are the row of Module 1.
    $outline = collect($this->actingAs($first)->getJson("/api/courses/{$slug}/learn")->assertOk()->json('data.modules'))->keyBy('id');
    expect($outline[$one->id]['number'])->toBe(1)
        ->and($outline[$one->id]['template']['number'])->toBe(1)
        ->and($outline[$two->id]['template']['number'])->toBe(2);

    // And Nicolás: Plantilla 1's pieces are Module 1's, a province's offices of phase 1 (Anexo A)
    // too, and only Module 1's owner gets Plantilla 1's cells.
    $madrid = Province::query()->firstOrCreate(['code' => 28], ['name_es' => 'Madrid', 'name_en' => 'Madrid']);
    ProvinceGuide::query()->create([
        'province_id' => $madrid->id, 'ccaa' => 'Comunidad de Madrid', 'section_es' => '### Madrid · capital: Madrid',
        'data' => ['prov' => 'Madrid', 'ccaa' => 'Comunidad de Madrid', 'phases' => [
            '1' => [['Catastro', 'la oficina del solar']],
            '2' => [['Colegio de Arquitectos', 'la oficina del proyecto']],
        ]],
    ]);
    app(Indexer::class)->rebuild();
    $pieces = AssistantChunk::query()->where('source_type', 'template')->where('title', 'like', '%Plantilla 1 %')->get();
    expect($pieces)->not->toBeEmpty()
        ->and($pieces->pluck('module_id')->unique()->all())->toBe([$one->id]);
    $offices = AssistantChunk::query()->where('source_type', 'province')->get()->keyBy('module_id');
    expect($offices[$one->id]->text)->toContain('la oficina del solar')->not->toContain('la oficina del proyecto')
        ->and($offices[$two->id]->text)->toContain('la oficina del proyecto');
    expect(app(Tools::class)->cells(['plantilla' => '1'], $this->course, Scope::for($first, $this->course))['error'])->toBeFalse()
        ->and(app(Tools::class)->cells(['plantilla' => '1'], $this->course, Scope::for($second, $this->course))['error'])->toBeTrue();
});

it('keeps the address of the package\'s course, and lets the admin change another\'s', function () {
    $fields = fn (Course $course, ?string $slug) => ['title_es' => $course->title_es, 'price_eur' => $course->price_eur, 'slug' => $slug];

    $this->actingAs($this->admin)->putJson("/api/admin/courses/{$this->course->id}", $fields($this->course, 'otro-curso'))
        ->assertUnprocessable()->assertJsonValidationErrors(['slug' => __('This course\'s address is fixed: the sales page and the instructor\'s package use it.')]);
    expect($this->course->fresh()->slug)->toBe(CourseSource::COURSE_SLUG);

    // Its own address, or none, changes nothing and is no refusal.
    $this->actingAs($this->admin)->putJson("/api/admin/courses/{$this->course->id}", $fields($this->course, CourseSource::COURSE_SLUG))->assertOk();
    $this->actingAs($this->admin)->putJson("/api/admin/courses/{$this->course->id}", $fields($this->course, null))->assertOk();

    $other = Course::factory()->create();
    Module::factory()->for($other)->create();
    $this->actingAs($this->admin)->putJson("/api/admin/courses/{$other->id}", $fields($other, 'curso-nuevo'))->assertOk();
    expect($other->fresh()->slug)->toBe('curso-nuevo');
});

it('keeps a module of a course the admin built once it was sold or learned in', function (string $what) {
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->for($course)->create(['price_eur' => 49]);
    $lesson = Lesson::factory()->for($module)->create();
    $student = User::factory()->create();

    match ($what) {
        // Bought with the whole course: no order line names it.
        'the whole course paid' => Order::factory()->paid()->create(['user_id' => $student->id, 'course_id' => $course->id, 'scope' => 'full']),
        'the whole course awaiting its transfer' => Order::factory()->awaitingReview()->create(['user_id' => $student->id, 'course_id' => $course->id, 'scope' => 'full']),
        'an order line' => OrderModule::query()->create([
            'order_id' => Order::factory()->paid()->create(['user_id' => $student->id, 'course_id' => $course->id, 'scope' => 'modules'])->id,
            'module_id' => $module->id, 'unit_price' => 49,
        ]),
        'an enrollment' => Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $module->id]),
        'progress' => LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $lesson->id]),
        'a quiz attempt' => QuizAttempt::query()->create([
            'quiz_id' => Quiz::factory()->create(['course_id' => $course->id, 'module_id' => $module->id])->id, 'user_id' => $student->id,
            'answers' => [], 'score' => 3, 'total' => 4, 'passed' => true, 'started_at' => now(), 'submitted_at' => now(),
        ]),
        'a ticked step' => $student->checkedChecklistItems()->attach(ChecklistItem::factory()->create(['module_id' => $module->id])->id),
        'a task' => CustomTask::factory()->create(['user_id' => $student->id, 'module_id' => $module->id]),
    };

    $this->actingAs($this->admin)->deleteJson("/api/admin/modules/{$module->id}")
        ->assertConflict()->assertJsonPath('message', __('This module has been sold or has students\' work in it: it cannot be deleted.'));
    expect(Module::query()->whereKey($module->id)->exists())->toBeTrue()
        ->and(Lesson::query()->whereKey($lesson->id)->exists())->toBeTrue();
})->with(['the whole course paid', 'the whole course awaiting its transfer', 'an order line', 'an enrollment', 'progress', 'a quiz attempt', 'a ticked step', 'a task']);

it('deletes a module of a course the admin built that nobody bought or learned in', function () {
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->for($course)->create();
    Lesson::factory()->for($module)->create();
    // A checkout that failed sold nothing.
    Order::factory()->create(['course_id' => $course->id, 'scope' => 'full', 'status' => 'failed']);

    $this->actingAs($this->admin)->deleteJson("/api/admin/modules/{$module->id}")->assertNoContent();
    expect(Module::query()->whereKey($module->id)->exists())->toBeFalse();
});

it('keeps a lesson students worked in, and lets an unused one go', function () {
    $module = Module::factory()->create();
    $worked = Lesson::factory()->for($module)->create();
    $unused = Lesson::factory()->for($module)->create();
    LessonProgress::factory()->create(['lesson_id' => $worked->id]);

    $this->actingAs($this->admin)->deleteJson("/api/admin/lessons/{$worked->id}")
        ->assertConflict()->assertJsonPath('message', __('Students have worked in this lesson: it cannot be deleted.'));
    $this->actingAs($this->admin)->deleteJson("/api/admin/lessons/{$unused->id}")->assertNoContent();

    expect(Lesson::query()->whereKey($worked->id)->exists())->toBeTrue()
        ->and(LessonProgress::query()->where('lesson_id', $worked->id)->exists())->toBeTrue()
        ->and(Lesson::query()->whereKey($unused->id)->exists())->toBeFalse();
});

it('gives every module and lesson its own texts, in every language, whatever order they are shown in', function () {
    // Modules 1 and 2 shown in each other's place, Lessons 1.1 and 1.3 too.
    structureSwap(structureModule(1), structureModule(2));
    structureSwap(structureLesson('1.1'), structureLesson('1.3'));

    $this->seed([CurriculumV2Seeder::class, CourseTranslationSeeder::class]);

    $source = CourseSource::fromConfig();
    $package = $source->modules();
    foreach ($package as $data) {
        $module = structureModule($data['number']);
        expect($module->title_es)->toBe($data['title'])
            ->and(Quiz::query()->where('module_id', $module->id)->value('title_es'))->toBe($source->quizzes()[$data['section']]['titulo']);
        foreach ($data['lessons'] as $lesson) {
            expect(structureLesson(CourseSource::lessonNumber($lesson['title'])))
                ->title_es->toBe($lesson['title'])
                ->content_es->toBe($lesson['content']);
        }
    }

    foreach (CourseTranslation::available() as $locale) {
        $translation = CourseTranslation::fromConfig($locale);
        $assessments = $translation->assessments();
        foreach ($translation->modules() as $index => $translated) {
            $module = structureModule($package[$index]['number']);
            expect($module->{"title_{$locale}"})->toBe($translated['title'])
                ->and(Quiz::query()->where('module_id', $module->id)->value("title_{$locale}"))
                ->toBe($assessments['quizzes'][$package[$index]['section']]['titulo'] ?? null);
            foreach ($package[$index]['lessons'] as $l => $lesson) {
                expect(structureLesson(CourseSource::lessonNumber($lesson['title']))->{"content_{$locale}"})
                    ->toBe($translated['lessons'][$l]['content'] ?? null);
            }
        }
    }

    // The free sample is still Lessons 1.1 and 1.2, with their own texts; 1.3 stays paid.
    expect(Lesson::query()->where('is_free_preview', true)->pluck('number')->sort()->values()->all())->toBe(['1.1', '1.2']);
    $this->withHeader('Accept-Language', 'es')->getJson('/api/lessons/'.structureLesson('1.1')->id.'/preview')->assertOk()
        ->assertJsonPath('data.title', $package[0]['lessons'][0]['title']);
    $this->getJson('/api/lessons/'.structureLesson('1.3')->id.'/preview')->assertNotFound();
});

it('changes nothing when the package\'s modules and lessons are not the installed course\'s', function () {
    // An installed course the package no longer matches: its Lesson 3.4 is numbered otherwise.
    structureLesson('3.4')->update(['number' => '3.9']);
    $this->course->update(['description_es' => 'La descripción de antes.']);
    structureModule(3)->update(['title_es' => 'El título de antes']);
    $quiz = Quiz::query()->where('module_id', structureModule(3)->id)->firstOrFail();
    $quiz->update(['title_es' => 'El quiz de antes']);

    expect(fn () => (new CurriculumV2Seeder)->run())->toThrow(
        RuntimeException::class,
        'Module 3: lessons 3.4 of the package are not installed.',
    );

    expect($this->course->fresh()->description_es)->toBe('La descripción de antes.')
        ->and(structureModule(3)->title_es)->toBe('El título de antes')
        ->and($quiz->fresh()->title_es)->toBe('El quiz de antes')
        ->and(Lesson::query()->count())->toBe(60);
});

it('changes nothing when the package adds a module, drops one, or has one of another kind', function (string $difference) {
    $course = $this->course;
    $course->update(['description_es' => 'La descripción de antes.']);

    $message = match ($difference) {
        // Module 12 lost its number: the package's Module 12 is not installed.
        'added' => tap('Module 12 of the package is not installed.', fn () => $course->modules()->where('number', 12)->update(['number' => null])),
        // A Module 14 the package does not have.
        'dropped' => tap('Module 14 is installed but no longer in the package.', fn () => Module::factory()->for($course)->create(['number' => 14, 'kind' => 'phase', 'order' => 14])),
        'kind' => tap('Module 13 is installed as «phase», the package has «financials».', fn () => $course->modules()->where('number', 13)->update(['kind' => 'phase'])),
    };
    $modules = Module::query()->count();

    expect(fn () => (new CurriculumV2Seeder)->run())->toThrow(RuntimeException::class, $message);
    expect($course->fresh()->description_es)->toBe('La descripción de antes.')
        ->and(Module::query()->count())->toBe($modules)
        ->and(Lesson::query()->count())->toBe(60);
})->with(['added', 'dropped', 'kind']);

it('installs no second copy of the course when the package\'s course has lost its address', function () {
    // Changed in the database (the admin cannot): the package's modules are another address's now.
    DB::table('courses')->update(['slug' => 'otra-direccion']);

    expect(fn () => (new CurriculumV2Seeder)->run())->toThrow(RuntimeException::class, 'Another course holds the package\'s modules');
    expect(Course::query()->pluck('slug')->all())->toBe(['otra-direccion'])
        ->and(Module::query()->count())->toBe(13);
});

it('installs nothing beside modules that do not come from the package', function () {
    // An installed course its numbers were never given to.
    DB::table('modules')->update(['number' => null]);

    expect(fn () => (new CurriculumV2Seeder)->run())->toThrow(RuntimeException::class, 'has modules that do not come from the package');
    expect(Module::query()->count())->toBe(13)->and(Lesson::query()->count())->toBe(60);
});

it('leaves a run that stops half-way without a trace', function () {
    $this->course->update(['description_es' => 'La descripción de antes.']);
    $lesson = structureLesson('2.1');
    $lesson->update(['content_es' => 'El texto de antes.']);
    // The quizzes come last: the course and its texts were already written.
    Quiz::saving(fn () => throw new RuntimeException('Stopped half-way.'));

    expect(fn () => (new CurriculumV2Seeder)->run())->toThrow(RuntimeException::class, 'Stopped half-way.');

    expect($this->course->fresh()->description_es)->toBe('La descripción de antes.')
        ->and($lesson->fresh()->content_es)->toBe('El texto de antes.');
});

it('never deletes what the admin made beside the package, and leaves the course\'s sale to the owner', function () {
    $this->course->update(['status' => 'draft']);
    $extra = Module::factory()->for($this->course)->create(['title_es' => 'Un módulo del administrador']);
    $extraLesson = Lesson::factory()->for($extra)->create();
    $own = Lesson::factory()->for(structureModule(5))->create(['title_es' => 'Una lección del administrador']);
    $progress = LessonProgress::factory()->create(['lesson_id' => $extraLesson->id]);

    $this->seed(CurriculumV2Seeder::class);

    expect($this->course->fresh()->status)->toBe('draft')
        ->and($extra->fresh())->not->toBeNull()
        ->and($extraLesson->fresh())->not->toBeNull()
        ->and($progress->fresh())->not->toBeNull()
        ->and($own->fresh()->title_es)->toBe('Una lección del administrador')
        ->and(Module::query()->count())->toBe(14);
});

it('keeps every step and tick of a checklist when the package moves one step', function () {
    $this->seed(ChecklistSeeder::class);
    $module = structureModule(1);
    $package = CourseSource::fromConfig()->modules()[0]['checklist'];
    $items = $module->checklistItems()->orderBy('order')->get();
    // Installed with its first step last.
    foreach ($items as $index => $item) {
        $item->update(['order' => $index === 0 ? count($items) : $index]);
    }
    $student = User::factory()->create();
    $student->checkedChecklistItems()->attach($items->modelKeys());
    $ids = $items->pluck('id', 'text_es')->all();

    $this->seed(ChecklistSeeder::class);

    $after = $module->checklistItems()->orderBy('order')->get();
    expect($after->pluck('text_es')->all())->toBe($package)
        ->and($after->pluck('id', 'text_es')->all())->toEqual($ids)
        ->and($student->checkedChecklistItems()->count())->toBe(count($package));
});

it('leaves the checklists as they were when a run stops half-way', function () {
    $this->seed(ChecklistSeeder::class);
    $module = structureModule(1);
    // A step the package no longer has, ticked by a student, and one it adds.
    $dropped = ChecklistItem::factory()->create(['module_id' => $module->id, 'order' => 99, 'text_es' => 'Un paso que el paquete ya no tiene']);
    $module->checklistItems()->orderBy('order')->firstOrFail()->delete();
    $student = User::factory()->create();
    $student->checkedChecklistItems()->attach($dropped->id);
    ChecklistItem::creating(fn () => throw new RuntimeException('Stopped half-way.'));

    expect(fn () => (new ChecklistSeeder)->run())->toThrow(RuntimeException::class, 'Stopped half-way.');

    expect($dropped->fresh())->not->toBeNull()
        ->and($student->checkedChecklistItems()->pluck('checklist_items.id')->all())->toBe([$dropped->id]);
});

it('writes the provinces, Anexo A and the preview\'s films whole, or not at all', function (string $seeder, string $model, string $column) {
    $this->seed([ProvinceSeeder::class, $seeder]);
    $model::query()->update([$column => 'Lo de antes']);

    $saved = 0;
    $model::saving(function () use (&$saved): void {
        if (++$saved === 3) {
            throw new RuntimeException('Stopped half-way.');
        }
    });

    // The two rows before the one that failed go back too.
    expect(fn () => (new $seeder)->run())->toThrow(RuntimeException::class, 'Stopped half-way.')
        ->and($model::query()->pluck($column)->unique()->all())->toBe(['Lo de antes']);
})->with([
    'the provinces' => [ProvinceSeeder::class, Province::class, 'name_en'],
    'Anexo A' => [ProvinceGuideSeeder::class, ProvinceGuide::class, 'section_es'],
    'the films' => [PreviewVideoSeeder::class, Lesson::class, 'bunny_video_id'],
]);

it('numbers the installed course from its lessons\' headings, whatever order they are shown in', function () {
    $modules = $this->course->modules()->pluck('id', 'number')->sortKeys()->all();
    $lessons = Lesson::query()->pluck('id', 'number')->sortKeys()->all();
    structureSwap(structureModule(1), structureModule(2));
    structureSwap(structureLesson('1.1'), structureLesson('1.3'));
    // A course the admin built, its lessons headed like the package's.
    $copy = Module::factory()->for(Course::factory()->create())->create(['kind' => 'phase']);
    $copyLesson = Lesson::factory()->for($copy)->create(['title_es' => 'Lección 1.1 — Una copia']);
    DB::table('lessons')->update(['number' => null]);
    DB::table('modules')->update(['number' => null]);

    (require database_path('migrations/2026_12_16_110000_add_package_numbers_to_modules_and_lessons.php'))->backfill();

    expect($this->course->modules()->pluck('id', 'number')->sortKeys()->all())->toBe($modules)
        ->and(Lesson::query()->whereNotNull('number')->pluck('id', 'number')->sortKeys()->all())->toBe($lessons)
        ->and($copy->fresh()->number)->toBeNull()
        ->and($copyLesson->fresh()->number)->toBeNull();
});
