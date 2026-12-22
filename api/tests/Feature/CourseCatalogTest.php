<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;

it('lists only published courses', function () {
    Course::factory()->create(['slug' => 'published-course']);
    Course::factory()->draft()->create(['slug' => 'draft-course']);

    $this->getJson('/api/courses')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'published-course');
});

it('returns 404 for a draft course by slug', function () {
    Course::factory()->draft()->create(['slug' => 'secret-draft']);

    $this->getJson('/api/courses/secret-draft')->assertNotFound();
});

it('returns the english title when Accept-Language is en', function () {
    Course::factory()->create([
        'slug' => 'bilingual-course',
        'title_es' => 'Título en español',
        'title_en' => 'English title',
    ]);

    $this->getJson('/api/courses', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.0.title', 'English title');

    $this->getJson('/api/courses/bilingual-course', ['Accept-Language' => 'es'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Título en español');
});

it('computes lessons_count and total_duration_seconds across modules', function () {
    $course = Course::factory()->create();
    $moduleA = Module::factory()->for($course)->create(['order' => 1]);
    $moduleB = Module::factory()->for($course)->create(['order' => 2]);

    Lesson::factory()->for($moduleA)->create(['order' => 1, 'duration_seconds' => 600]);
    Lesson::factory()->for($moduleA)->create(['order' => 2, 'duration_seconds' => 900]);
    Lesson::factory()->for($moduleB)->create(['order' => 1, 'duration_seconds' => 300]);

    $this->getJson('/api/courses')
        ->assertOk()
        ->assertJsonPath('data.0.lessons_count', 3)
        ->assertJsonPath('data.0.total_duration_seconds', 1800);
});

it('shows a published course with ordered modules, lessons and is_enrolled false for guests', function () {
    $course = Course::factory()->create(['slug' => 'detail-course']);
    $module = Module::factory()->for($course)->create(['order' => 1, 'title_es' => 'Module un']);
    Lesson::factory()->for($module)->freePreview()->create(['order' => 1, 'title_es' => 'Lección uno']);

    $this->getJson('/api/courses/detail-course')
        ->assertOk()
        ->assertJsonPath('data.is_enrolled', false)
        ->assertJsonPath('data.modules.0.title', 'Module un')
        ->assertJsonPath('data.modules.0.lessons.0.title', 'Lección uno')
        ->assertJsonPath('data.modules.0.lessons.0.is_free_preview', true);
});

it('never puts a lesson\'s text, video or attachments in the public course page, a free one\'s included', function () {
    $course = Course::factory()->create(['slug' => 'curso-publico']);
    $module = Module::factory()->for($course)->create(['order' => 1]);
    $paid = [
        'content_es' => 'TEXTO DE PAGO de la lección', 'content_en' => 'PAID TEXT of the lesson',
        'key_points_es' => ['PUNTO DE PAGO'], 'bunny_video_id' => 'video-de-pago',
        'bunny_video_ids' => ['en' => 'paid-video-en'], 'attachments' => [['name' => 'Anexo', 'path' => 'privado/anexo.pdf']],
    ];
    Lesson::factory()->for($module)->create(['order' => 1] + $paid);
    Lesson::factory()->for($module)->freePreview()->create(['order' => 2] + $paid);
    $student = moduleOwner($module);

    foreach ([null, $student] as $viewer) {
        foreach (['es', 'en'] as $locale) {
            $request = $viewer === null ? $this : $this->actingAs($viewer);
            $response = $request->getJson('/api/courses/curso-publico', ['Accept-Language' => $locale])->assertOk();

            // The outline only: what each lesson is called, how long it is, whether it is a sample.
            foreach ($response->json('data.modules.0.lessons') as $lesson) {
                expect(array_keys($lesson))->toEqualCanonicalizing(['id', 'order', 'title', 'duration_seconds', 'is_free_preview']);
            }
            expect($response->getContent())->not->toContain('DE PAGO')->not->toContain('PAID')
                ->not->toContain('paid-video')->not->toContain('video-de-pago')->not->toContain('privado/anexo.pdf');
        }
    }
});

it('marks is_enrolled true for an enrolled user', function () {
    $user = User::factory()->create();
    $course = Course::factory()->create(['slug' => 'enrolled-course']);
    Enrollment::factory()->for($user)->for($course)->create();

    $this->actingAs($user)
        ->getJson('/api/courses/enrolled-course')
        ->assertOk()
        ->assertJsonPath('data.is_enrolled', true);
});

it('keeps is_enrolled false for a user whose enrollment expired', function () {
    $user = User::factory()->create();
    $course = Course::factory()->create(['slug' => 'expired-course']);
    Enrollment::factory()->for($user)->for($course)->create(['expires_at' => now()->subDay()]);

    $this->actingAs($user)
        ->getJson('/api/courses/expired-course')
        ->assertOk()
        ->assertJsonPath('data.is_enrolled', false);
});

it('counts every quiz question of a course, the final exam included, for the sales page', function () {
    $course = Course::factory()->create(['slug' => 'assessed-course']);
    Quiz::factory()->forModule(Module::factory()->for($course)->create(['order' => 1]))->create();
    Quiz::factory()->forModule(Module::factory()->for($course)->create(['order' => 2]))
        ->create(['questions' => array_slice(Quiz::factory()->make()->questions, 0, 3)]);

    $this->getJson('/api/courses/assessed-course')
        ->assertOk()
        ->assertJsonPath('data.questions_count', 7)
        ->assertJsonPath('data.has_final_exam', false);

    Quiz::factory()->finalExam($course)->create();

    $this->getJson('/api/courses/assessed-course')
        ->assertJsonPath('data.questions_count', 11)
        ->assertJsonPath('data.has_final_exam', true);
});
