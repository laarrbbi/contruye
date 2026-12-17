<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCourseAccess;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The quiz that closes each module and the final exam.
 *
 * - A module quiz is for the owners of its module; the final exam is for
 *   students with the whole course.
 * - The questions go out without their answers. The answer key never leaves
 *   the server before an attempt is submitted; grading happens here.
 * - The final exam is timed: an attempt carries its deadline from the moment
 *   it starts, and an answer sheet that arrives after it (plus a short grace
 *   for the network) is closed as failed, not graded.
 * - After a module quiz the student sees the right answers, to learn from
 *   them, and can take it again at once. After the exam they see their score
 *   and nothing else: which answers were right, or unlimited instant
 *   retakes, gave its key away in a few attempts. The exam is taken again
 *   once `curso.exam_retry_hours` have passed since the last start, and not
 *   at all once passed.
 */
class QuizController extends Controller
{
    use AuthorizesCourseAccess;

    /** Seconds accepted after an exam's deadline, for a slow connection. */
    public const GRACE_SECONDS = 120;

    public function show(Request $request, Quiz $quiz): JsonResponse
    {
        $user = $request->user();
        $this->authorizeQuiz($user, $quiz);

        $this->closeRunOutAttempts($user, $quiz);
        $open = $this->openAttempt($user, $quiz);

        return response()->json(['data' => [
            ...$this->meta($quiz),
            // A module quiz can be read at any time; the exam's questions
            // only come with a running attempt, so its clock is honest.
            'questions' => $quiz->isFinal() ? ($open ? $quiz->questionsForStudent() : null) : $quiz->questionsForStudent(),
            'open_attempt' => $open ? $this->attemptMeta($open) : null,
            'attempts' => $this->history($user, $quiz),
            // The exam: when a new attempt can start, if not now.
            'next_attempt_at' => $quiz->isFinal() && $open === null
                ? $this->nextExamAttemptAt($user, $quiz)?->toIso8601String()
                : null,
            // The page counts the exam down on this clock, not the device's.
            'server_now' => now()->toISOString(),
        ]]);
    }

    public function start(Request $request, Quiz $quiz): JsonResponse
    {
        $user = $request->user();
        $this->authorizeQuiz($user, $quiz);

        // One start at a time for a student: two clicks must not open two
        // attempts, nor both slip past the exam's wait.
        $attempt = DB::transaction(function () use ($user, $quiz): QuizAttempt {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            $this->closeRunOutAttempts($user, $quiz);

            // Starting again resumes the running attempt: reloading the exam
            // page must not reset its clock.
            $open = $this->openAttempt($user, $quiz);

            if ($open !== null) {
                return $open;
            }

            if ($quiz->isFinal()) {
                $this->refuseExamRetake($user, $quiz);
            }

            return QuizAttempt::query()->create([
                'quiz_id' => $quiz->id,
                'user_id' => $user->id,
                'total' => $quiz->questionCount(),
                'started_at' => now(),
                'expires_at' => $quiz->duration_minutes ? now()->addMinutes($quiz->duration_minutes) : null,
            ]);
        });

        // A new attempt is created (201); the running one, resumed, is not (200).
        return response()->json(['data' => [
            ...$this->meta($quiz),
            'questions' => $quiz->questionsForStudent(),
            'open_attempt' => $this->attemptMeta($attempt),
            'server_now' => now()->toISOString(),
        ]], $attempt->wasRecentlyCreated ? 201 : 200);
    }

    public function submit(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $user = $request->user();
        abort_unless($attempt->user_id === $user->id, 404);

        $quiz = $attempt->quiz;
        $this->authorizeQuiz($user, $quiz);

        $answers = $request->validate([
            'answers' => ['present', 'array'],
            'answers.*' => ['nullable', 'string', 'in:A,B,C,D,E'],
        ])['answers'];

        $key = $quiz->answerKey();
        $unknown = array_diff(array_map('intval', array_keys($answers)), array_keys($key));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['answers' => [__('Some answers do not match a question of this quiz.')]]);
        }

        $late = $attempt->expires_at !== null
            && now()->greaterThan($attempt->expires_at->copy()->addSeconds(self::GRACE_SECONDS));

        // One submission per attempt, even when two arrive at once.
        $graded = DB::transaction(function () use ($attempt, $answers, $key, $quiz, $late) {
            $locked = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($locked->submitted_at !== null) {
                return null;
            }

            if ($late) {
                // Past its time and the grace, the attempt has run out: it is
                // closed as a read of the quiz closes it (closeRunOutAttempts),
                // with nothing, at the moment it ran out.
                $locked->update(['answers' => [], 'score' => 0, 'passed' => false, 'submitted_at' => $locked->expires_at]);

                return $locked;
            }

            $score = count(array_filter(
                $key,
                fn (string $letter, int $number) => ($answers[$number] ?? $answers[(string) $number] ?? null) === $letter,
                ARRAY_FILTER_USE_BOTH,
            ));

            $locked->update([
                'answers' => $answers,
                'score' => $score,
                'passed' => $score >= $quiz->pass_mark,
                'submitted_at' => now(),
            ]);

            return $locked;
        });

        if ($graded === null) {
            // Graded already: the answer to the first sheet was lost on the
            // way, or another tab or device sent the same attempt. The
            // refusal carries the grading on record, as the first answer did.
            $recorded = $attempt->refresh();

            return response()->json([
                'message' => __('This attempt has already been submitted.'),
                'data' => $this->gradedSheet($user, $quiz, $recorded, $recorded->answers ?? []),
            ], 409);
        }

        if ($late) {
            // A conflict with the attempt as it is, not a mistake in the sheet:
            // nothing of it counts, and the quiz, read again, shows it closed.
            return response()->json(['message' => __('The time for this exam is over. The attempt has been closed.')], 409);
        }

        return response()->json(['data' => $this->gradedSheet($user, $quiz, $graded, $answers)]);
    }

    /**
     * A graded attempt as its student reads it. The exam's sheet comes back
     * as a score: which answers were right is the key, one attempt at a time
     * (constitution III). A module quiz is for learning: every answer and the
     * right one.
     *
     * @param  array<int|string, string|null>  $answers
     * @return array<string, mixed>
     */
    private function gradedSheet(User $user, Quiz $quiz, QuizAttempt $graded, array $answers): array
    {
        if ($quiz->isFinal()) {
            return [
                ...$this->attemptMeta($graded),
                'next_attempt_at' => $graded->passed ? null : $this->nextExamAttemptAt($user, $quiz)?->toIso8601String(),
            ];
        }

        $key = $quiz->answerKey();

        return [
            ...$this->attemptMeta($graded),
            'results' => array_map(fn (int $number, string $letter) => [
                'numero' => $number,
                'answer' => $answers[$number] ?? $answers[(string) $number] ?? null,
                'is_correct' => ($answers[$number] ?? $answers[(string) $number] ?? null) === $letter,
                'correct_answer' => $letter,
            ], array_keys($key), $key),
        ];
    }

    /**
     * No new exam attempt once the exam is passed, nor before the wait since
     * the last start is over. With a score for every sheet, unlimited
     * instant retakes found the key one changed answer at a time.
     */
    private function refuseExamRetake(User $user, Quiz $quiz): void
    {
        if (QuizAttempt::query()->where('quiz_id', $quiz->id)->where('user_id', $user->id)->where('passed', true)->exists()) {
            throw new HttpResponseException(response()->json([
                'message' => __('You have already passed this exam.'),
            ], 409));
        }

        $next = $this->nextExamAttemptAt($user, $quiz);

        if ($next !== null) {
            throw new HttpResponseException(response()->json([
                'message' => __('You cannot take the exam again yet.'),
                'next_attempt_at' => $next->toIso8601String(),
            ], 429, ['Retry-After' => (string) max(1, (int) ceil(now()->diffInSeconds($next)))]));
        }
    }

    /**
     * When the student may start the exam again, or null if now: the wait
     * counts from the start of the last attempt, sent, abandoned or run out.
     */
    private function nextExamAttemptAt(User $user, Quiz $quiz): ?CarbonInterface
    {
        $lastStart = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first(['started_at'])
            ?->started_at;

        $next = $lastStart?->copy()->addHours($this->examRetryHours());

        return $next !== null && $next->isFuture() ? $next : null;
    }

    /** Hours between two starts of the exam: the owner's setting, at least one. */
    private function examRetryHours(): int
    {
        return max(1, (int) config('curso.exam_retry_hours'));
    }

    private function authorizeQuiz(User $user, Quiz $quiz): void
    {
        if ($quiz->isFinal()) {
            $this->authorizeCourseAccess($user, $quiz->course);
            $this->authorizeFullAccess($user, $quiz->course);

            return;
        }

        abort_if($quiz->module === null, 404);
        $this->authorizeModuleAccess($user, $quiz->module);
    }

    /**
     * An exam attempt whose time and grace ran out with no sheet ends as a
     * sheet that comes too late does: failed and not graded, at its deadline.
     * It is then in the student's history and the course outline as the
     * attempt it was, instead of staying open for ever. The update checks
     * that no sheet was recorded in the meantime.
     */
    private function closeRunOutAttempts(User $user, Quiz $quiz): void
    {
        QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->whereNull('submitted_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now()->subSeconds(self::GRACE_SECONDS))
            ->update([
                'answers' => '[]',
                'score' => 0,
                'passed' => false,
                'submitted_at' => DB::raw('expires_at'),
            ]);
    }

    private function openAttempt(User $user, Quiz $quiz): ?QuizAttempt
    {
        return QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->whereNull('submitted_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(Quiz $quiz): array
    {
        return [
            'id' => $quiz->id,
            'kind' => $quiz->kind,
            'module_id' => $quiz->module_id,
            'title' => $quiz->localizedTitle(),
            'pass_mark' => $quiz->pass_mark,
            'questions_count' => $quiz->questionCount(),
            'duration_minutes' => $quiz->duration_minutes,
            // The exam's wait between two starts; a module quiz has none.
            'retry_hours' => $quiz->isFinal() ? $this->examRetryHours() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attemptMeta(QuizAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'started_at' => $attempt->started_at->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'score' => $attempt->score,
            'total' => $attempt->total,
            'passed' => $attempt->passed,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(User $user, Quiz $quiz): array
    {
        return QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->whereNotNull('submitted_at')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (QuizAttempt $attempt) => $this->attemptMeta($attempt))
            ->all();
    }
}
