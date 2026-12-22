<?php

use App\Mail\OfferMail;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\UserOffer;
use App\Services\OfferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Support\EnforcedCsrf;

it('shows nothing while an offer is not written and switched on', function () {
    $student = paidStudent(now()->subHours(30));

    // The three slots exist, empty and off.
    expect(Offer::query()->pluck('stage')->all())->toEqualCanonicalizing(Offer::STAGES)
        ->and(offerStages($student))->toBe([]);

    // Written but off: still nothing.
    Offer::query()->where('stage', 'after_purchase')->update(['title_es' => 'Oferta', 'url' => 'https://example.es']);
    expect(offerStages($student))->toBe([]);

    // On but saying nothing: still nothing.
    Offer::query()->where('stage', 'after_purchase')->update(['is_active' => true, 'title_es' => null]);
    expect(offerStages($student))->toBe([]);
});

it('offers the after-purchase offer from 24 to 48 hours after the first purchase', function () {
    liveOffer('after_purchase');
    $paidAt = now()->subHours(23)->startOfSecond();
    $student = paidStudent($paidAt);

    expect(offerStages($student))->toBe([]);

    $this->travel(2)->hours();   // 25 h after the purchase
    $response = $this->actingAs($student)->getJson('/api/me/offers')->assertOk();
    expect($response->json('data.0.stage'))->toBe('after_purchase')
        ->and($response->json('data.0.title'))->toBe('[DEMO] Oferta after_purchase')
        ->and($response->json('data.0.body_html'))->toContain('<strong>de la oferta</strong>')
        ->and($response->json('data.0.url'))->toBe('https://example.es/oferta')
        // The deadline is the purchase + 48 h, whenever it is read.
        ->and($response->json('data.0.closes_at'))->toBe($paidAt->copy()->addHours(48)->toIso8601String());

    $this->travel(24)->hours();  // 49 h after the purchase
    expect(offerStages($student))->toBe([]);
});

it('keeps a recorded moment, and its deadline, when the purchase it came from is later refunded', function () {
    liveOffer('after_purchase');
    $firstPaidAt = now()->subHours(30)->startOfSecond();
    $student = paidStudent($firstPaidAt);
    $closes = $this->actingAs($student)->getJson('/api/me/offers')->assertOk()->json('data.0.closes_at');

    // The first order is refunded; another is paid now.
    Order::query()->where('user_id', $student->id)->update(['status' => 'refunded']);
    Order::factory()->create(['user_id' => $student->id, 'status' => 'paid', 'paid_at' => now()]);
    $this->actingAs($student)->getJson('/api/me/offers')->assertOk();

    expect(UserOffer::query()->where('user_id', $student->id)->sole()->triggered_at->equalTo($firstPaidAt))->toBeTrue()
        ->and($closes)->toBe($firstPaidAt->copy()->addHours(48)->toIso8601String());
});

it('offers the milestone offer once the first module is finished, not before', function () {
    liveOffer('milestone');
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->create(['course_id' => $course->id, 'order' => 1]);
    $lessons = Lesson::factory()->count(2)->sequence(['order' => 1], ['order' => 2])->create(['module_id' => $module->id]);
    $student = paidStudent();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $lessons[0]->id, 'completed_at' => now()]);
    expect(offerStages($student))->toBe([]);

    // Started but not finished: a progress row without completed_at does not count.
    LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $lessons[1]->id, 'completed_at' => null]);
    expect(offerStages($student))->toBe([]);

    LessonProgress::query()->where('lesson_id', $lessons[1]->id)->update(['completed_at' => now()]);
    expect(offerStages($student))->toBe(['milestone']);
});

it('offers the end-of-course offer when the final exam is passed, ahead of the others', function () {
    liveOffer('after_purchase', ['delay_hours' => 0, 'available_hours' => null]);
    liveOffer('course_end');
    $student = paidStudent();
    $exam = Quiz::factory()->create(['kind' => 'final']);

    QuizAttempt::query()->create(['quiz_id' => $exam->id, 'user_id' => $student->id, 'answers' => [], 'score' => 10, 'total' => 40, 'passed' => false, 'started_at' => now(), 'submitted_at' => now()]);
    expect(offerStages($student))->toBe(['after_purchase']);

    QuizAttempt::query()->create(['quiz_id' => $exam->id, 'user_id' => $student->id, 'answers' => [], 'score' => 36, 'total' => 40, 'passed' => true, 'started_at' => now(), 'submitted_at' => now()]);
    expect(offerStages($student))->toBe(['course_end', 'after_purchase']);
});

it('records seen and click once, and never shows a closed offer again', function () {
    liveOffer('after_purchase', ['delay_hours' => 0]);
    $student = paidStudent();
    $this->postJson('/api/me/offers/after_purchase/seen')->assertUnauthorized();
    expect(offerStages($student))->toBe(['after_purchase']);

    $this->actingAs($student)->postJson('/api/me/offers/after_purchase/seen')->assertNoContent();
    $firstSeen = UserOffer::query()->where('user_id', $student->id)->value('seen_at');
    $this->travel(1)->hours();
    $this->actingAs($student)->postJson('/api/me/offers/after_purchase/seen')->assertNoContent();
    expect(UserOffer::query()->where('user_id', $student->id)->value('seen_at'))->toEqual($firstSeen);

    $this->actingAs($student)->postJson('/api/me/offers/after_purchase/dismiss')->assertNoContent();
    expect(offerStages($student))->toBe([]);

    $this->actingAs($student)->postJson('/api/me/offers/after_purchase/delete')->assertNotFound();
});

it('marks only the student\'s own offer seen, clicked or closed', function () {
    liveOffer('after_purchase', ['delay_hours' => 0]);
    $alice = paidStudent();
    $bob = paidStudent();
    expect(offerStages($alice))->toBe(['after_purchase'])
        ->and(offerStages($bob))->toBe(['after_purchase']);

    foreach (['seen', 'click', 'dismiss'] as $action) {
        $this->actingAs($alice)->postJson("/api/me/offers/after_purchase/{$action}")->assertNoContent();
    }

    $bobs = UserOffer::query()->where('user_id', $bob->id)->sole();
    expect($bobs->only(['seen_at', 'clicked_at', 'dismissed_at']))->toBe(['seen_at' => null, 'clicked_at' => null, 'dismissed_at' => null])
        ->and(offerStages($bob))->toBe(['after_purchase'])
        ->and(offerStages($alice))->toBe([]);
});

it('does not sell a course to a student who already has it in full', function () {
    $big = Course::factory()->create(['status' => 'published', 'slug' => 'formacion-excel']);
    Module::factory()->create(['course_id' => $big->id]);
    liveOffer('after_purchase', ['delay_hours' => 0, 'url' => null, 'course_id' => $big->id]);
    $student = paidStudent();

    $response = $this->actingAs($student)->getJson('/api/me/offers')->assertOk();
    expect($response->json('data.0.course.slug'))->toBe('formacion-excel')
        ->and($response->json('data.0.url'))->toBeNull();

    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $big->id, 'module_id' => null]);
    expect(offerStages($student))->toBe([]);
});

it('e-mails no offer for a course the student already has in full', function () {
    Mail::fake();
    $excel = Course::factory()->create(['status' => 'published', 'slug' => 'formacion-excel']);
    Module::factory()->create(['course_id' => $excel->id]);
    liveOffer('after_purchase', ['url' => null, 'course_id' => $excel->id]);
    $owner = paidStudent(now()->subHours(25));
    Enrollment::factory()->create(['user_id' => $owner->id, 'course_id' => $excel->id, 'module_id' => null]);
    $other = paidStudent(now()->subHours(25));

    $this->artisan('offers:send')->assertSuccessful();

    Mail::assertQueued(OfferMail::class, 1);
    Mail::assertQueued(OfferMail::class, fn (OfferMail $mail) => $mail->hasTo($other->email));
    expect(UserOffer::query()->where('user_id', $owner->id)->value('emailed_at'))->toBeNull();
});

it('e-mails an offer once when its window opens, and respects the unsubscribe link', function () {
    Mail::fake();
    liveOffer('after_purchase');
    $student = paidStudent(now()->subHours(25));
    $optedOut = paidStudent(now()->subHours(25));
    $optedOut->forceFill(['offer_emails_opted_out_at' => now()])->save();
    $tooEarly = paidStudent(now()->subHours(2));
    $admin = User::factory()->admin()->create();
    Order::factory()->create(['user_id' => $admin->id, 'status' => 'paid', 'paid_at' => now()->subHours(25)]);

    $this->artisan('offers:send')->assertSuccessful();
    $this->artisan('offers:send')->assertSuccessful();

    Mail::assertQueued(OfferMail::class, 1);
    Mail::assertQueued(OfferMail::class, fn (OfferMail $mail) => $mail->hasTo($student->email));

    // What it says: the offer, its deadline, the button, and the way out.
    $mail = new OfferMail(Offer::query()->where('stage', 'after_purchase')->first(), UserOffer::query()->where('user_id', $student->id)->first());
    $mail->assertSeeInHtml('[DEMO] Oferta after_purchase')
        ->assertSeeInHtml('<strong>de la oferta</strong>', false)
        ->assertSeeInHtml('Disponible hasta el')
        ->assertSeeInHtml('/api/offers/open/')
        ->assertSeeInHtml('/api/offers/unsubscribe/'.$student->id);
    expect(UserOffer::query()->where('user_id', $tooEarly->id)->value('emailed_at'))->toBeNull();
});

it('never e-mails a moment from long before, nor an offer that is off or not for e-mail', function () {
    Mail::fake();
    liveOffer('milestone', ['is_active' => false]);
    liveOffer('course_end', ['send_email' => false]);
    liveOffer('after_purchase', ['delay_hours' => 0, 'available_hours' => null]);
    $old = paidStudent(now()->subDays(5));
    // Its moment is recorded (the app shows the offer), but it is days old: no e-mail.
    UserOffer::query()->create(['user_id' => $old->id, 'stage' => 'after_purchase', 'triggered_at' => now()->subDays(5)]);
    UserOffer::query()->create(['user_id' => $old->id, 'stage' => 'milestone', 'triggered_at' => now()]);
    UserOffer::query()->create(['user_id' => $old->id, 'stage' => 'course_end', 'triggered_at' => now()]);
    // Closed by the student before the e-mail went: no e-mail either.
    $closed = paidStudent(now()->subHour());
    UserOffer::query()->create(['user_id' => $closed->id, 'stage' => 'after_purchase', 'triggered_at' => now()->subHour(), 'dismissed_at' => now()]);

    $this->artisan('offers:send')->assertSuccessful();

    Mail::assertNothingQueued();
    expect(offerStages($old))->toBe(['course_end', 'after_purchase']);
});

it('sends nothing when another run has just claimed the e-mail', function () {
    Mail::fake();
    liveOffer('after_purchase');
    $student = paidStudent(now()->subHours(25));
    app(OfferService::class)->sync($student);

    // Another run e-mails it between this run's read and its claim.
    $raced = false;
    DB::listen(function ($query) use (&$raced) {
        if (! $raced && str_starts_with($query->sql, 'select * from `user_offers`')) {
            $raced = true;
            DB::table('user_offers')->update(['emailed_at' => now()->subMinute()]);
        }
    });

    $this->artisan('offers:send')->assertSuccessful();

    expect($raced)->toBeTrue();
    Mail::assertNothingQueued();
});

it('serves the e-mail links only when signed, and changes nothing when one is only opened', function () {
    liveOffer('after_purchase', ['delay_hours' => 0]);
    $student = paidStudent();
    $this->actingAs($student)->getJson('/api/me/offers')->assertOk();
    $moment = UserOffer::query()->where('user_id', $student->id)->firstOrFail();
    auth()->forgetGuards();

    // Unsigned: refused, whatever the method.
    $this->get("/api/offers/open/{$moment->id}")->assertForbidden();
    $this->post("/api/offers/open/{$moment->id}")->assertForbidden();
    $this->get("/api/offers/unsubscribe/{$student->id}")->assertForbidden();
    $this->post("/api/offers/unsubscribe/{$student->id}")->assertForbidden();

    // A company's mail gateway opens every link of an e-mail before the
    // student reads it: opening one counts nothing and opts out of nothing.
    $open = URL::signedRoute('offers.open', ['moment' => $moment->id]);
    $unsubscribe = URL::signedRoute('offers.unsubscribe', ['user' => $student->id]);
    $this->get($open)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<meta http-equiv="refresh" content="0;url=https://example.es/oferta">', false)
        ->assertSee('<script src="'.url('/api/offers/click.js').'"></script>', false)
        ->assertSee('[DEMO] Oferta after_purchase');
    $this->call('HEAD', $open)->assertOk();
    $this->get($unsubscribe)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<title>¿Dejar de recibir ofertas por correo? · Construye Academy</title>', false)
        ->assertSee('<form method="post" action="'.e(Str::after($unsubscribe, rtrim(url('/'), '/'))).'"', false);
    expect($moment->fresh()->clicked_at)->toBeNull()
        ->and($student->fresh()->offer_emails_opted_out_at)->toBeNull();

    // The offer page's browser counts the click, once.
    $this->post($open)->assertNoContent();
    $clicked = $moment->fresh()->clicked_at;
    $this->travel(1)->minutes();
    $this->post($open)->assertNoContent();
    expect($clicked)->not->toBeNull()
        ->and($moment->fresh()->clicked_at->equalTo($clicked))->toBeTrue();

    // The page's button, or a mail client's one-click POST (RFC 8058), opts out.
    $this->post($unsubscribe, ['List-Unsubscribe' => 'One-Click'])->assertOk()
        ->assertSee('Ya no recibirás ofertas por correo.');
    expect($student->fresh()->offer_emails_opted_out_at)->not->toBeNull();
    // Opened again: it says so, and asks nothing.
    $this->get($unsubscribe)->assertOk()->assertSee('Ya no recibirás ofertas por correo.')->assertDontSee('<form', false);
});

it('serves the offer page\'s script from the API\'s own address', function () {
    // The page's policy (script-src 'self') runs no script written into the page.
    $this->get('/api/offers/click.js')->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
        ->assertSee('navigator.sendBeacon(location.href)', false);
});

it('takes the offer pages\' POSTs without a form token, where every other form needs one', function () {
    $origin = rtrim((string) config('app.url'), '/');
    config([
        'sanctum.stateful' => [parse_url($origin, PHP_URL_HOST).(parse_url($origin, PHP_URL_PORT) ? ':'.parse_url($origin, PHP_URL_PORT) : '')],
        'sanctum.middleware.validate_csrf_token' => EnforcedCsrf::class,
    ]);
    liveOffer('after_purchase', ['delay_hours' => 0]);
    $student = paidStudent();
    $this->actingAs($student)->getJson('/api/me/offers')->assertOk();
    $moment = UserOffer::query()->where('user_id', $student->id)->firstOrFail();
    auth()->forgetGuards();
    $open = URL::signedRoute('offers.open', ['moment' => $moment->id]);
    $unsubscribe = URL::signedRoute('offers.unsubscribe', ['user' => $student->id]);

    // From the site's own address a form needs its token, as in production…
    $this->withHeaders(['Origin' => $origin])->postJson('/api/login', ['email' => $student->email, 'password' => 'password'])
        ->assertStatus(419);

    // …but the offer pages are served by the API, with no session to hold one:
    // their signed address is what says whose they are.
    $this->withHeaders(['Origin' => $origin, 'Referer' => $open])->post($open)->assertNoContent();
    $this->withHeaders(['Origin' => $origin, 'Referer' => $unsubscribe])->post($unsubscribe)->assertOk();
    expect($moment->fresh()->clicked_at)->not->toBeNull()
        ->and($student->fresh()->offer_emails_opted_out_at)->not->toBeNull();
});

it('lets the admin write the three offers, and refuses one switched on with nothing to sell', function () {
    $admin = User::factory()->admin()->create();
    $offer = Offer::query()->where('stage', 'course_end')->firstOrFail();
    $base = ['delay_hours' => 0, 'available_hours' => null, 'modules_required' => 1, 'send_email' => true];

    $list = $this->actingAs($admin)->getJson('/api/admin/offers')->assertOk();
    expect(collect($list->json('data'))->pluck('stage')->all())->toBe(Offer::STAGES)
        ->and($list->json('data.0.stats.reached'))->toBe(0);

    $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", $base + ['is_active' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['title_es', 'url']);
    $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", $base + ['is_active' => false, 'url' => 'https://example.es', 'course_id' => Course::factory()->create()->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['url']);

    $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", $base + [
        'is_active' => true, 'title_es' => 'Formación Excel', 'body_es' => 'La plantilla, a fondo.', 'url' => 'https://example.es/excel', 'price_eur' => 990,
    ])->assertOk()->assertJsonPath('data.is_live', true);
    expect($offer->fresh()->activated_at)->not->toBeNull();

    $this->actingAs(User::factory()->create())->getJson('/api/admin/offers')->assertForbidden();
});

it('refuses an offer link that is not a web address, and a price in cents, and keeps the offer as it was', function () {
    $admin = User::factory()->admin()->create();
    $offer = Offer::query()->where('stage', Offer::STAGES[0])->firstOrFail();
    $base = ['is_active' => true, 'title_es' => 'Formación Excel', 'delay_hours' => 0, 'available_hours' => null, 'modules_required' => 1, 'send_email' => false];

    // The link is a button in the student's app and in an e-mail: only a web address.
    foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://example.es/oferta', 'oferta'] as $link) {
        $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", $base + ['url' => $link])
            ->assertUnprocessable()->assertJsonValidationErrors('url');
    }
    foreach ([990.5, -1, '9,90'] as $price) {
        $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", $base + ['url' => 'https://example.es/excel', 'price_eur' => $price])
            ->assertUnprocessable()->assertJsonValidationErrors('price_eur');
    }

    $offer->refresh();
    expect($offer->is_active)->toBeFalse()
        ->and($offer->url)->toBeNull()
        ->and($offer->title_es)->toBeNull();
});

it('records who changed an offer and whether it is on', function () {
    $admin = User::factory()->admin()->create();
    $offer = Offer::query()->where('stage', 'milestone')->firstOrFail();

    $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", [
        'is_active' => true, 'title_es' => 'Formación Excel', 'url' => 'https://example.es/excel',
        'delay_hours' => 0, 'available_hours' => null, 'modules_required' => 1, 'send_email' => true,
    ])->assertOk();

    $entry = AuditLog::query()->where('action', 'offer.updated')->sole();
    expect($entry->user_id)->toBe($admin->id)
        ->and($entry->auditable_id)->toBe($offer->id)
        ->and($entry->meta)->toBe(['stage' => 'milestone', 'is_active' => true]);
});

it('changes no offer without the entry that records it', function () {
    $admin = User::factory()->admin()->create();
    $offer = Offer::query()->where('stage', 'milestone')->firstOrFail();

    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));

    $this->actingAs($admin)->putJson("/api/admin/offers/{$offer->id}", [
        'is_active' => true, 'title_es' => 'Formación Excel', 'url' => 'https://example.es/excel',
        'delay_hours' => 0, 'available_hours' => null, 'modules_required' => 1, 'send_email' => true,
    ])->assertServerError();

    expect($offer->fresh()->only(['is_active', 'title_es', 'url']))->toBe(['is_active' => false, 'title_es' => null, 'url' => null]);
});

it('leaves an e-mail it could not queue unclaimed, and the next run sends it', function () {
    liveOffer('after_purchase');
    $student = paidStudent(now()->subHours(25));

    // The queue refuses the job: the claim goes back with it.
    $mailer = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('The queue is down.'));
    expect(fn () => $this->artisan('offers:send')->run())->toThrow(RuntimeException::class, 'The queue is down.');
    expect(UserOffer::query()->where('user_id', $student->id)->value('emailed_at'))->toBeNull();

    Mail::swap($mailer);
    Mail::fake();
    $this->artisan('offers:send')->assertSuccessful();

    Mail::assertQueued(OfferMail::class, fn (OfferMail $mail) => $mail->hasTo($student->email));
    expect(UserOffer::query()->where('user_id', $student->id)->value('emailed_at'))->not->toBeNull();
});

it('reads nobody\'s progress while no offer is e-mailed', function () {
    Mail::fake();
    liveOffer('after_purchase', ['send_email' => false]);
    $student = paidStudent(now()->subHours(25));
    LessonProgress::factory()->create(['user_id' => $student->id, 'completed_at' => now()]);

    $tables = [];
    DB::listen(function ($query) use (&$tables) {
        preg_match_all('/from `([a-z_]+)`/', $query->sql, $from);
        array_push($tables, ...$from[1]);
    });

    $this->artisan('offers:send')->assertSuccessful();

    expect($tables)->not->toContain('lesson_progress')
        ->and($tables)->not->toContain('quiz_attempts')
        ->and($tables)->not->toContain('orders');
    Mail::assertNothingQueued();
});

it('ends the course by its own lessons: the extra\'s are not needed', function () {
    liveOffer('course_end');
    $course = Course::factory()->create(['status' => 'published']);
    $phase = Module::factory()->create(['course_id' => $course->id, 'order' => 1, 'number' => 1, 'kind' => 'phase']);
    $financials = Module::factory()->create([
        'course_id' => $course->id, 'order' => 13, 'number' => Module::FINANCIALS_NUMBER, 'kind' => Module::KIND_FINANCIALS,
    ]);
    $lesson = Lesson::factory()->create(['module_id' => $phase->id, 'order' => 1]);
    Lesson::factory()->create(['module_id' => $financials->id, 'order' => 1]);
    $student = paidStudent();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    expect(offerStages($student))->toBe([]);

    // Every lesson of the course's own modules: the end, without buying the extra.
    LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'completed_at' => now()]);
    expect(offerStages($student))->toBe(['course_end']);
});
