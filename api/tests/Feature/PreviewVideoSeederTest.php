<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Support\Course\CourseSource;
use Database\Seeders\PreviewVideoSeeder;

/*
 * The preview's lesson films (curso/4_videos): each on the lesson its heading names in the
 * package's index, with its length; a lesson that is not there is left alone.
 */

it('puts each film of the package on the lesson its heading names, with its length', function () {
    $course = Course::factory()->create();
    $modules = [];
    $lessons = [];
    foreach (PreviewVideoSeeder::films() as $film) {
        $modules[$film['module']] ??= Module::factory()->create(['course_id' => $course->id, 'kind' => 'phase', 'order' => $film['module'], 'number' => $film['module']]);
        $lessons[$film['title']] = Lesson::factory()->create(['module_id' => $modules[$film['module']]->id, 'order' => count($lessons) + 1, 'number' => CourseSource::lessonNumber($film['title']), 'title_es' => $film['title'], 'bunny_video_id' => null, 'duration_seconds' => 0]);
    }
    // Module 3 has no film yet.
    $third = Module::factory()->create(['course_id' => $course->id, 'kind' => 'phase', 'order' => 3, 'number' => 3]);
    $untouched = Lesson::factory()->create(['module_id' => $third->id, 'order' => 1, 'number' => '3.1', 'title_es' => 'Lección 3.1 — Otra', 'bunny_video_id' => null]);

    (new PreviewVideoSeeder)->run();

    expect(array_keys($modules))->toBe([1, 2]);
    expect($lessons['Lección 1.1 — Define el producto y encuentra el solar']->fresh())
        ->bunny_video_id->toBe('CONSTRUYE_M1_L1.1')
        ->duration_seconds->toBe(230);
    expect($lessons['Lección 1.4 — La compra: forma, fiscalidad y sociedad']->fresh())
        ->bunny_video_id->toBe('CONSTRUYE_M1_L1.4')
        ->duration_seconds->toBe(187);
    expect($lessons['Lección 2.5 — Negociación, estructura y aprobación de la inversión']->fresh())
        ->bunny_video_id->toBe('CONSTRUYE_M2_L2.5')
        ->duration_seconds->toBe(176);
    expect(Lesson::query()->whereNotNull('bunny_video_id')->count())->toBe(9)
        ->and($untouched->fresh()->bunny_video_id)->toBeNull();
});

it('puts each film on the lesson of its number, wherever its module is shown', function () {
    $course = Course::factory()->create();
    $modules = [];
    foreach (PreviewVideoSeeder::films() as $film) {
        // Module 1 shown second, Module 2 first.
        $modules[$film['module']] ??= Module::factory()->create(['course_id' => $course->id, 'kind' => 'phase', 'number' => $film['module'], 'order' => 3 - $film['module']]);
        Lesson::factory()->create(['module_id' => $modules[$film['module']]->id, 'number' => CourseSource::lessonNumber($film['title']), 'title_es' => $film['title'], 'bunny_video_id' => null]);
    }

    (new PreviewVideoSeeder)->run();

    expect(Lesson::query()->where('number', '1.1')->value('bunny_video_id'))->toBe('CONSTRUYE_M1_L1.1')
        ->and(Lesson::query()->where('number', '2.1')->value('bunny_video_id'))->toBe('CONSTRUYE_M2_L2.1')
        ->and(Lesson::query()->whereNull('bunny_video_id')->count())->toBe(0);
});
