<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * The quizzes and the final exam are graded on the server. A module's quiz is
 * paid content like its lessons; the exam is for students with the whole
 * course; the answer key only leaves the server after a module quiz is
 * submitted, and never for the exam.
 */
function quizCourse(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    [$owned, $locked] = Module::factory()->count(2)
        ->sequence(fn ($seq) => ['order' => $seq->index + 1])
        ->create(['course_id' => $course->id]);

    return [$course, $owned, $locked];
}

function studentOwning(Module $module): User
{
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $module->course_id, 'module_id' => $module->id]);

    return $student;
}

it('gives a module quiz to the owners of its module, without the answers', function () {
    [, $owned, $locked] = quizCourse();
    $quiz = Quiz::factory()->forModule($owned)->create();
    $lockedQuiz = Quiz::factory()->forModule($locked)->create();
    $student = studentOwning($owned);

    $this->getJson("/api/quizzes/{$quiz->id}")->assertUnauthorized();

    $response = $this->actingAs($student)->getJson("/api/quizzes/{$quiz->id}")->assertOk();

    expect($response->json('data.questions'))->toHaveCount(4)
        ->and($response->json('data.questions.0.opciones.0'))->toBe(['letra' => 'A', 'texto' => 'Opción A de la pregunta 1'])
        ->and($response->getContent())->not->toContain('correcta');

    // The quiz of a module the student has not bought stays closed, at every door.
    $this->actingAs($student)->getJson("/api/quizzes/{$lockedQuiz->id}")->assertForbidden();
    $this->actingAs($student)->postJson("/api/quizzes/{$lockedQuiz->id}/attempts")->assertForbidden();
});

it('lists each quiz in the outline without a question or an answer, the exam\'s included', function () {
    [$course, $owned] = quizCourse();
    Quiz::factory()->forModule($owned)->create();
    Quiz::factory()->finalExam($course)->create();
    $full = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $full->id, 'course_id' => $course->id, 'module_id' => null]);

    $outline = $this->actingAs($full)->getJson("/api/courses/{$course->slug}/learn")->assertOk();

    expect($outline->json('data.modules.0.quiz.questions_count'))->toBe(4)
        ->and($outline->json('data.course.final_exam.questions_count'))->toBe(4)
        ->and($outline->getContent())->not->toContain('Pregunta 1')->not->toContain('Opción B')->not->toContain('correcta');
});

it('grades on the server, keeps the attempt, and then shows the right answers', function () {
    [, $owned] = quizCourse();
    $quiz = Quiz::factory()->forModule($owned)->create();
    $student = studentOwning($owned);

    $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.open_attempt.id');

    // Three right of four: the pass mark is 3.
    $result = $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", [
        'answers' => ['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'A'],
    ])->assertOk()->json('data');

    expect($result['score'])->toBe(3)
        ->and($result['total'])->toBe(4)
        ->and($result['passed'])->toBeTrue()
        ->and($result['results'][3])->toBe(['numero' => 4, 'answer' => 'A', 'is_correct' => false, 'correct_answer' => 'B']);

    $attempt = QuizAttempt::query()->findOrFail($attemptId);
    expect($attempt->score)->toBe(3)->and($attempt->submitted_at)->not->toBeNull();

    // One submission per attempt. A second sheet (the answer to the first
    // was lost on the way, or another tab sent it) is refused with the
    // grading on record, the first sheet's.
    $again = $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'B']])
        ->assertStatus(409)
        ->assertJsonPath('message', __('This attempt has already been submitted.'))
        ->json('data');
    expect($again)->toBe($result);

    // The player shows the result on the module.
    $module = collect($this->actingAs($student)->getJson("/api/courses/{$owned->course->slug}/learn")->json('data.modules'))
        ->firstWhere('id', $owned->id);
    expect($module['quiz'])->toMatchArray(['passed' => true, 'best_score' => 3, 'attempts_count' => 1]);
});

it('grades an attempt once when another tab\'s sheet is recorded while this one is on its way', function () {
    [, $owned] = quizCourse();
    $student = studentOwning($owned);
    $quiz = Quiz::factory()->forModule($owned)->create();
    $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")->assertCreated()->json('data.open_attempt.id');
    $attempt = QuizAttempt::query()->findOrFail($attemptId);

    // The other tab's sheet, all four right, is recorded right after this request first reads the attempt.
    changeRowOnFirstRead($attempt, [
        'answers' => json_encode(['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B']),
        'score' => 4, 'passed' => true, 'submitted_at' => now(),
    ]);

    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'A', '2' => 'A', '3' => 'A', '4' => 'A']])
        ->assertConflict()
        ->assertJsonPath('data.score', 4)
        ->assertJsonPath('data.results.0.answer', 'B');

    expect($attempt->fresh()->score)->toBe(4)
        ->and($attempt->fresh()->answers)->toBe(['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B']);
});

it('fails an attempt below the pass mark, and refuses answers to questions that do not exist', function () {
    [, $owned] = quizCourse();
    $quiz = Quiz::factory()->forModule($owned)->create();
    $student = studentOwning($owned);

    $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")->json('data.open_attempt.id');

    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['9' => 'B']])
        ->assertUnprocessable()->assertJsonValidationErrors('answers');
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'Z']])
        ->assertUnprocessable();

    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'B', '2' => 'C']])
        ->assertOk()->assertJsonPath('data.score', 1)->assertJsonPath('data.passed', false);
});

it('does not let one student submit another student\'s attempt', function () {
    [, $owned] = quizCourse();
    $quiz = Quiz::factory()->forModule($owned)->create();
    $alice = studentOwning($owned);
    $bob = studentOwning($owned);

    $attemptId = $this->actingAs($alice)->postJson("/api/quizzes/{$quiz->id}/attempts")->json('data.open_attempt.id');

    $this->actingAs($bob)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'B']])
        ->assertNotFound();
});

it('keeps the final exam for students with the whole course', function () {
    [$course, $owned] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();

    $partial = studentOwning($owned);
    $this->actingAs($partial)->getJson("/api/quizzes/{$exam->id}")->assertForbidden();
    $this->actingAs($partial)->postJson("/api/quizzes/{$exam->id}/attempts")->assertForbidden();

    $full = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $full->id, 'course_id' => $course->id, 'module_id' => null]);

    // The questions only come with a running attempt, so the clock is honest.
    $this->actingAs($full)->getJson("/api/quizzes/{$exam->id}")->assertOk()
        ->assertJsonPath('data.questions', null)
        ->assertJsonPath('data.duration_minutes', 60);
});

it('times the final exam, resumes it on reload, and never reveals its key', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    $this->travelTo(now()->startOfMinute());
    $started = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()->json('data');
    expect($started['open_attempt']['expires_at'])->toBe(now()->addMinutes(60)->toIso8601String())
        ->and($started['questions'])->toHaveCount(4);

    // Reloading the page later resumes the same attempt and the same deadline.
    $this->travel(10)->minutes();
    $resumed = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->json('data.open_attempt');
    expect($resumed['id'])->toBe($started['open_attempt']['id'])
        ->and($resumed['expires_at'])->toBe($started['open_attempt']['expires_at']);

    $response = $this->actingAs($student)->postJson("/api/quiz-attempts/{$resumed['id']}/submit", [
        'answers' => ['1' => 'B', '2' => 'B', '3' => 'A', '4' => 'B'],
    ])->assertOk();

    // The score and nothing else: which answers were right would give the key
    // away, a few attempts at a time.
    expect($response->json('data.passed'))->toBeTrue()
        ->and($response->json('data.score'))->toBe(3)
        ->and($response->json('data'))->not->toHaveKey('results')
        ->and($response->getContent())->not->toContain('is_correct')
        ->and($response->getContent())->not->toContain('correct_answer');

    // Sent again: refused with the same score, and still nothing more.
    $again = $this->actingAs($student)->postJson("/api/quiz-attempts/{$resumed['id']}/submit", [
        'answers' => ['1' => 'A', '2' => 'A', '3' => 'A', '4' => 'A'],
    ])->assertStatus(409);
    expect($again->json('data'))->toBe($response->json('data'))
        ->and($again->getContent())->not->toContain('is_correct')
        ->and($again->getContent())->not->toContain('correct_answer');
});

it('lets the exam be taken again only a day after the last start, and not once passed', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);
    config(['curso.exam_retry_hours' => 24]);
    $this->travelTo(now()->startOfMinute());

    $first = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()
        ->assertJsonPath('data.retry_hours', 24)
        ->json('data.open_attempt');
    $nextAt = now()->addHours(24)->toIso8601String();

    // Failed: the answer says when the next attempt can start.
    $this->travel(30)->minutes();
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$first['id']}/submit", ['answers' => ['1' => 'A']])
        ->assertOk()
        ->assertJsonPath('data.passed', false)
        ->assertJsonPath('data.next_attempt_at', $nextAt);

    // Straight away, or 22 hours later: refused, with the time.
    foreach ([0, 22] as $hours) {
        $this->travel($hours)->hours();
        $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('next_attempt_at', $nextAt)
            ->assertJsonPath('message', __('You cannot take the exam again yet.'));
        $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")->assertOk()
            ->assertJsonPath('data.next_attempt_at', $nextAt)
            ->assertJsonPath('data.questions', null);
    }
    expect(QuizAttempt::query()->where('user_id', $student->id)->count())->toBe(1);

    // A day after the first start (it is 22 h 30 now): a new attempt, and it
    // can be passed.
    $this->travel(90)->minutes();
    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")->assertJsonPath('data.next_attempt_at', null);
    $second = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()->json('data.open_attempt');
    expect($second['id'])->not->toBe($first['id']);

    $this->actingAs($student)->postJson("/api/quiz-attempts/{$second['id']}/submit", [
        'answers' => ['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B'],
    ])->assertOk()->assertJsonPath('data.passed', true)->assertJsonPath('data.next_attempt_at', null);

    // Passed is passed: no new attempt, ever.
    $this->travel(30)->days();
    $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")
        ->assertStatus(409)
        ->assertJsonPath('message', __('You have already passed this exam.'));
    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")->assertJsonPath('data.next_attempt_at', null);
});

it('counts an exam left to run out like any other attempt', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);
    $this->travelTo(now()->startOfMinute());

    // Started, its questions read, never sent: the clock ran out.
    $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated();
    $this->travel(61)->minutes();

    $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertStatus(429);
});

it('closes an exam left to run out at its deadline, so it is in the history as the attempt it was', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);
    config(['curso.exam_retry_hours' => 24]);
    $this->travelTo(now()->startOfMinute());

    $abandoned = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->json('data.open_attempt');

    // Within the grace a sheet can still arrive: nothing is closed yet.
    $this->travel(61)->minutes();
    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")->assertJsonPath('data.attempts', []);

    // Past it, the attempt ends at its deadline: failed, not graded.
    $this->travel(2)->minutes();
    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")
        ->assertJsonPath('data.attempts.0.id', $abandoned['id'])
        ->assertJsonPath('data.attempts.0.score', 0)
        ->assertJsonPath('data.attempts.0.passed', false)
        ->assertJsonPath('data.attempts.0.submitted_at', $abandoned['expires_at']);

    // A sheet that turns up later is refused with that grading.
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$abandoned['id']}/submit", ['answers' => ['1' => 'B']])
        ->assertStatus(409)->assertJsonPath('data.score', 0)->assertJsonPath('data.passed', false);

    // The next start closes what it finds too, without the page being read.
    $this->travel(24)->hours();
    $second = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()->json('data.open_attempt');
    $this->travel(25)->hours();
    $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated();

    $closed = QuizAttempt::query()->findOrFail($second['id']);
    expect($closed->passed)->toBeFalse()
        ->and($closed->score)->toBe(0)
        ->and($closed->answers)->toBe([])
        ->and($closed->submitted_at->toIso8601String())->toBe($second['expires_at'])
        ->and(QuizAttempt::query()->where('user_id', $student->id)->whereNull('submitted_at')->count())->toBe(1);
});

it('opens one attempt when two starts arrive together: the second waits for the student and resumes the first', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    // Another start commits its attempt as this one begins.
    $other = null;
    $statements = [];
    $inside = false;
    Event::listen(TransactionBeginning::class, function () use (&$inside, &$other, $student, $exam) {
        if ($inside) {
            return;
        }
        $inside = true;
        $other = QuizAttempt::query()->create([
            'quiz_id' => $exam->id, 'user_id' => $student->id, 'total' => $exam->questionCount(),
            'started_at' => now(), 'expires_at' => now()->addMinutes(60),
        ]);
    });
    DB::listen(function ($query) use (&$statements, &$inside) {
        if ($inside) {
            $statements[] = $query->sql;
        }
    });

    $id = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->assertOk()->json('data.open_attempt.id');

    expect($id)->toBe($other->id)
        ->and(QuizAttempt::query()->where('user_id', $student->id)->count())->toBe(1);
    // The student's row is locked before any attempt is read or written.
    $first = collect($statements)->first(fn (string $sql) => ! str_starts_with($sql, 'insert into `quiz_attempts`'));
    expect($first)->toContain('from `users`')->toContain('for update');
});

it('gives the page the server\'s clock with the exam, to count it down on', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);
    $this->travelTo('2026-12-17 10:00:00.250');

    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")
        ->assertJsonPath('data.server_now', '2026-12-17T10:00:00.250000Z');
    $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")
        ->assertCreated()
        ->assertJsonPath('data.server_now', '2026-12-17T10:00:00.250000Z')
        ->assertJsonPath('data.open_attempt.expires_at', now()->addMinutes(60)->toIso8601String());
});

it('keeps the module quizzes open to retakes at once, with their answers', function () {
    [, $owned] = quizCourse();
    $quiz = Quiz::factory()->forModule($owned)->create();
    $student = studentOwning($owned);

    foreach (range(1, 3) as $round) {
        $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$quiz->id}/attempts")
            ->assertCreated()->assertJsonPath('data.retry_hours', null)->json('data.open_attempt.id');
        $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", ['answers' => ['1' => 'A']])
            ->assertOk()->assertJsonPath('data.results.0.correct_answer', 'B');
    }
});

it('closes an exam answered after its time as failed, without grading it', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->json('data.open_attempt.id');

    // Past the 60 minutes the attempt is no longer running…
    $this->travel(61)->minutes();
    $this->actingAs($student)->getJson("/api/quizzes/{$exam->id}")->assertJsonPath('data.open_attempt', null);

    // …and past the two minutes of grace for a slow connection, an answer
    // sheet closes it as failed instead of being graded: a conflict with the
    // attempt as it is (409, its message), not a mistake in the sheet.
    $this->travel(2)->minutes();
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", [
        'answers' => ['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B'],
    ])->assertConflict()
        ->assertJsonPath('message', __('The time for this exam is over. The attempt has been closed.'))
        ->assertJsonMissingPath('data');

    // Closed as a read of the quiz closes it: nothing of the sheet, at the moment it ran out.
    $attempt = QuizAttempt::query()->findOrFail($attemptId);
    expect($attempt->passed)->toBeFalse()
        ->and($attempt->score)->toBe(0)
        ->and($attempt->answers)->toBe([])
        ->and($attempt->submitted_at?->equalTo($attempt->expires_at))->toBeTrue();

    // Sent again, it is the sheet on record: graded already.
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", [
        'answers' => ['1' => 'B'],
    ])->assertConflict()->assertJsonPath('data.score', 0);
});

it('still grades an exam that arrives within the grace after its deadline', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

    $attemptId = $this->actingAs($student)->postJson("/api/quizzes/{$exam->id}/attempts")->json('data.open_attempt.id');

    // The browser submits at 0:00; the request lands a minute late.
    $this->travel(61)->minutes();
    $this->actingAs($student)->postJson("/api/quiz-attempts/{$attemptId}/submit", [
        'answers' => ['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B'],
    ])->assertOk()->assertJsonPath('data.score', 4);
});

it('grades an exam sheet that arrives in the last second of its grace, and closes one a second later', function () {
    [$course] = quizCourse();
    $exam = Quiz::factory()->finalExam($course)->create();
    [$onTime, $late] = User::factory()->count(2)->create();
    foreach ([$onTime, $late] as $student) {
        Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);
    }
    $sheet = ['answers' => ['1' => 'B', '2' => 'B', '3' => 'B', '4' => 'B']];

    $this->travelTo(now()->startOfMinute());
    $first = $this->actingAs($onTime)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()->json('data.open_attempt.id');
    $second = $this->actingAs($late)->postJson("/api/quizzes/{$exam->id}/attempts")->assertCreated()->json('data.open_attempt.id');

    // Sixty minutes, then the 120 seconds of grace to the second.
    $this->travel(60 * 60 + 120)->seconds();
    $this->actingAs($onTime)->postJson("/api/quiz-attempts/{$first}/submit", $sheet)->assertOk()->assertJsonPath('data.score', 4);

    $this->travel(1)->seconds();
    $this->actingAs($late)->postJson("/api/quiz-attempts/{$second}/submit", $sheet)->assertConflict();
    expect(QuizAttempt::query()->findOrFail($second)->score)->toBe(0);
});
