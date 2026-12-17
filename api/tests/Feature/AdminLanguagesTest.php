<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Partner;
use App\Models\User;
use App\Support\Course\CourseTranslation;

/*
 * The admin writes the texts students read in six languages. A partner's
 * description and its note beside a module are the owner's, in every one of
 * them. A course the admin built is his in every language too; the
 * instructor's course is translated in its files (traducciones/), loaded at
 * every deploy: the admin reads those translations and corrects the file.
 */

it('writes and reads a partner\'s description and its note in every language', function () {
    $admin = User::factory()->admin()->create();
    $module = Module::factory()->create();

    $created = $this->actingAs($admin)->postJson('/api/admin/partners', [
        'name' => 'Notaría Pérez',
        'category' => Partner::CATEGORIES[0],
        'description_es' => 'Escrituras de obra nueva.',
        'description_fr' => 'Actes de déclaration d\'ouvrage neuf.',
        'description_ar' => 'عقود التصريح بالبناء الجديد.',
        'description_uk' => 'Акти про нове будівництво.',
        'is_national' => true,
    ])->assertCreated();
    $partner = Partner::query()->findOrFail($created->json('data.id'));

    expect($created->json('data'))->toMatchArray(['description_fr' => 'Actes de déclaration d\'ouvrage neuf.', 'description_ru' => null])
        ->and($partner->description_ar)->toBe('عقود التصريح بالبناء الجديد.');

    $this->actingAs($admin)->putJson("/api/admin/partners/{$partner->id}", [
        'name' => 'Notaría Pérez', 'category' => $partner->category, 'description_ru' => 'Акты о новом строительстве.',
    ])->assertOk()->assertJsonPath('data.description_ru', 'Акты о новом строительстве.');

    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}/partners", ['partners' => [
        ['partner_id' => $partner->id, 'note_es' => 'Pide la cita con 15 días.', 'note_ru' => 'Запишитесь за 15 дней.', 'note_ar' => 'احجز قبل 15 يومًا.'],
    ]])->assertOk()->assertJsonPath('data.0.note_ru', 'Запишитесь за 15 дней.');

    expect($module->partners()->first()->pivot->note_ar)->toBe('احجز قبل 15 يومًا.');
    $this->actingAs($admin)->getJson("/api/admin/courses/{$module->course_id}")
        ->assertJsonPath('data.modules.0.partners.0.note_ru', 'Запишитесь за 15 дней.')
        ->assertJsonPath('data.modules.0.partners.0.note_uk', null);
});

it('takes a course the admin built in every language', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create();
    $module = Module::factory()->create(['course_id' => $course->id]);
    $lesson = Lesson::factory()->create(['module_id' => $module->id]);

    $this->actingAs($admin)->putJson("/api/admin/courses/{$course->id}", [
        'title_es' => 'Centros de datos', 'title_fr' => 'Centres de données', 'description_uk' => 'Курс про центри обробки даних.', 'price_eur' => 300,
    ])->assertOk()->assertJsonPath('data.title_fr', 'Centres de données')->assertJsonPath('data.locales_from_files', []);
    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}", ['title_es' => 'El terreno', 'title_ar' => 'الأرض'])
        ->assertOk()->assertJsonPath('data.title_ar', 'الأرض');
    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'La red', 'title_ru' => 'Сеть', 'content_ru' => 'Подключение к сети.'])
        ->assertOk()->assertJsonPath('data.content_ru', 'Подключение к сети.');

    expect($course->fresh()->description_uk)->toBe('Курс про центри обробки даних.')
        ->and($lesson->fresh()->title_ru)->toBe('Сеть');
});

it('leaves the translations of the instructor\'s course to its files, and shows them', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['title_fr' => 'Promotion immobilière']);
    $module = Module::factory()->create(['course_id' => $course->id, 'number' => 4, 'title_fr' => 'Permis']);
    $lesson = Lesson::factory()->create(['module_id' => $module->id, 'number' => '4.1', 'content_ru' => 'Текст.']);
    $files = CourseTranslation::available();
    expect($files)->toContain('fr', 'ru');

    // Read, with the languages that come from the files…
    $shown = $this->actingAs($admin)->getJson("/api/admin/courses/{$course->id}")->assertOk();
    expect($shown->json('data.title_fr'))->toBe('Promotion immobilière')
        ->and($shown->json('data.locales_from_files'))->toBe($files)
        ->and($shown->json('data.modules.0.locales_from_files'))->toBe($files)
        ->and($shown->json('data.modules.0.lessons.0.locales_from_files'))->toBe($files)
        ->and($shown->json('data.modules.0.lessons.0.content_ru'))->toBe('Текст.');

    // …never written here: the next deploy would load the file over it.
    $refused = __('This translation of the instructor\'s course comes from its translation files, loaded at every deploy: a correction goes in the file.');
    $this->actingAs($admin)->putJson("/api/admin/courses/{$course->id}", ['title_es' => $course->title_es, 'title_fr' => 'Autre', 'price_eur' => 499])
        ->assertUnprocessable()->assertJsonPath('errors.title_fr.0', $refused);
    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}", ['title_es' => 'Licencias', 'title_ru' => 'Лицензии'])
        ->assertUnprocessable()->assertJsonValidationErrors('title_ru');
    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'Lección 4.1', 'content_en' => 'Text.'])
        ->assertUnprocessable()->assertJsonValidationErrors('content_en');

    // The Spanish is the admin's to correct; a translation sent blank is
    // left as the file has it, never cleared.
    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'Lección 4.1 — La licencia', 'content_ru' => null, 'title_fr' => ''])
        ->assertOk()->assertJsonPath('data.content_ru', 'Текст.');
    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}", ['title_es' => 'Licencias', 'title_fr' => null])->assertOk();
    expect($lesson->fresh())->title_es->toBe('Lección 4.1 — La licencia')->content_ru->toBe('Текст.')
        ->and($module->fresh()->title_fr)->toBe('Permis');
});
