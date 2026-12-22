<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;

it('lists courses with raw fields and counts for admins', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->draft()->create(['title_en' => 'Draft course']);
    $module = Module::factory()->for($course)->create(['order' => 1]);
    Lesson::factory()->for($module)->count(2)->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/courses')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title_en', 'Draft course')
        ->assertJsonPath('data.0.status', 'draft')
        ->assertJsonPath('data.0.modules_count', 1)
        ->assertJsonPath('data.0.lessons_count', 2)
        ->assertJsonPath('data.0.enrollments_count', 0);
});

it('creates a course with an auto-generated slug from title_es', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->postJson('/api/admin/courses', [
            'title_es' => 'Promoción de Viviendas Completa',
            'title_en' => 'Complete Housing Development',
            'price_eur' => 250,
        ])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'promocion-de-viviendas-completa')
        ->assertJsonPath('data.title_en', 'Complete Housing Development')
        ->assertJsonPath('data.status', 'draft');

    // Created: the course is read back where the answer says.
    $response->assertHeader('Location', url('/api/admin/courses/'.$response->json('data.id')));
    $this->actingAs($admin)->getJson($response->headers->get('Location'))->assertOk()
        ->assertJsonPath('data.slug', 'promocion-de-viviendas-completa');

    $this->assertDatabaseHas('courses', [
        'slug' => 'promocion-de-viviendas-completa',
        'price_eur' => 250,
    ]);
});

it('gives each new course the address of its title, numbered when the title is taken', function () {
    $admin = User::factory()->admin()->create();
    $create = fn () => $this->actingAs($admin)->postJson('/api/admin/courses', ['title_es' => 'Curso de Obra Nueva', 'price_eur' => 100])
        ->assertCreated()->json('data.slug');

    expect([$create(), $create(), $create()])->toBe(['curso-de-obra-nueva', 'curso-de-obra-nueva-2', 'curso-de-obra-nueva-3']);
});

it('creates a course with an explicit slug and status', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/courses', [
            'title_es' => 'Curso publicado',
            'title_en' => 'Published course',
            'slug' => 'mi-slug-propio',
            'price_eur' => 60,
            'status' => 'published',
        ])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'mi-slug-propio')
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.price_eur', 60);
});

it('shows a course with nested modules and lessons including raw fields', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    $module = Module::factory()->for($course)->create(['order' => 1]);
    Lesson::factory()->for($module)->create([
        'order' => 1,
        'bunny_video_id' => 'video-abc-123',
        'attachments' => [['name' => 'Support', 'path' => 'attachments/support.pdf']],
    ]);

    $this->actingAs($admin)
        ->getJson("/api/admin/courses/{$course->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $course->id)
        ->assertJsonPath('data.modules.0.order', 1)
        ->assertJsonPath('data.modules.0.lessons.0.bunny_video_id', 'video-abc-123')
        ->assertJsonPath('data.modules.0.lessons.0.attachments.0.name', 'Support');
});

it('updates a course keeping its own slug', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->draft()->create(['slug' => 'mi-curso']);

    $this->actingAs($admin)
        ->putJson("/api/admin/courses/{$course->id}", [
            'title_es' => 'Nuevo título',
            'title_en' => 'New title',
            'slug' => 'mi-curso',
            'price_eur' => 300,
            'status' => 'published',
        ])
        ->assertOk()
        ->assertJsonPath('data.title_es', 'Nuevo título')
        ->assertJsonPath('data.status', 'published');

    $this->assertDatabaseHas('courses', [
        'id' => $course->id,
        'title_es' => 'Nuevo título',
        'status' => 'published',
    ]);
});

it('rejects an update whose slug belongs to another course', function () {
    $admin = User::factory()->admin()->create();
    Course::factory()->create(['slug' => 'taken-slug']);
    $course = Course::factory()->create(['slug' => 'my-slug']);

    $this->actingAs($admin)
        ->putJson("/api/admin/courses/{$course->id}", [
            'title_es' => 'Título',
            'title_en' => 'Title',
            'slug' => 'taken-slug',
            'price_eur' => 10,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('deletes a course', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();

    $this->actingAs($admin)
        ->deleteJson("/api/admin/courses/{$course->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('courses', ['id' => $course->id]);
});

it('creates a course with no English title yet, but never without a Spanish one', function () {
    $admin = User::factory()->admin()->create();

    // The material is authored in Spanish; English is a translation to come.
    $this->actingAs($admin)
        ->postJson('/api/admin/courses', [
            'title_es' => 'Sin título en inglés',
            'price_eur' => 50,
        ])
        ->assertCreated()
        ->assertJsonPath('data.title_en', null);

    $this->actingAs($admin)
        ->postJson('/api/admin/courses', [
            'title_en' => 'English only',
            'price_eur' => 50,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title_es']);
});
