<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * The shape that separates the two access rules the player applies:
 * PLAYABLE (module owned OR lesson is a free preview) and OWNED (module
 * bought). Module 1 is owned, module 2 is not — everything below is about one
 * of those rules being read where the other one belongs.
 *
 * @return array{0: Course, 1: Module, 2: Module, 3: User}
 */
function contentGateCourse(): array
{
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 90000]);

    $owned = Module::factory()->for($course)->create(['order' => 1, 'price_eur' => 12000]);
    $locked = Module::factory()->for($course)->create(['order' => 2, 'price_eur' => 12000]);

    $student = User::factory()->create();
    Enrollment::factory()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'module_id' => $owned->id,
    ]);

    return [$course->fresh(), $owned, $locked, $student];
}

it('empties every carrier of the written curriculum in a locked lesson', function () {
    [$course, $owned, $locked, $student] = contentGateCourse();

    $paid = Lesson::factory()->for($locked)->create([
        'order' => 1,
        'content_es' => 'El plan financiero completo de una promoción sobre plano.',
        'key_points_es' => ['Garantie CGCI obligatoire', 'Apport minimum de 30 %'],
    ]);
    $paid->contentBlocks()->create([
        'order' => 1,
        'type' => 'legal',
        'body_es' => 'Ley 38/1999, de 5 de noviembre, de Ordenación de la Edificación.',
    ]);

    $preview = Lesson::factory()->freePreview()->for($locked)->create([
        'order' => 2,
        'content_es' => 'Ce que couvre ce module.',
        'key_points_es' => ['Aperçu offert'],
    ]);
    $preview->contentBlocks()->create([
        'order' => 1,
        'type' => 'text',
        'body_es' => 'Extrait offert.',
    ]);

    $modules = collect(
        $this->actingAs($student)->getJson("/api/courses/{$course->slug}/learn")->assertOk()->json('data.modules')
    );

    $lockedPayload = $modules->firstWhere('id', $locked->id);
    $lessons = collect($lockedPayload['lessons']);
    $paidPayload = $lessons->firstWhere('id', $paid->id);
    $previewPayload = $lessons->firstWhere('id', $preview->id);

    // The paid lesson is teased by title and duration only. `is_locked` alone
    // is a hint to the UI, not a gate: the payload must carry nothing to leak.
    expect($paidPayload['is_locked'])->toBeTrue()
        ->and($paidPayload['title'])->toBe($paid->title_es)
        ->and($paidPayload['content'])->toBeNull()
        ->and($paidPayload['key_points'])->toBe([])
        ->and($paidPayload['blocks'])->toBe([]);

    // Its text is refused on its own address too.
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$paid->id}/content")->assertForbidden();

    // ...while the free preview sitting in the SAME locked module keeps its
    // content, so the gate stays playability and never collapses into
    // ownership — which would silently take the teaser away.
    expect($previewPayload['is_locked'])->toBeFalse();

    $previewContent = $this->actingAs($student)
        ->getJson("/api/courses/{$course->slug}/lessons/{$preview->id}/content")->assertOk()->json('data');

    expect($previewContent['content_html'])->toContain('Ce que couvre ce module.')
        ->and($previewContent['key_points'])->toBe(['Aperçu offert'])
        ->and(collect($previewContent['blocks'])->pluck('body')->all())->toBe(['Extrait offert.']);

    // Nothing of the paid lesson survives anywhere under the locked module.
    $json = json_encode($lockedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    expect($json)->not->toContain('El plan financiero completo')
        ->and($json)->not->toContain('Garantie CGCI')
        ->and($json)->not->toContain('Ley 38/1999');
});

it('refuses the attachments of a free-preview lesson inside an unowned module', function () {
    config([
        'services.bunny.library_id' => '123456',
        'services.bunny.token_key' => 'test-token-key',
        'services.bunny.embed_ttl' => 14400,
    ]);
    Storage::fake('local');

    [$course, $owned, $locked, $student] = contentGateCourse();

    $preview = Lesson::factory()->freePreview()->for($locked)->create([
        'order' => 1,
        'attachments' => [['name' => 'Modele-contrat-VSP.pdf', 'path' => 'lessons/attachments/vsp.pdf']],
    ]);
    $ownedLesson = Lesson::factory()->for($owned)->create([
        'order' => 1,
        'attachments' => [['name' => 'Checklist-obra.pdf', 'path' => 'lessons/attachments/obra.pdf']],
    ]);

    Storage::disk('local')->put('lessons/attachments/vsp.pdf', 'paid attachment body');
    Storage::disk('local')->put('lessons/attachments/obra.pdf', 'owned attachment body');

    // Playable and paid at once: the video streams, the file does not. A free
    // preview is a taste of the lesson, not a key to the module's deliverables.
    $this->actingAs($student)->getJson("/api/lessons/{$preview->id}/playback")->assertOk();
    $this->actingAs($student)->getJson("/api/lessons/{$preview->id}/attachments/0")->assertForbidden();

    // The same student's own module hands its file over normally, so the 403
    // above is about ownership and not about the fixture.
    $this->actingAs($student)->get("/api/lessons/{$ownedLesson->id}/attachments/0")
        ->assertOk()
        ->assertDownload('Checklist-obra.pdf');

    // The gate runs before the index lookup, so an out-of-range index on an
    // unowned lesson answers 403 and cannot be used to probe what exists.
    $this->actingAs($student)->getJson("/api/lessons/{$preview->id}/attachments/9")->assertForbidden();

    // The player payload agrees: the count teases, the filename stays back.
    $modules = collect(
        $this->actingAs($student)->getJson("/api/courses/{$course->slug}/learn")->assertOk()->json('data.modules')
    );
    $lockedPayload = $modules->firstWhere('id', $locked->id);
    $previewPayload = collect($lockedPayload['lessons'])->firstWhere('id', $preview->id);

    expect($previewPayload['attachments'])->toBe([])
        ->and($previewPayload['attachments_count'])->toBe(1)
        ->and(json_encode($lockedPayload))->not->toContain('Modele-contrat-VSP.pdf');
});

it('keeps a paid lesson of a module not bought from a student of another module: no film, no progress, no completion', function () {
    config(['services.bunny.library_id' => '123456', 'services.bunny.token_key' => 'test-token-key']);
    [, $owned, $locked, $student] = contentGateCourse();
    $mine = Lesson::factory()->for($owned)->create(['bunny_video_id' => 'vid-mine']);
    $paid = Lesson::factory()->for($locked)->create(['bunny_video_id' => 'vid-paid']);

    $this->actingAs($student)->getJson("/api/lessons/{$mine->id}/playback")->assertOk();

    $this->actingAs($student)->getJson("/api/lessons/{$paid->id}/playback")->assertForbidden()->assertDontSee('vid-paid');
    $this->actingAs($student)->postJson("/api/lessons/{$paid->id}/progress", ['position_seconds' => 30])->assertForbidden();
    $this->actingAs($student)->postJson("/api/lessons/{$paid->id}/complete")->assertForbidden();

    expect(LessonProgress::query()->where('lesson_id', $paid->id)->exists())->toBeFalse();
});

it('serves module-level legal and expert-tip blocks only to owners', function () {
    [$course, $owned, $locked, $student] = contentGateCourse();

    foreach ([$owned, $locked] as $module) {
        $module->contentBlocks()->create([
            'order' => 1,
            'type' => 'legal',
            'body_es' => 'Ley 38/1999 — disposición adicional primera.',
        ]);
        $module->contentBlocks()->create([
            'order' => 2,
            'type' => 'expert_tip',
            'body_es' => 'No firme nunca antes de obtener la licencia de obras.',
        ]);
    }

    // A free-preview lesson makes the locked module partly playable — the
    // MODULE-level blocks must still follow ownership regardless.
    Lesson::factory()->freePreview()->for($locked)->create(['order' => 1]);

    $modules = collect(
        $this->actingAs($student)->getJson("/api/courses/{$course->slug}/learn")->assertOk()->json('data.modules')
    );

    $ownedPayload = $modules->firstWhere('id', $owned->id);
    $lockedPayload = $modules->firstWhere('id', $locked->id);

    // The outline names the owned module's blocks without their text…
    expect(collect($ownedPayload['blocks'])->pluck('type')->all())->toBe(['legal', 'expert_tip'])
        ->and(collect($ownedPayload['blocks'])->pluck('body')->filter()->all())->toBe([])
        ->and($lockedPayload['blocks'])->toBe([]);

    // …which comes with the module's own content, for its owner only.
    $ownedContent = $this->actingAs($student)
        ->getJson("/api/courses/{$course->slug}/modules/{$owned->id}/content")->assertOk()->json('data');
    $lockedContent = $this->actingAs($student)
        ->getJson("/api/courses/{$course->slug}/modules/{$locked->id}/content")->assertOk()->json('data');

    expect(collect($ownedContent['blocks'])->pluck('body')->all())
        ->toContain('Ley 38/1999 — disposición adicional primera.')
        ->and($lockedContent['blocks'])->toBe([])
        ->and(json_encode($lockedContent))->not->toContain('No firme nunca');

    // partner_slot is not the only block type the lock has to cover: the
    // statutory references and the practitioner advice are paid content too.
    $json = json_encode($lockedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    expect($json)->not->toContain('Ley 38/1999')
        ->and($json)->not->toContain('licencia de obras');
});

it('reads a module\'s texts only through its own course', function () {
    [$course, , , $student] = contentGateCourse();
    [$other, $otherModule] = contentGateCourse();
    // Even for one of its owners, through a course that is not the module's.
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $other->id, 'module_id' => $otherModule->id]);

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$otherModule->id}/content")->assertNotFound();
    $this->actingAs($student)->getJson("/api/courses/{$other->slug}/modules/{$otherModule->id}/content")->assertOk();
});

it('lets a visitor read the text of a free-preview lesson, and no other', function () {
    [$course, $owned, $locked] = contentGateCourse();
    $preview = Lesson::factory()->freePreview()->for($locked)->create(['order' => 1, 'content_es' => "## Paso 1\n\nDefine el producto."]);
    $paid = Lesson::factory()->for($locked)->create(['order' => 2, 'content_es' => 'Texto de pago']);

    // A guest, no session: the sample reads as the student will read it.
    $this->getJson("/api/lessons/{$preview->id}/preview")
        ->assertOk()
        ->assertJsonPath('data.content_locale', 'es')
        ->assertJsonPath('data.content_html', fn (string $html) => str_contains($html, '<h2>Paso 1</h2>'));

    // Every other lesson is not a preview, for a guest as for anyone.
    $this->getJson("/api/lessons/{$paid->id}/preview")->assertNotFound()->assertDontSee('Texto de pago');

    // A preview of an unpublished course is not on sale, so not a sample either.
    $course->update(['status' => 'draft']);
    $this->getJson("/api/lessons/{$preview->id}/preview")->assertNotFound();
});
