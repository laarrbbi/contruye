<?php

use App\Models\ContentBlock;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Partner;
use App\Models\Quiz;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rules the code keeps, stated by the schema: a write that forgets one is
 * refused by the database instead of stored.
 */
it('takes in each status-like column the values the code writes, and nothing else', function (string $table, string $column, array $values, int $id) {
    foreach ($values as $value) {
        DB::table($table)->where('id', $id)->update([$column => $value]);
        expect(DB::table($table)->where('id', $id)->value($column))->toBe($value);
    }

    expect(fn () => DB::table($table)->where('id', $id)->update([$column => 'unknown']))->toThrow(QueryException::class);
})->with([
    'reviews' => ['reviews', 'status', ['pending', 'approved', 'rejected'], fn () => Review::factory()->create()->id],
    'modules' => ['modules', 'kind', ['phase', Module::KIND_FINANCIALS], fn () => Module::factory()->create()->id],
    'quizzes' => ['quizzes', 'kind', Quiz::KINDS, fn () => Quiz::factory()->forModule(Module::factory()->create())->create()->id],
    'content blocks' => ['content_blocks', 'type', ContentBlock::TYPES, fn () => ContentBlock::query()->create(['module_id' => Module::factory()->create()->id, 'type' => 'overview', 'order' => 1])->id],
    'course documents' => ['course_documents', 'access', CourseDocument::ACCESS, fn () => CourseDocument::query()->create(['course_id' => Course::factory()->create()->id, 'slug' => 'introduccion', 'title_es' => 'Introducción', 'body_es' => 'Texto.', 'access' => 'enrolled'])->id],
    'partners' => ['partners', 'category', Partner::CATEGORIES, fn () => Partner::factory()->create()->id],
    'offers' => ['offers', 'stage', Offer::STAGES, function () {
        // The three slots exist from the start: one row goes through the stages alone.
        Offer::query()->where('stage', '!=', 'after_purchase')->delete();

        return Offer::query()->value('id');
    }],
    'user offers' => ['user_offers', 'stage', Offer::STAGES, fn () => DB::table('user_offers')->insertGetId(['user_id' => User::factory()->create()->id, 'stage' => 'after_purchase', 'triggered_at' => now()])],
    'credit ledger' => ['assistant_credit_ledger', 'reason', ['monthly', 'spend', 'grant'], fn () => DB::table('assistant_credit_ledger')->insertGetId(['user_id' => User::factory()->create()->id, 'delta' => 10, 'reason' => 'grant', 'period' => '2026-12', 'created_at' => now()])],
    'assistant messages' => ['assistant_messages', 'role', ['user', 'assistant'], fn () => DB::table('assistant_messages')->insertGetId([
        'conversation_id' => DB::table('assistant_conversations')->insertGetId(['user_id' => User::factory()->create()->id, 'title' => 'Pregunta']),
        'role' => 'user', 'content' => '¿Qué es el ITP?',
    ])],
    'trace routes' => ['assistant_traces', 'route', ['pending', 'small', 'medium', 'large', 'cache', 'blocked', 'refused', 'unavailable', 'error'], fn () => DB::table('assistant_traces')->insertGetId(['route' => 'small', 'status' => 'ok'])],
    'trace statuses' => ['assistant_traces', 'status', ['pending', 'ok', 'blocked', 'refusal', 'error'], fn () => DB::table('assistant_traces')->insertGetId(['route' => 'small', 'status' => 'ok'])],
]);

it('names every state of an order the database takes, and no other', function () {
    $status = collect(Schema::getColumns('orders'))->firstWhere('name', 'status');
    preg_match_all("/'([a-z_]+)'/", $status['type'], $states);

    expect($states[1])->toEqualCanonicalizing(Order::STATUSES);
})->skip(fn () => DB::getDriverName() !== 'mysql', 'The state is an enum on MySQL only.');

it('gives a content block one owner, its module or its lesson', function () {
    $lesson = Lesson::factory()->create();

    ContentBlock::query()->create(['module_id' => $lesson->module_id, 'type' => 'overview', 'order' => 1]);
    ContentBlock::query()->create(['lesson_id' => $lesson->id, 'type' => 'legal', 'order' => 1]);

    expect(fn () => ContentBlock::query()->create(['type' => 'text', 'order' => 2]))->toThrow(QueryException::class)
        ->and(fn () => ContentBlock::query()->create(['module_id' => $lesson->module_id, 'lesson_id' => $lesson->id, 'type' => 'text', 'order' => 2]))->toThrow(QueryException::class)
        ->and(ContentBlock::query()->count())->toBe(2);
});

it('settles one order per Stripe checkout session', function () {
    Order::factory()->create(['stripe_session_id' => 'cs_test_one']);
    Order::factory()->count(2)->create(['stripe_session_id' => null]);

    expect(fn () => Order::factory()->create(['stripe_session_id' => 'cs_test_one']))->toThrow(QueryException::class);
});

it('gives a course one final exam at most, and its modules a quiz each', function () {
    $course = Course::factory()->create();
    Quiz::factory()->finalExam($course)->create();
    foreach (Module::factory()->count(2)->create(['course_id' => $course->id]) as $module) {
        Quiz::factory()->forModule($module)->create();
    }
    Quiz::factory()->finalExam(Course::factory()->create())->create();

    expect(fn () => Quiz::factory()->finalExam($course)->create())->toThrow(QueryException::class)
        ->and(Quiz::query()->where('course_id', $course->id)->count())->toBe(3);
});

it('keeps every piece of news with its title in Spanish', function () {
    DB::table('news_posts')->insert(['slug' => 'con-titulo', 'title_es' => 'Con título']);

    expect(fn () => DB::table('news_posts')->insert(['slug' => 'sin-titulo', 'title_es' => null]))->toThrow(QueryException::class);
});

it('refuses a second access to the same module with the functional key alone', function () {
    $student = User::factory()->create();
    $module = Module::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $module->course_id, 'module_id' => $module->id]);

    expect(Schema::hasIndex('enrollments', 'enrollments_user_id_course_id_module_id_unique'))->toBeFalse()
        ->and(fn () => Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $module->course_id, 'module_id' => $module->id]))
        ->toThrow(QueryException::class);
});

it('keeps one posting per word, piece and language, and compares the words exactly as the index wrote them', function () {
    $chunk = DB::table('assistant_chunks')->insertGetId(['locale' => 'ru', 'source_type' => 'lesson', 'source_id' => 1, 'access' => 'full',
        'title' => 'Урок', 'text' => 'Платёж по договору.', 'length' => 19]);
    $posting = fn (string $term) => ['locale' => 'ru', 'term' => $term, 'chunk_id' => $chunk, 'tf' => 1];

    DB::table('assistant_postings')->insert($posting('платеж'));
    expect(fn () => DB::table('assistant_postings')->insert($posting('платеж')))->toThrow(QueryException::class);

    // What a reader takes for the same letter, the tokenizer folds (Tokenizer::terms), the same way on
    // every database: to the database, as to SQLite, two spellings are two words.
    DB::table('assistant_postings')->insert($posting('платёж'));
    expect(DB::table('assistant_postings')->where('term', 'платеж')->count())->toBe(1)
        ->and(DB::table('assistant_postings')->where('term', 'ПЛАТЕЖ')->count())->toBe(0);
});

it('lets a trace outlive the answer it names, and keeps a student\'s credit ledger whole', function () {
    $student = User::factory()->create();
    $conversation = DB::table('assistant_conversations')->insertGetId(['user_id' => $student->id, 'title' => 'Pregunta']);
    $answer = DB::table('assistant_messages')->insertGetId(['conversation_id' => $conversation, 'role' => 'assistant', 'content' => 'Respuesta']);
    $trace = DB::table('assistant_traces')->insertGetId(['user_id' => $student->id, 'conversation_id' => $conversation, 'message_id' => $answer, 'route' => 'small', 'status' => 'ok']);

    // A trace names an answer that is there, or none: deleting the conversation forgets it.
    expect(fn () => DB::table('assistant_traces')->insert(['message_id' => $answer + 1000, 'route' => 'small', 'status' => 'ok']))->toThrow(QueryException::class);
    DB::table('assistant_conversations')->where('id', $conversation)->delete();
    expect((array) DB::table('assistant_traces')->where('id', $trace)->first(['conversation_id', 'message_id']))->toBe(['conversation_id' => null, 'message_id' => null]);

    // The ledger is the record of what a student was given and spent: it holds no refund (a failed
    // answer is never charged), and is never deleted with the student.
    DB::table('assistant_credit_ledger')->insert(['user_id' => $student->id, 'delta' => 100, 'reason' => 'monthly', 'period' => '2026-12']);
    expect(fn () => DB::table('assistant_credit_ledger')->insert(['user_id' => $student->id, 'delta' => 3, 'reason' => 'refund', 'period' => '2026-12']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('users')->where('id', $student->id)->delete())->toThrow(QueryException::class);

    // A student with no line in it goes, and their traces stay, nameless.
    $other = User::factory()->create();
    $kept = DB::table('assistant_traces')->insertGetId(['user_id' => $other->id, 'route' => 'small', 'status' => 'ok']);
    DB::table('users')->where('id', $other->id)->delete();
    expect(DB::table('assistant_traces')->where('id', $kept)->value('user_id'))->toBeNull();
});
