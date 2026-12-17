<?php

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;

beforeEach(function () {
    config([
        'services.bunny.library_id' => '123456',
        'services.bunny.token_key' => 'test-token-key',
        'services.bunny.embed_ttl' => 14400,
    ]);
});

it('lets a guest play a free preview lesson with a signed embed url', function () {
    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => 'vid-free-123']);

    $response = $this->getJson("/api/lessons/{$lesson->id}/playback")->assertOk();

    $data = $response->json('data');

    expect($data['url'])->toContain('/embed/123456/vid-free-123')
        ->and($data['watermark'])->toBeNull()
        ->and($data['expires_at'])->not->toBeNull();

    parse_str((string) parse_url($data['url'], PHP_URL_QUERY), $query);

    expect($query['token'])->toMatch('/^[0-9a-f]{64}$/')
        ->and(ctype_digit($query['expires']))->toBeTrue()
        ->and((int) $query['expires'])->toBeGreaterThan(now()->timestamp);
});

it('signs the token as sha256(key . videoId . expires)', function () {
    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => 'vid-sign-me']);

    $url = $this->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertOk()
        ->json('data.url');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($query['token'])
        ->toBe(hash('sha256', 'test-token-key'.'vid-sign-me'.$query['expires']));
});

it('plays a preview only of a published course, as its text is shown', function () {
    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => 'vid-draft']);
    $lesson->module->course->update(['status' => 'draft']);

    $this->getJson("/api/lessons/{$lesson->id}/preview")->assertNotFound();
    $this->getJson("/api/lessons/{$lesson->id}/playback")->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson("/api/lessons/{$lesson->id}/playback")->assertForbidden();
    // The admin who writes the course still plays it (a new reader: the guard keeps the last one).
    $this->app['auth']->forgetGuards();
    $this->actingAs(User::factory()->admin()->create())->getJson("/api/lessons/{$lesson->id}/playback")->assertOk();
});

it('returns 401 for a guest on a paid lesson', function () {
    $lesson = Lesson::factory()->create(['bunny_video_id' => 'vid-paid-1']);

    $this->getJson("/api/lessons/{$lesson->id}/playback")->assertUnauthorized();
});

it('returns 403 for an authenticated user who is not enrolled', function () {
    $user = User::factory()->create();
    $lesson = Lesson::factory()->create(['bunny_video_id' => 'vid-paid-2']);

    $this->actingAs($user)
        ->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertForbidden();
});

it('lets an enrolled user play a paid lesson with their email as watermark', function () {
    $user = User::factory()->create();
    $lesson = Lesson::factory()->create(['bunny_video_id' => 'vid-paid-3']);
    Enrollment::factory()->for($user)->for($lesson->module->course)->create();

    $this->actingAs($user)
        ->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertOk()
        ->assertJsonPath('data.watermark', $user->email);
});

it('lets an admin play a paid lesson without an enrollment', function () {
    $admin = User::factory()->admin()->create();
    $lesson = Lesson::factory()->create(['bunny_video_id' => 'vid-paid-4']);

    $this->actingAs($admin)
        ->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertOk()
        ->assertJsonPath('data.watermark', $admin->email);
});

it('returns 503 when the bunny token key is not configured', function () {
    config(['services.bunny.token_key' => '']);

    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => 'vid-503-a']);

    // Pinned to Spanish: the point here is the 503, and the message is
    // localized — the test client's own Accept-Language would pick English.
    $this->withHeader('Accept-Language', 'es')
        ->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertStatus(503)
        ->assertJsonPath('message', 'La reproducción de vídeo no está disponible temporalmente. Inténtalo de nuevo más tarde.');
});

it('returns 503 when the bunny library id is not configured', function () {
    config(['services.bunny.library_id' => null]);

    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => 'vid-503-b']);

    // Pinned to Spanish: the point here is the 503, and the message is
    // localized — the test client's own Accept-Language would pick English.
    $this->withHeader('Accept-Language', 'es')
        ->getJson("/api/lessons/{$lesson->id}/playback")
        ->assertStatus(503)
        ->assertJsonPath('message', 'La reproducción de vídeo no está disponible temporalmente. Inténtalo de nuevo más tarde.');
});

it('returns 404 for a lesson without a bunny video id', function () {
    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => null]);

    $this->getJson("/api/lessons/{$lesson->id}/playback")->assertNotFound();
});

it('plays the video in the student\'s language, and the Spanish one where there is none', function () {
    $lesson = Lesson::factory()->freePreview()->create([
        'bunny_video_id' => 'vid-es',
        'bunny_video_ids' => ['fr' => 'vid-fr', 'ar' => 'vid-ar'],
    ]);

    $fr = $this->getJson("/api/lessons/{$lesson->id}/playback", ['Accept-Language' => 'fr'])->assertOk();
    expect($fr->json('data.url'))->toContain('/embed/123456/vid-fr')
        ->and($fr->json('data.locale'))->toBe('fr');

    // No Russian version: the Spanish video, and the player is told so.
    $ru = $this->getJson("/api/lessons/{$lesson->id}/playback", ['Accept-Language' => 'ru'])->assertOk();
    expect($ru->json('data.url'))->toContain('/embed/123456/vid-es')
        ->and($ru->json('data.locale'))->toBe('es');

    $es = $this->getJson("/api/lessons/{$lesson->id}/playback", ['Accept-Language' => 'es'])->assertOk();
    expect($es->json('data.url'))->toContain('/embed/123456/vid-es');
});

it('serves a lesson that only has a version in another language to that language', function () {
    $lesson = Lesson::factory()->freePreview()->create(['bunny_video_id' => null, 'bunny_video_ids' => ['en' => 'vid-en']]);

    $this->getJson("/api/lessons/{$lesson->id}/playback", ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.locale', 'en');
    $this->getJson("/api/lessons/{$lesson->id}/playback", ['Accept-Language' => 'es'])->assertNotFound();
});
