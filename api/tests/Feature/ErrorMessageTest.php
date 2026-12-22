<?php

use App\Models\Coupon;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\NewsPost;
use App\Models\Order;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Tests\Support\EnforcedCsrf;

/**
 * C31: every 403 and 404 says something, in the reader's language. A bare
 * abort() sent {"message": ""} in production, and a missing route model
 * leaked the model class name and id.
 */
beforeEach(fn () => config(['app.debug' => false]));

it('explains a refused lesson instead of sending an empty message', function () {
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->create(['course_id' => $course->id]);
    $lesson = Lesson::factory()->create(['module_id' => $module->id, 'is_free_preview' => false]);

    $this->actingAs(User::factory()->create())
        ->withHeader('Accept-Language', 'es')
        ->postJson("/api/lessons/{$lesson->id}/complete")
        ->assertForbidden()
        ->assertExactJson(['message' => 'No tienes acceso a este contenido.']);
});

it('does not name the model behind a missing record', function () {
    $response = $this->actingAs(User::factory()->create())
        ->withHeader('Accept-Language', 'es')
        ->getJson('/api/orders/999999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'No encontrado.']);

    expect($response->getContent())->not->toContain('App\\\\Models');
});

it('keeps an explicit message when the code gave one', function () {
    $student = User::factory()->create();
    $order = Order::factory()->for($student)->create();

    // OrderController::invoice aborts with its own explanation.
    $this->actingAs($student)
        ->withHeader('Accept-Language', 'es')
        ->getJson("/api/orders/{$order->id}/invoice")
        ->assertNotFound()
        ->assertJsonPath('message', __('No invoice has been issued for this order.', [], 'es'));
});

// What refuses a request before its route runs (a record that is not there,
// requests that come too fast) was worded before the reader's language was
// read: in Spanish on an English page, as the calculators showed.
it('words a missing record in the reader\'s language', function () {
    $this->actingAs(User::factory()->create())
        ->withHeader('Accept-Language', 'en')
        ->getJson('/api/orders/999999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

it('answers a delete of something already deleted with a not found, in the reader\'s language', function () {
    $admin = User::factory()->admin()->create();
    $coupon = Coupon::factory()->create();
    $partner = Partner::factory()->create();
    $post = NewsPost::query()->create(['slug' => 'borrar', 'title_es' => 'Borrar', 'summary_es' => 'Borrar', 'body_es' => 'Borrar']);

    foreach (["/api/admin/coupons/{$coupon->id}", "/api/admin/partners/{$partner->id}", "/api/admin/news/{$post->id}"] as $url) {
        $this->actingAs($admin)->deleteJson($url)->assertNoContent();

        // Sent again (a retry after a lost answer, a second tab): nothing left to delete.
        $this->actingAs($admin)->withHeader('Accept-Language', 'es')->deleteJson($url)
            ->assertNotFound()
            ->assertExactJson(['message' => 'No encontrado.']);
    }
});

it('says in the reader\'s language that requests came too fast', function () {
    // The public calculator takes 30 a minute; what they ask does not matter here.
    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/api/public/solar-calculator', [])->assertStatus(422);
    }

    $this->withHeader('Accept-Language', 'fr')
        ->postJson('/api/public/solar-calculator', [])
        ->assertStatus(429)
        ->assertExactJson(['message' => 'Trop de tentatives. Veuillez réessayer dans un instant.']);

    $this->withHeader('Accept-Language', 'es')
        ->postJson('/api/public/solar-calculator', [])
        ->assertStatus(429)
        ->assertExactJson(['message' => 'Demasiados intentos. Inténtalo de nuevo en un momento.']);
});

/*
 * What Laravel words itself answered in English on every page, and the
 * SPA shows `message` as it comes: a guest's 401, an address no route
 * answers, a method a route does not take, an expired form, maintenance, a
 * file over the server's limit, an error nobody expected, the count of a
 * form's other errors. Most of them are refused before the language is read.
 */

it('asks a guest to sign in, in the reader\'s language', function (string $locale, string $expected) {
    $this->withHeader('Accept-Language', $locale)
        ->getJson('/api/me')
        ->assertUnauthorized()
        ->assertExactJson(['message' => $expected]);
})->with([
    'es' => ['es', 'Inicia sesión para continuar.'],
    'ar' => ['ar', 'سجّل الدخول للمتابعة.'],
]);

it('asks a student signed out by a password change on another device to sign in again', function () {
    // The session is closed before the reader's language is read.
    config(['sanctum.stateful' => ['localhost:5174']]);

    $this->actingAs(User::factory()->create(), 'web')
        ->withSession(['password_hash_web' => 'the hash of the password before the change'])
        ->withHeaders(['Accept-Language' => 'ar', 'Origin' => 'http://localhost:5174'])
        ->getJson('/api/me')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'سجّل الدخول للمتابعة.']);
});

it('words an address no route answers', function (string $locale, string $expected) {
    $this->withHeader('Accept-Language', $locale)
        ->getJson('/api/nope')
        ->assertNotFound()
        ->assertExactJson(['message' => $expected]);
})->with([
    'es' => ['es', 'No encontrado.'],
    'ar' => ['ar', 'غير موجود.'],
]);

it('words a method a route does not take', function (string $locale, string $expected) {
    $this->withHeader('Accept-Language', $locale)
        ->getJson('/api/logout')
        ->assertStatus(405)
        ->assertHeader('Allow', 'POST')
        ->assertExactJson(['message' => $expected]);
})->with([
    'es' => ['es', 'Esta acción no está disponible aquí.'],
    'ar' => ['ar', 'هذا الإجراء غير متاح هنا.'],
]);

it('says a form whose session ended has expired', function (string $locale, string $expected) {
    config([
        'sanctum.stateful' => ['localhost:5174'],
        'sanctum.middleware.validate_csrf_token' => EnforcedCsrf::class,
    ]);

    // From the SPA's own address, so the session and its form token apply,
    // and without the token the browser had from a session that ended.
    $this->withHeaders(['Accept-Language' => $locale, 'Origin' => 'http://localhost:5174'])
        ->postJson('/api/login', ['email' => 'alumna@example.es', 'password' => 'secreto-largo'])
        ->assertStatus(419)
        ->assertExactJson(['message' => $expected]);
})->with([
    'es' => ['es', 'Tu sesión ha caducado. Recarga la página e inténtalo de nuevo.'],
    'ar' => ['ar', 'انتهت صلاحية جلستك. أعد تحميل الصفحة وحاول مرة أخرى.'],
]);

it('says the platform is unavailable during maintenance, and when to come back', function () {
    $this->app->instance(MaintenanceMode::class, new class implements MaintenanceMode
    {
        public function activate(array $payload): void {}

        public function deactivate(): void {}

        public function active(): bool
        {
            return true;
        }

        public function data(): array
        {
            return ['retry' => 60];
        }
    });

    $this->withHeader('Accept-Language', 'ru')
        ->getJson('/api/courses')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertExactJson(['message' => 'Платформа сейчас недоступна. Попробуйте ещё раз через несколько минут.']);
});

it('says a file over the server\'s limit is too large', function () {
    $this->call('POST', '/api/login', server: [
        'CONTENT_LENGTH' => (string) (1024 ** 4),
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_ACCEPT_LANGUAGE' => 'fr',
    ])
        ->assertStatus(413)
        ->assertExactJson(['message' => 'Le fichier envoyé est trop volumineux.']);
});

it('answers an error nobody expected in the reader\'s language, without its detail', function () {
    Exceptions::fake();
    // Outside the API's middleware, as a session store that does not answer
    // fails: before the reader's language is read.
    Route::get('/api/test-only/unexpected', fn () => throw new RuntimeException('SQLSTATE[42S02]: the detail'));

    $response = $this->withHeader('Accept-Language', 'uk')
        ->getJson('/api/test-only/unexpected')
        ->assertStatus(500)
        ->assertExactJson(['message' => 'Сталася помилка на нашому боці. Спробуйте ще раз трохи згодом.']);

    expect($response->getContent())->not->toContain('SQLSTATE');
    // Still recorded for the team.
    Exceptions::assertReported(RuntimeException::class);
});

it('words Laravel\'s other refusals in the reader\'s language', function (string $refusal, int $status, string $expected) {
    Route::middleware('api')->get('/api/test-only/refused', fn () => match ($refusal) {
        'form request' => throw new AuthorizationException,
        'signed link' => throw new InvalidSignatureException,
        'record' => throw new RecordsNotFoundException,
        'unreadable' => throw new SuspiciousOperationException('Untrusted host'),
        'bare 500' => abort(500),
        'bare 502' => abort(502),
    });

    $this->withHeader('Accept-Language', 'es')
        ->getJson('/api/test-only/refused')
        ->assertStatus($status)
        ->assertExactJson(['message' => $expected]);
})->with([
    'a form request that refuses' => ['form request', 403, 'No tienes acceso a este contenido.'],
    'a signed link altered or expired' => ['signed link', 403, 'No tienes acceso a este contenido.'],
    'a record that is not there' => ['record', 404, 'No encontrado.'],
    'a request that cannot be read' => ['unreadable', 400, 'No se ha podido leer esta petición.'],
    'a bare abort(500)' => ['bare 500', 500, 'Algo ha fallado por nuestra parte. Inténtalo de nuevo en un momento.'],
    'a bare abort(502)' => ['bare 502', 502, 'Algo ha fallado por nuestra parte. Inténtalo de nuevo en un momento.'],
]);

it('counts a form\'s other errors in the reader\'s language', function (string $locale, int $errors, string $count) {
    Route::middleware('api')->post('/api/test-only/invalid', function () use ($errors) {
        $messages = [];
        for ($i = 1; $i <= $errors; $i++) {
            $messages["field{$i}"] = "Error {$i}.";
        }

        throw ValidationException::withMessages($messages);
    });

    $this->withHeader('Accept-Language', $locale)
        ->postJson('/api/test-only/invalid')
        ->assertUnprocessable()
        ->assertJsonPath('message', "Error 1. {$count}");
})->with([
    'es, one more' => ['es', 2, '(y 1 error más)'],
    'es, two more' => ['es', 3, '(y 2 errores más)'],
    'fr, two more' => ['fr', 3, '(et 2 autres erreurs)'],
    'ru, two more' => ['ru', 3, '(и ещё 2 ошибки)'],
    'ru, five more' => ['ru', 6, '(и ещё 5 ошибок)'],
    'ru, twenty-one more' => ['ru', 22, '(и ещё 21 ошибка)'],
    'uk, five more' => ['uk', 6, '(і ще 5 помилок)'],
    'ar, two more' => ['ar', 3, '(وخطآن آخران)'],
    'ar, three more' => ['ar', 4, '(و3 أخطاء أخرى)'],
    'ar, eleven more' => ['ar', 12, '(و11 خطأً آخر)'],
    'ar, a hundred more' => ['ar', 101, '(و100 خطأ آخر)'],
]);
