<?php

use App\Models\AssistantConversation;
use App\Models\AssistantCreditEntry;
use App\Models\AssistantMessage;
use App\Models\AssistantTrace;
use App\Models\AuditLog;
use App\Models\ChecklistItem;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\CustomTask;
use App\Models\Enrollment;
use App\Models\FinancialScenario;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Review;
use App\Models\User;
use App\Models\UserOffer;
use App\Support\Account\PersonalDataExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The account's «Descargar mis datos»: everything the platform holds about a
 * person (RGPD arts. 15 and 20), and nothing that works as a key or belongs to
 * someone else.
 */
it('accounts for every table that holds a person: exported, or left out for a stated reason', function () {
    $tables = collect(Schema::getTableListing(DB::connection()->getDatabaseName(), schemaQualified: false));
    $personal = $tables->filter(fn (string $table) => array_intersect(
        Schema::getColumnListing($table),
        ['user_id', 'email', 'tokenable_id', 'notifiable_id'],
    ) !== [])->values();

    $exported = array_keys(PersonalDataExport::SECTIONS);
    $leftOut = array_keys(PersonalDataExport::LEFT_OUT);

    expect($personal)->not->toBeEmpty()
        ->and($personal->diff([...$exported, ...$leftOut])->values()->all())->toBe([])
        // No stale name in either list, and no table in both.
        ->and(collect([...$exported, ...$leftOut])->diff($tables)->values()->all())->toBe([])
        ->and(array_intersect($exported, $leftOut))->toBe([])
        ->and(array_filter(PersonalDataExport::LEFT_OUT, fn (string $reason) => trim($reason) === ''))->toBe([]);
});

it('gives a student everything the platform holds about them, and nothing of anyone else', function () {
    $this->travelTo(Carbon::parse('2026-12-16 12:00:00', 'UTC'));

    $student = User::factory()->create([
        'name' => 'Javier Morales',
        'email' => 'javier@example.es',
        'phone' => '+34 600 000 001',
        'billing_nif' => '12345678Z',
        'offer_emails_opted_out_at' => now()->subDay(),
    ]);
    $someoneElse = User::factory()->create(['email' => 'otra@example.es']);
    $admin = User::factory()->create(['role' => 'admin']);

    $course = Course::factory()->create(['title_es' => 'CONSTRUYE']);
    $module = Module::factory()->create(['course_id' => $course->id, 'title_es' => 'El solar']);
    [$first, $second] = Lesson::factory()->count(2)
        ->sequence(['title_es' => 'Buscar el solar'], ['title_es' => 'Comprar el solar'])
        ->create(['module_id' => $module->id]);

    // Orders: one paid with a coupon and invoiced, then refunded in part.
    $coupon = Coupon::factory()->create(['code' => 'BIENVENIDA']);
    $order = Order::factory()->for($student)->create([
        'course_id' => $course->id, 'coupon_id' => $coupon->id, 'discount_percent' => 20,
        'amount' => 400, 'method' => 'manual_transfer', 'status' => 'paid',
        'admin_note' => 'Transferencia recibida.', 'paid_at' => now()->subDays(10),
        'refunded_c' => 5000, 'refunded_at' => now()->subDays(2),
    ]);
    $invoice = Invoice::factory()->create(['order_id' => $order->id, 'number' => 'FAC-2026-00042']);
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'order_id' => $order->id]);
    $othersOrder = Order::factory()->for($someoneElse)->create(['course_id' => $course->id]);

    // Learning.
    LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $first->id, 'last_position_seconds' => 610, 'completed_at' => now()->subDays(5)]);
    LessonProgress::factory()->create(['user_id' => $student->id, 'lesson_id' => $second->id, 'last_position_seconds' => 42]);
    LessonProgress::factory()->create(['user_id' => $someoneElse->id, 'lesson_id' => $first->id]);

    $quiz = Quiz::factory()->forModule($module)->create(['title_es' => 'Quiz del solar']);
    QuizAttempt::query()->create([
        'quiz_id' => $quiz->id, 'user_id' => $student->id, 'answers' => [1 => 'C', 2 => 'B', 3 => 'B', 4 => 'B'],
        'score' => 3, 'total' => 4, 'passed' => true, 'started_at' => now()->subDays(4), 'submitted_at' => now()->subDays(4)->addMinutes(6),
    ]);
    QuizAttempt::query()->create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'total' => 4, 'started_at' => now()->subHour()]);

    $step = ChecklistItem::factory()->create(['module_id' => $module->id, 'text_es' => 'Pedir la nota simple.']);
    $student->checkedChecklistItems()->attach($step);
    $someoneElse->checkedChecklistItems()->attach(ChecklistItem::factory()->create(['module_id' => $module->id, 'text_es' => 'Otro paso.']));

    CustomTask::factory()->create(['user_id' => $student->id, 'module_id' => $module->id, 'body' => 'Llamar al notario.', 'is_done' => true]);
    CustomTask::factory()->create(['user_id' => $someoneElse->id, 'module_id' => $module->id, 'body' => 'La tarea de otra persona.']);
    FinancialScenario::query()->create(['user_id' => $student->id, 'name' => 'Solar de la calle Mayor', 'inputs' => ['B5' => 250000]]);
    FinancialScenario::query()->create(['user_id' => $someoneElse->id, 'name' => 'El escenario de otra persona', 'inputs' => []]);
    Review::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'rating' => 5, 'body' => 'Muy útil.', 'status' => 'rejected', 'admin_note' => 'Sin datos personales, por favor.']);
    Review::factory()->create(['user_id' => $someoneElse->id, 'course_id' => $course->id, 'body' => 'La reseña de otra persona.']);

    // Nicolás IA.
    $conversation = AssistantConversation::query()->create(['user_id' => $student->id, 'title' => '¿Qué es una nota simple?']);
    AssistantMessage::query()->create(['conversation_id' => $conversation->id, 'role' => 'user', 'content' => '¿Qué es una nota simple?']);
    AssistantMessage::query()->create(['conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'Un extracto del Registro de la Propiedad.', 'sources' => [['title' => 'Lección 1.2']]]);
    AssistantConversation::query()->create(['user_id' => $someoneElse->id, 'title' => 'La pregunta de otra persona']);
    AssistantCreditEntry::query()->create(['user_id' => $student->id, 'delta' => 100, 'reason' => 'monthly', 'period' => '2026-12']);
    AssistantTrace::query()->create([
        'user_id' => $student->id, 'conversation_id' => $conversation->id, 'route' => 'small', 'status' => 'ok',
        'model' => 'small-model', 'credits' => 1, 'chunks' => [['id' => 7]], 'flags' => ['internal-guard-flag'], 'error' => null,
    ]);

    // Offers, devices, the newsletter.
    UserOffer::query()->create(['user_id' => $student->id, 'stage' => 'after_purchase', 'triggered_at' => now()->subDays(9), 'emailed_at' => now()->subDays(8)]);
    $sessionId = str_repeat('s', 40);
    DB::table('sessions')->insert([
        'id' => $sessionId, 'user_id' => $student->id, 'ip_address' => '203.0.113.7',
        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
        'payload' => 'the-session-payload', 'last_activity' => now()->subMinutes(5)->timestamp,
    ]);
    DB::table('sessions')->insert(['id' => str_repeat('o', 40), 'user_id' => $someoneElse->id, 'ip_address' => '198.51.100.99', 'user_agent' => 'curl/8', 'payload' => 'x', 'last_activity' => now()->timestamp]);
    $subscriber = NewsletterSubscriber::query()->create([
        'email' => 'javier@example.es', 'locale' => 'es', 'source' => 'landing', 'status' => 'confirmed',
        'consent_ip' => '203.0.113.7', 'confirmation_sent_at' => now()->subDays(20), 'confirmed_at' => now()->subDays(19), 'confirmed_ip' => '203.0.113.8',
    ]);
    DB::table('password_reset_tokens')->insert(['email' => 'javier@example.es', 'token' => 'the-hashed-reset-token', 'created_at' => now()]);

    // What the platform recorded: by the student, about the student, their order and invoice.
    AuditLog::record($student, 'content.rate_limited', $student, ['path' => 'api/learn/x']);
    AuditLog::record($admin, 'order.approved', $order);
    AuditLog::record($admin, 'invoice.sent', $invoice);
    AuditLog::record(null, 'assistant.credits_granted', $student, ['credits' => 20]);
    AuditLog::record($admin, 'order.approved', $othersOrder);
    AuditLog::record($someoneElse, 'content.rate_limited', $someoneElse);

    $response = $this->actingAs($student)->get('/api/me/export')->assertOk();
    $export = $response->json();

    expect($export['account'])->toMatchArray([
        'name' => 'Javier Morales', 'email' => 'javier@example.es', 'phone' => '+34 600 000 001',
        'offer_emails_opted_out_at' => '2026-12-15T12:00:00.000000Z',
    ])
        ->and($export['billing']['fiscal_id'])->toBe('12345678Z')
        ->and($export['orders'])->toHaveCount(1)
        ->and($export['orders'][0])->toMatchArray([
            'course' => 'CONSTRUYE', 'amount_eur' => 400, 'discount_percent' => 20, 'coupon' => 'BIENVENIDA',
            'status' => 'paid', 'note_from_the_academy' => 'Transferencia recibida.',
            'refunded_eur' => 50, 'refunded_at' => '2026-12-14T12:00:00.000000Z', 'invoice' => 'FAC-2026-00042',
        ])
        ->and($export['enrollments'])->toHaveCount(1)
        ->and($export['lessons'])->toBe([
            ['lesson' => 'Buscar el solar', 'first_opened_at' => '2026-12-16T12:00:00.000000Z', 'video_position_seconds' => 610, 'completed_at' => '2026-12-11T12:00:00.000000Z'],
            ['lesson' => 'Comprar el solar', 'first_opened_at' => '2026-12-16T12:00:00.000000Z', 'video_position_seconds' => 42, 'completed_at' => null],
        ])
        ->and($export['quiz_attempts'])->toBe([
            ['quiz' => 'Quiz del solar', 'started_at' => '2026-12-12T12:00:00.000000Z', 'submitted_at' => '2026-12-12T12:06:00.000000Z', 'score' => 3, 'total' => 4, 'passed' => true],
            ['quiz' => 'Quiz del solar', 'started_at' => '2026-12-16T11:00:00.000000Z', 'submitted_at' => null, 'score' => null, 'total' => 4, 'passed' => null],
        ])
        ->and($export['checklist'])->toBe([['step' => 'Pedir la nota simple.', 'checked_at' => '2026-12-16T12:00:00.000000Z']])
        ->and($export['tasks'])->toBe([['module' => 'El solar', 'task' => 'Llamar al notario.', 'done' => true, 'created_at' => '2026-12-16T12:00:00.000000Z']])
        ->and($export['scenarios'])->toHaveCount(1)
        ->and($export['scenarios'][0])->toMatchArray(['name' => 'Solar de la calle Mayor', 'inputs' => ['B5' => 250000]])
        ->and($export['reviews'])->toHaveCount(1)
        ->and($export['reviews'][0])->toMatchArray(['rating' => 5, 'text' => 'Muy útil.', 'status' => 'rejected', 'note_from_the_academy' => 'Sin datos personales, por favor.'])
        ->and($export['assistant']['conversations'])->toHaveCount(1)
        ->and(array_column($export['assistant']['conversations'][0]['messages'], 'text'))->toBe(['¿Qué es una nota simple?', 'Un extracto del Registro de la Propiedad.'])
        ->and(array_column($export['assistant']['conversations'][0]['messages'], 'from'))->toBe(['user', 'assistant'])
        ->and($export['assistant']['credits'])->toBe([['change' => 100, 'reason' => 'monthly', 'month' => '2026-12', 'note' => null, 'at' => '2026-12-16T12:00:00.000000Z']])
        ->and($export['assistant']['questions'])->toBe([['at' => '2026-12-16T12:00:00.000000Z', 'model' => 'small-model', 'status' => 'ok', 'credits' => 1]])
        ->and($export['offers'])->toHaveCount(1)
        ->and($export['offers'][0])->toMatchArray(['moment' => 'after_purchase', 'reached_at' => '2026-12-07T12:00:00.000000Z', 'emailed_at' => '2026-12-08T12:00:00.000000Z'])
        ->and($export['devices'])->toHaveCount(1)
        ->and($export['devices'][0])->toMatchArray(['ip' => '203.0.113.7', 'browser' => 'Safari', 'system' => 'iPhone', 'last_active_at' => '2026-12-16T11:55:00.000000Z'])
        ->and($export['newsletter'])->toMatchArray([
            'status' => 'confirmed', 'signed_up_from_ip' => '203.0.113.7', 'confirmed_at' => '2026-11-27T12:00:00.000000Z', 'confirmed_from_ip' => '203.0.113.8',
        ])
        ->and($export['records'])->toBe([
            ['action' => 'content.rate_limited', 'by' => 'you', 'details' => ['path' => 'api/learn/x'], 'at' => '2026-12-16T12:00:00.000000Z'],
            ['action' => 'order.approved', 'by' => 'the academy', 'details' => null, 'at' => '2026-12-16T12:00:00.000000Z'],
            ['action' => 'invoice.sent', 'by' => 'the academy', 'details' => null, 'at' => '2026-12-16T12:00:00.000000Z'],
            ['action' => 'assistant.credits_granted', 'by' => 'the platform', 'details' => ['credits' => 20], 'at' => '2026-12-16T12:00:00.000000Z'],
        ]);

    // Nothing in it works as a key, gives a quiz's answers away or names the admin.
    $file = $response->getContent();
    foreach ([$sessionId, 'the-session-payload', $subscriber->token, $subscriber->unsubscribe_token, 'the-hashed-reset-token', 'internal-guard-flag', '"answers"', $admin->email, $admin->name] as $secret) {
        expect($file)->not->toContain($secret);
    }
});

it('keeps every other person\'s quiz attempts, credits, questions, offers and newsletter row out of the export', function () {
    $student = User::factory()->create(['email' => 'javier@example.es']);
    $other = User::factory()->create(['email' => 'otra@example.es']);
    $module = Module::factory()->create(['course_id' => Course::factory()->create()->id]);
    $quiz = Quiz::factory()->forModule($module)->create();

    // Everything below is someone else's: none of it is the student's to download.
    QuizAttempt::query()->create(['quiz_id' => $quiz->id, 'user_id' => $other->id, 'score' => 1, 'total' => 4, 'passed' => false, 'started_at' => now(), 'submitted_at' => now()]);
    AssistantCreditEntry::query()->create(['user_id' => $other->id, 'delta' => 77, 'reason' => 'monthly', 'period' => '2026-12']);
    $conversation = AssistantConversation::query()->create(['user_id' => $other->id, 'title' => 'La pregunta de otra persona']);
    AssistantTrace::query()->create(['user_id' => $other->id, 'conversation_id' => $conversation->id, 'route' => 'small', 'status' => 'ok', 'model' => 'the-other-model', 'credits' => 3]);
    UserOffer::query()->create(['user_id' => $other->id, 'stage' => 'after_purchase', 'triggered_at' => now()]);
    NewsletterSubscriber::query()->create(['email' => 'otra@example.es', 'status' => 'confirmed', 'consent_ip' => '198.51.100.99', 'confirmed_at' => now()]);

    $response = $this->actingAs($student)->get('/api/me/export')->assertOk();
    $export = $response->json();

    expect($export['quiz_attempts'])->toBe([])
        ->and($export['assistant']['credits'])->toBe([])
        ->and($export['assistant']['questions'])->toBe([])
        ->and($export['offers'])->toBe([])
        ->and($export['newsletter'])->toBeNull()
        ->and($response->getContent())->not->toContain('198.51.100.99')
        ->and($response->getContent())->not->toContain('the-other-model');
});
