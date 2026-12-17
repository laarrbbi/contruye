<?php

use App\Http\Controllers\Api\FinancialsController;
use App\Http\Controllers\Api\LearnContentController;
use App\Http\Controllers\Api\PlaybackController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\SmallTemplateController;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;
use App\Support\Protection\ContentFingerprint;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/** A course with one owned module and one locked one, each with a lesson. */
function protectedCourse(): array
{
    $course = Course::factory()->create(['slug' => 'curso-protegido']);
    $owned = Module::factory()->for($course)->create(['order' => 1, 'description_es' => '**Objetivo:** comprar bien el solar.']);
    $locked = Module::factory()->for($course)->create(['order' => 2, 'description_es' => '**Objetivo:** financiar la obra.']);
    $lesson = Lesson::factory()->for($owned)->create(['content_es' => "El solar se compra con números.\n\nLa repercusión manda en el precio."]);
    $lockedLesson = Lesson::factory()->for($locked)->create(['content_es' => 'Texto de pago.', 'is_free_preview' => false]);
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $owned->id]);

    return compact('course', 'owned', 'locked', 'lesson', 'lockedLesson', 'student');
}

it('sends the outline without a single line of the course text', function () {
    ['course' => $course, 'student' => $student] = protectedCourse();

    $response = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/learn")->assertOk();

    expect($response->getContent())
        ->not->toContain('se compra con números')
        ->not->toContain('comprar bien el solar');
    $response->assertJsonPath('data.modules.0.lessons.0.content_html', null)
        ->assertJsonPath('data.modules.0.description_html', null);
});

it('serves a lesson\'s text on its own, behind the module gate', function () {
    ['course' => $course, 'lesson' => $lesson, 'lockedLesson' => $lockedLesson, 'student' => $student] = protectedCourse();

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")
        ->assertOk()
        ->assertJsonPath('data.content_html', fn (string $html) => str_contains($html, 'se compra con números'))
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lockedLesson->id}/content")
        ->assertForbidden();

    // A lesson of another course cannot be read through this one.
    $other = Lesson::factory()->create();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$other->id}/content")->assertNotFound();
});

it('serves a module\'s introduction to all, its sections to owners only', function () {
    ['course' => $course, 'owned' => $owned, 'locked' => $locked, 'student' => $student] = protectedCourse();

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$owned->id}/content")
        ->assertOk()
        ->assertJsonPath('data.description_html', fn (string $html) => str_contains($html, 'comprar bien el solar'));

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$locked->id}/content")
        ->assertOk()
        ->assertJsonPath('data.blocks', []);
});

it('marks the text with its reader, invisibly, and reads the mark back', function () {
    config(['protection.fingerprint' => true]);
    ['course' => $course, 'lesson' => $lesson, 'student' => $student] = protectedCourse();

    $html = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")
        ->assertOk()->json('data.content_html');

    // What a reader sees is unchanged once the invisible characters are set aside.
    expect(preg_replace('/[\x{2061}-\x{2063}]/u', '', $html))->toContain('El solar se compra con números.');
    expect(ContentFingerprint::trace(strip_tags($html)))->toBe([$student->id => 2]);

    // Another account's mark is never mistaken for this one, and a forged one is ignored.
    $forged = "\u{2061}".str_repeat("\u{2063}", 56);
    expect(ContentFingerprint::trace($forged))->toBe([]);

    $file = tempnam(sys_get_temp_dir(), 'copy');
    file_put_contents($file, strip_tags($html));
    expect(Artisan::call('content:trace', ['file' => $file]))->toBe(0);
    expect(Artisan::output())->toContain($student->email);
    unlink($file);
});

it('cannot be made to name an account without the key', function () {
    config(['protection.fingerprint' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    $target = 4242;
    $mark = ContentFingerprint::mark($target);
    $idBits = mb_substr($mark, 1, 24);

    // Every value of the check's last byte, the rest of it guessed: with a check
    // of one byte, one of these 256 always named the account.
    $forged = '';
    foreach (range(0, 255) as $byte) {
        $check = str_pad(decbin($byte), 32, '0', STR_PAD_LEFT);
        $forged .= "\u{2061}".$idBits.strtr($check, ['0' => "\u{2062}", '1' => "\u{2063}"]).' ';
    }

    expect(ContentFingerprint::trace($forged))->toBe([])
        ->and(ContentFingerprint::trace($mark))->toBe([$target => 1]);
});

it('still reads a copy made before the application key changed', function () {
    config(['protection.fingerprint' => true, 'protection.fingerprint_key' => null, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    $copy = 'El solar '.ContentFingerprint::mark(77).'se compra con números.';

    // A new application key: the copy is read while the old one is listed.
    config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32)), 'app.previous_keys' => []]);
    expect(ContentFingerprint::trace($copy))->toBe([]);
    config(['app.previous_keys' => ['base64:'.base64_encode(str_repeat('a', 32))]]);
    expect(ContentFingerprint::trace($copy))->toBe([77 => 1]);

    // The mark's own key outlives any change of the application's.
    config(['protection.fingerprint_key' => 'una-clave-estable-de-la-marca', 'app.previous_keys' => []]);
    $copy = 'El solar '.ContentFingerprint::mark(77).'se compra con números.';
    config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
    expect(ContentFingerprint::trace($copy))->toBe([77 => 1]);
});

it('marks every paragraph, item and cell, also one that opens in bold, with a link or a term', function () {
    config(['protection.fingerprint' => true]);
    ['course' => $course, 'lesson' => $lesson, 'student' => $student] = protectedCourse();
    $lesson->update(['content_es' => <<<'MD'
        **Objetivo:** comprar bien el solar.

        ITP del solar, según la comunidad.

        - [Registro de la Propiedad](https://www.registradores.org) para pedir la nota simple.
        - *Plazo:* dos meses.

        | Concepto del gasto | Importe total |
        |---|---|
        | **Solar** neto | 1.000.000 € |
        MD]);

    $html = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")
        ->assertOk()->json('data.content_html');

    preg_match_all('#<(p|li|th|td)\b[^>]*>(.*?)</\1>#s', $html, $blocks);
    expect($blocks[1])->toBe(['p', 'p', 'li', 'li', 'th', 'th', 'td', 'td']);
    foreach ($blocks[2] as $inner) {
        // Among the words a reader sees, never in a term's explanation (out of sight).
        $seen = preg_replace('#<span class="term-(?:i|tip)".*?</span>(?:</span>)?#s', '', $inner);
        expect(ContentFingerprint::trace(strip_tags($seen)))->toBe([$student->id => 1]);
    }
    expect(preg_replace('/[\x{2061}-\x{2063}]/u', '', $html))->toContain('<strong>Objetivo:</strong> comprar bien el solar.');
});

it('stops a script walking the course, and tells the owner once', function () {
    config(['protection.per_minute' => 3]);
    ['course' => $course, 'lesson' => $lesson, 'student' => $student] = protectedCourse();
    $url = "/api/courses/{$course->slug}/lessons/{$lesson->id}/content";

    foreach (range(1, 3) as $i) {
        $this->actingAs($student)->getJson($url)->assertOk();
    }

    $this->actingAs($student)->getJson($url)->assertStatus(429)
        ->assertJsonPath('message', fn (string $message) => $message !== '')
        ->assertHeader('Retry-After');
    $this->actingAs($student)->getJson($url)->assertStatus(429);

    expect(AuditLog::query()->where('action', 'content.rate_limited')->where('user_id', $student->id)->count())->toBe(1);
});

it('serves no more than its ceiling to requests that come together', function () {
    config(['protection.per_minute' => 3]);
    ['course' => $course, 'lesson' => $lesson, 'student' => $student] = protectedCourse();
    $url = "/api/courses/{$course->slug}/lessons/{$lesson->id}/content";
    $key = 'content:m:'.$student->id;

    $this->actingAs($student)->getJson($url)->assertOk();
    $this->actingAs($student)->getJson($url)->assertOk();

    // The third page of the minute is served to another tab at the same moment:
    // it is counted right after this request first reads the count.
    $together = false;
    Event::listen(CacheHit::class, function (CacheHit $event) use ($key, &$together) {
        if (! $together && $event->key === $key) {
            $together = true;
            RateLimiter::hit($key, 60);
        }
    });

    $this->actingAs($student)->getJson($url)->assertTooManyRequests();
    expect($together)->toBeTrue();
});

it('counts starting a quiz as reading it', function () {
    config(['protection.per_minute' => 1]);
    ['course' => $course, 'owned' => $owned, 'student' => $student] = protectedCourse();
    $quiz = Quiz::factory()->create(['course_id' => $course->id, 'module_id' => $owned->id]);

    $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")->assertSuccessful();
    $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")->assertTooManyRequests();
});

it('meters every route that serves course material, the quizzes and the templates included', function () {
    // Calculating with a template is not material: it is not metered.
    $material = [
        [LearnContentController::class, 'lesson'], [LearnContentController::class, 'module'],
        [PlaybackController::class, 'show'],
        [QuizController::class, 'show'], [QuizController::class, 'start'],
        [SmallTemplateController::class, 'show'], [SmallTemplateController::class, 'excel'],
        [FinancialsController::class, 'inputs'], [FinancialsController::class, 'excel'],
    ];

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array([$route->getControllerClass(), $route->getActionMethod()], $material, true));

    expect($routes)->toHaveCount(count($material))
        ->and($routes->reject(fn ($route) => in_array('content', $route->gatherMiddleware(), true))
            ->map(fn ($route) => $route->uri())->values()->all())->toBe([]);
});

it('flags an account that opens an unusual number of pages in a day', function () {
    config(['protection.daily_alert' => 2]);
    ['course' => $course, 'owned' => $owned, 'lesson' => $lesson, 'student' => $student] = protectedCourse();

    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")->assertOk();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$owned->id}/content")->assertOk();
    // A page read again is the same page.
    foreach (range(1, 3) as $i) {
        $this->actingAs($student)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")->assertOk();
    }
    expect(AuditLog::query()->where('action', 'content.unusual_reading')->exists())->toBeFalse();

    // A third distinct page crosses the line; reading goes on.
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/checklists")->assertOk();
    $alert = AuditLog::query()->where('action', 'content.unusual_reading')->where('user_id', $student->id)->sole();
    expect($alert->meta['pages_today'] ?? null)->toBe(3);
});

it('does not meter the people who write the course', function () {
    config(['protection.per_minute' => 1]);
    ['course' => $course, 'lesson' => $lesson] = protectedCourse();
    $admin = User::factory()->create(['role' => 'admin']);

    foreach (range(1, 3) as $i) {
        $this->actingAs($admin)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")->assertOk();
    }
});
