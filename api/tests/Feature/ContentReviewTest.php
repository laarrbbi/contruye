<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Support\Course\CourseSource;

/*
 * `php artisan content:review` writes, for the instructor, every passage still
 * marked «pendiente de validar» and what each language lacks. It reads the
 * package's course, names its modules as the course does, and reports the
 * translations as they are.
 */

it('reviews the package\'s course, names its modules as the course does and counts what each language lacks', function () {
    // Another course made first: the report is not about it.
    $other = Module::factory()->create(['description_es' => 'OTRO CURSO, pendiente de validar.']);
    $course = Course::factory()->create(['slug' => CourseSource::COURSE_SLUG]);
    $licences = Module::factory()->create([
        'course_id' => $course->id, 'number' => 4, 'order' => 1, 'title_es' => 'Licencias',
        'title_en' => 'Licences', 'title_fr' => 'Licences',
    ]);
    Lesson::factory()->create([
        'module_id' => $licences->id, 'number' => '4.1', 'title_es' => 'Lección 4.1 — La licencia',
        'content_es' => 'El plazo está pendiente de validar.', 'title_en' => 'Lesson 4.1', 'content_en' => 'The term.',
    ]);
    Lesson::factory()->create(['module_id' => $licences->id, 'number' => '4.2', 'title_es' => 'Lección 4.2', 'content_es' => 'Texto.']);
    // A lesson with no text of its own (a video): no text is missing in any language.
    Lesson::factory()->create(['module_id' => $licences->id, 'number' => '4.3', 'title_es' => 'Lección 4.3', 'content_es' => null]);
    Module::factory()->create([
        'course_id' => $course->id, 'number' => Module::FINANCIALS_NUMBER, 'order' => 2, 'kind' => Module::KIND_FINANCIALS,
        'title_es' => 'Financials — extra', 'description_es' => 'Una cifra por confirmar.',
    ]);
    $path = storage_path('framework/testing/content-review-'.uniqid().'.md');

    try {
        $this->artisan('content:review', ['--path' => $path])->assertSuccessful();
        $report = (string) file_get_contents($path);
    } finally {
        @unlink($path);
    }

    expect($report)->toContain('**2 pasaje(s)** pendientes')
        ->toContain("## Módulo 4 — Licencias\n")
        ->toContain("## Financials — extra\n")
        ->toContain('El plazo está pendiente de validar.')
        ->not->toContain('OTRO CURSO')
        ->not->toContain('Fase')
        ->not->toContain('solo en español')
        // en: every title but Financials' and two lessons', one text of the two there are.
        ->toContain('| en | 1 de 2 | 2 de 3 | 1 de 2 |')
        ->toContain('| fr | 1 de 2 | 3 de 3 | 2 de 2 |')
        ->toContain('| uk | 2 de 2 | 3 de 3 | 2 de 2 |');
    expect($other->course->slug)->not->toBe(CourseSource::COURSE_SLUG);
});

it('says so when the package\'s course is not installed', function () {
    Course::factory()->create();

    $this->artisan('content:review', ['--path' => storage_path('framework/testing/never.md')])
        ->expectsOutputToContain(CourseSource::COURSE_SLUG)
        ->assertFailed();
});
