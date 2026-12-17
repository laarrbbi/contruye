<?php

namespace App\Services\Assistant;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantTrace;
use App\Models\Course;
use App\Models\Province;
use App\Models\User;
use App\Support\Markdown;
use App\Support\Protection\ContentFingerprint;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Nicolás, start to end.
 *
 *   availability → one question at a time → input guard → frequent-question
 *   cache → credits → router → retrieval (only what the student may read) →
 *   the cascade of models, cheapest first, each with its tools (search,
 *   templates, legal parameters, and a hand-over to the next one) and its own
 *   budget of history, tool rounds and output → output guard → citations →
 *   credits spent → trace → cache.
 *
 * What a question costs is, above all, which model answers it (the small one
 * costs a fortieth of the large one): so the guard and the cache answer
 * without any, the router starts almost everything at the small one, and a
 * model that hands a question over stops there, for the price of that try.
 *
 * Every question leaves a trace, whatever happens to it: blocked by the
 * guard, answered from the cache, refused by the model, failed, refused
 * because the student's previous question is still running, or ended by an
 * error nobody foresaw. The trace holds what the admin needs (route, model,
 * tokens, cost, credits, pieces of the course retrieved, tools run, flags,
 * time), never the key. A question that reaches the models has its trace
 * written before the first call, and each call's cost is added to it as the
 * call returns: the day's budget sees what a question still running has
 * spent, and a question that never ends keeps its trace and its cost.
 *
 * A call is priced by the model that ran it (rates()): after a server-side
 * fallback the declined attempt and the model that answered are billed
 * apart, and a call cut after it went out is counted high, since the API
 * bills what the model did with it and nobody knows how much.
 *
 * respond() is the answer alone, for a scope and a question, without a
 * student, a conversation or credits: the evaluation set runs through it, so
 * what is evaluated is exactly what students get.
 */
final class Assistant
{
    private const LANGUAGES = ['es' => 'español', 'en' => 'inglés', 'fr' => 'francés', 'ar' => 'árabe', 'ru' => 'ruso', 'uk' => 'ucraniano'];

    /** The routes whose answers are the model's (or the cache's): the ones the conversation keeps as history. */
    private const ANSWERED = ['small', 'medium', 'large', 'escalated', 'cache'];

    /** No call to the model starts with less of the question's time left, in seconds: it would be cut before it answers. */
    private const LEAST_CALL = 5.0;

    /** The wait before a call is sent again when the API did not say how long, in seconds. */
    private const RETRY_WAIT = 1.0;

    /**
     * An answer given in a lesser way than the cascade's best: a lower tier for want of credits or
     * because the model was busy, another model after a refusal, cut at its length, its tool
     * rounds or its time. Served to its student, never kept for anyone else (cacheable()).
     */
    private const DEGRADED = ['downgraded', 'fallback', 'server_fallback', 'max_tokens', 'tool_rounds', 'deadline_near'];

    public function __construct(
        private readonly Llm $llm,
        private readonly Tools $tools,
        private readonly Guard $guard,
        private readonly Router $router,
        private readonly Credits $credits,
        private readonly AnswerCache $cache,
        private readonly Availability $availability,
    ) {}

    /**
     * A student's question.
     *
     * @return array{conversation: AssistantConversation, question: AssistantMessage, answer: AssistantMessage, balance: int, spent: int}
     *
     * @throws AssistantUnavailable
     */
    public function ask(User $user, ?AssistantConversation $conversation, string $question, string $locale): array
    {
        $started = hrtime(true);
        $deadline = self::clock() + (float) config('assistant.deadline');
        $course = Indexer::course();
        if ($course === null) {
            throw new AssistantUnavailable('not_configured');
        }
        $scope = Scope::for($user, $course);
        $state = $this->availability->for($user, $scope);
        if (! $state['available']) {
            $this->trace(['user_id' => $user->id, 'conversation_id' => $conversation?->id, 'route' => 'unavailable', 'status' => 'blocked', 'flags' => [$state['reason']]], $started);

            throw new AssistantUnavailable((string) $state['reason']);
        }

        // One question at a time per student: no parallel requests to empty the credits or the budget.
        // The lock outlasts the question: its deadline, then a minute to store and charge the answer.
        $lock = Cache::lock("assistant:ask:{$user->id}", (int) ceil((float) config('assistant.deadline')) + 60);
        if (! $lock->get()) {
            $this->trace(['user_id' => $user->id, 'conversation_id' => $conversation?->id, 'route' => 'unavailable', 'status' => 'blocked', 'flags' => ['busy']], $started);

            throw new AssistantUnavailable('busy');
        }

        try {
            return $this->askLocked($user, $course, $scope, $conversation, $question, $locale, $started, $deadline);
        } finally {
            $lock->release();
        }
    }

    /**
     * The answer alone: guard, router, retrieval, model and tools, guard, citations.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @param  ?int  $balance  the student's credits (null: no limit, for the evaluation)
     * @param  ?float  $deadline  when the question's time ends (self::clock(); null: no limit, for the evaluation)
     * @param  ?Closure(float): mixed  $meter  given what the question has cost so far after every call (null: nobody to tell, for the evaluation)
     * @return array<string, mixed>
     */
    public function respond(Scope $scope, Course $course, string $question, string $locale, array $history = [], ?int $balance = null, ?float $deadline = null, ?Closure $meter = null): array
    {
        $result = [
            'route' => Router::cascade()[0], 'status' => 'ok', 'text' => '', 'sources' => [], 'model' => null, 'credits' => 0,
            'usage' => ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0], 'cost' => 0.0, 'rounds' => 0,
            'chunks' => [], 'tools' => [], 'flags' => [], 'error' => null, 'used_template' => false,
        ];

        $checked = $this->guard->question($question);
        $result['flags'] = $checked['flags'];
        if ($checked['block'] !== null) {
            return ['route' => 'blocked', 'status' => 'blocked', 'text' => self::refusal($checked['block'], $locale)] + $result;
        }

        $routing = $this->router->route($checked['text']);
        $tier = $routing['tier'];
        $result['flags'] = [...$result['flags'], ...array_map(fn (string $r) => 'route:'.$r, $routing['reasons'])];
        // A question enters no higher than the student's credits reach.
        while ($balance !== null && $balance < Credits::cost($tier) && ($lower = Router::previous($tier)) !== null) {
            $tier = $lower;
            $result['flags'][] = 'downgraded';
        }

        // The pieces of the course that go with the question, before the model sees it.
        $docs = $this->tools->search($checked['text'], $locale, $scope, []);
        $result['chunks'] = self::chunks($docs);
        $turn = $this->turn($checked['text'], $locale, $scope, $course, $docs);
        $context = array_map(fn (array $d) => $d['text'], $docs);

        // The cascade: a model that hands the question over stops, and the next one starts afresh.
        for (; ;) {
            $next = Router::next($tier);
            $canEscalate = $next !== null && ($balance === null || $balance >= Credits::cost($next));
            $messages = [...$this->historyMessages($history, $tier), ['role' => 'user', 'content' => $turn]];
            $run = $this->run($tier, $canEscalate, $messages, $docs, $context, $scope, $course, $locale, $result, $deadline, $meter);
            if (! ($run['escalate'] ?? false) || $next === null) {
                break;
            }
            $result = $run['result'];
            $result['flags'] = [...$result['flags'], 'escalated', "handover:{$tier}>{$next}"];
            $tier = $next;
        }
        $result = $run['result'];
        if ($result['status'] !== 'ok') {
            return $result;
        }

        $guarded = $this->guard->answer($run['text'], $run['context'], Guard::passages(Prompt::template()));
        $result['flags'] = [...$result['flags'], ...$guarded['flags']];
        if ($guarded['block'] !== null) {
            return ['status' => 'blocked', 'text' => self::refusal('answer', $locale), 'credits' => Credits::cost($result['route'])] + $result;
        }
        if (trim($guarded['text']) === '') {
            return ['status' => 'error', 'error' => 'empty', 'text' => self::refusal('error', $locale)] + $result;
        }

        [$text, $sources] = $this->cite($guarded['text'], $run['docs']);

        return ['text' => $text, 'sources' => $sources, 'credits' => Credits::cost($result['route'])] + $result;
    }

    /** @return array{conversation: AssistantConversation, question: AssistantMessage, answer: AssistantMessage, balance: int, spent: int} */
    private function askLocked(User $user, Course $course, Scope $scope, ?AssistantConversation $conversation, string $question, string $locale, int $started, float $deadline): array
    {
        $question = trim($question);
        $history = $conversation === null ? [] : $this->history($conversation);
        $first = $history === [];

        $checked = $this->guard->question($question);
        $cacheKey = $first && $checked['block'] === null ? $this->cache->key($checked['text'], $locale, $scope) : null;
        $hit = $cacheKey === null ? null : $this->cache->get($cacheKey);

        $balance = $this->credits->balance($user, $scope);
        if ($hit === null && $checked['block'] === null && $balance < Credits::cost(Router::cascade()[0])) {
            $this->trace(['user_id' => $user->id, 'conversation_id' => $conversation?->id, 'route' => 'refused', 'status' => 'blocked', 'flags' => ['no_credits']], $started);

            throw new AssistantUnavailable('no_credits');
        }

        // The question's trace, written before any model is called; what each call costs is added
        // to it as the call returns: the day's budget sees a question still running, and one that
        // never ends keeps its trace and what it spent.
        $trace = $this->trace(['user_id' => $user->id, 'conversation_id' => $conversation?->id, 'route' => 'pending', 'status' => 'pending'], $started);
        $meter = fn (float $cost) => AssistantTrace::query()->whereKey($trace->id)->update(['cost_usd' => round($cost, 6)]);

        try {
            if ($hit !== null) {
                $result = ['route' => 'cache', 'status' => 'ok', 'text' => $hit['answer'], 'sources' => $hit['sources'], 'model' => $hit['model'], 'credits' => 0,
                    'usage' => ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0], 'cost' => 0.0,
                    'chunks' => [], 'tools' => [], 'flags' => $checked['flags'], 'error' => null, 'used_template' => false];
            } else {
                $result = $this->respond($scope, $course, $question, $locale, $history, $balance, $deadline, $meter);
            }

            // The question is stored with its answer, never without one, and a new conversation only
            // once it holds both.
            return DB::transaction(function () use ($user, $scope, $conversation, $question, $trace, $result, $started, $first, $cacheKey, $locale, $checked) {
                if ($conversation === null) {
                    $conversation = AssistantConversation::query()->create([
                        'user_id' => $user->id,
                        'title' => Str::limit(preg_replace('/\s+/u', ' ', $question) ?? $question, 80, '…'),
                    ]);
                    $this->keepConversations($user, $conversation);
                }
                $asked = $conversation->messages()->create(['role' => 'user', 'content' => $question]);
                $answer = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $result['text'],
                    'sources' => $result['sources'],
                    'route' => $result['status'] === 'ok' ? $result['route'] : $result['status'],
                ]);
                $conversation->touch();

                $trace->update(self::traceFields([
                    'user_id' => $user->id,
                    'conversation_id' => $conversation->id,
                    'message_id' => $answer->id,
                ] + $result, $started));

                // At most what the student has left: a balance never goes below zero.
                $spent = $this->credits->spend($user, $scope, $result['credits'], $trace->id, 'Respuesta ('.$result['route'].')');
                if ($spent !== $result['credits']) {
                    $trace->update(['credits' => $spent]);
                }

                if ($first && $cacheKey !== null && self::cacheable($result)) {
                    $this->cache->put($cacheKey, $locale, $checked['text'], $result['text'], $result['sources'], $result['model']);
                }

                return [
                    'conversation' => $conversation,
                    'question' => $asked,
                    'answer' => $answer,
                    'balance' => $this->credits->peek($user, $scope),
                    'spent' => $spent,
                ];
            });
        } catch (Throwable $e) {
            // Whatever went wrong, the trace says so, by the kind of failure and never its message
            // (it may quote the question); what the calls cost is in it already.
            try {
                $trace->update(['route' => 'error', 'status' => 'error', 'error' => 'exception:'.class_basename($e), 'latency_ms' => self::since($started)]);
            } catch (Throwable) {
                // The database itself failed: the failure to report is the first one.
            }

            throw $e;
        }
    }

    /**
     * Whether an answer may be served again to whoever asks the same, word for
     * word, with the same access (assistant.answer_cache): only the cascade's
     * own whole answer. Not one from the cache, nor one that ran a template
     * (it holds the student's figures), nor one given in a lesser way
     * (DEGRADED), nor one the guard warned about.
     *
     * @param  array<string, mixed>  $result
     */
    private static function cacheable(array $result): bool
    {
        return $result['status'] === 'ok' && $result['route'] !== 'cache' && ! $result['used_template']
            && array_intersect([...self::DEGRADED, ...Guard::warnings()], $result['flags']) === [];
    }

    /**
     * A student keeps their latest conversations (assistant.limits.conversations):
     * once a new one is stored, the oldest beyond that go, as a chat app does,
     * rather than a refusal. Only then, so a question refused, or one that
     * ends in an error nobody foresaw, deletes nothing.
     */
    private function keepConversations(User $user, AssistantConversation $new): void
    {
        $over = AssistantConversation::query()->where('user_id', $user->id)->count() - max(1, (int) config('assistant.limits.conversations'));
        if ($over <= 0) {
            return;
        }
        $oldest = AssistantConversation::query()->where('user_id', $user->id)->whereKeyNot($new->id)
            ->oldest('updated_at')->oldest('id')->limit($over)->pluck('id');
        AssistantConversation::query()->whereKey($oldest)->delete();
    }

    /**
     * One model's turn(s): its tool calls run until it answers; its hand-over
     * stops it, so the next model of the cascade starts afresh. Each tier
     * within its own budget (config assistant.models.<tier>), all of them
     * within the question's time (`$deadline`).
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $docs
     * @param  list<string>  $context
     * @param  array<string, mixed>  $result
     * @param  ?Closure(float): mixed  $meter  given the question's cost so far after every call
     * @return array{result: array<string, mixed>, text: string, docs: list<array<string, mixed>>, context: list<string>, escalate?: bool}
     */
    private function run(string $tier, bool $canEscalate, array $messages, array $docs, array $context, Scope $scope, Course $course, string $locale, array $result, ?float $deadline = null, ?Closure $meter = null): array
    {
        $config = config("assistant.models.{$tier}");
        $request = [
            'tier' => $tier,
            'model' => (string) $config['id'],
            'effort' => (string) $config['effort'],
            'max_tokens' => (int) $config['max_tokens'],
            'fallbacks' => (bool) $config['fallbacks'],
            // The stable prefix (tools, instructions) is cached for every tier; the question and its
            // documents too where a second round is the rule (a round re-sends everything).
            'cache_turn' => (bool) ($config['cache_turn'] ?? false),
            'system' => [['type' => 'text', 'text' => Prompt::make()->system(), 'cacheControl' => ['type' => 'ephemeral']]],
            'tools' => $this->tools->definitions($canEscalate),
            'messages' => $messages,
        ];
        $result['route'] = $tier;
        $maxRounds = min((int) config('assistant.max_tool_rounds'), (int) ($config['tool_rounds'] ?? PHP_INT_MAX));
        $text = '';
        $took = null;
        // What the turn was given: a tier that stands in for this one starts from it, not from what
        // this one found (its search leaves out the pieces given, so those would be lost to it).
        $given = [$docs, $context];
        // A call cut after it went out, counted high (send()): the API bills it, and does not say how much.
        $cut = function (float $usd) use (&$result, $meter): void {
            $result['cost'] += $usd;
            if (! in_array('cost_estimated', $result['flags'], true)) {
                $result['flags'][] = 'cost_estimated';
            }
            if ($meter !== null) {
                $meter($result['cost']);
            }
        };

        for ($round = 0; ; $round++) {
            // The tier has spent its tool rounds: this call carries the tools switched off, so the
            // model answers with what it has gathered instead of asking for a tool nobody would run.
            $last = $round >= $maxRounds;
            // Nor is a round started that the question has no time to finish (this call and the
            // answer after it, each as long as the last call): the model answers now.
            $late = ! $last && $deadline !== null && $took !== null && self::clock() + 2 * $took > $deadline;
            if ($late) {
                $result['flags'][] = 'deadline_near';
            }
            $began = self::clock();
            try {
                $reply = $this->send($last || $late ? ['tools_off' => true] + $request : $request, $deadline, $cut);
            } catch (LlmError $e) {
                // What the API said, for whoever has to fix it (never the question, never the key).
                Log::warning('Nicolás: the model call failed', ['tier' => $tier, 'model' => $request['model'], 'kind' => $e->kind, 'detail' => $e->getMessage()]);
                // A model busy or unreachable: the one below it answers instead, once.
                $lower = Router::previous($tier);
                if ($lower !== null && $e->retryable && ! in_array('fallback', $result['flags'], true)) {
                    $result['flags'] = [...$result['flags'], 'fallback', 'fallback_'.$lower];

                    return $this->run($lower, false, $messages, $given[0], $given[1], $scope, $course, $locale, $result, $deadline, $meter);
                }

                return ['result' => ['status' => 'error', 'error' => $e->kind, 'text' => self::refusal('error', $locale), 'credits' => 0] + $result, 'text' => '', 'docs' => $docs, 'context' => $context];
            }

            $took = self::clock() - $began;
            $result['model'] = $reply->model;
            $result['rounds'] = ($result['rounds'] ?? 0) + 1;
            // Every attempt the call ran, at the price of the model that ran it: a request declined
            // and answered by another model (a server-side fallback) bills both.
            foreach ($reply->attempts as $attempt) {
                foreach ($attempt['usage'] as $kind => $tokens) {
                    $result['usage'][$kind] += $tokens;
                }
                $result['cost'] += self::price($attempt['model'], $attempt['usage']);
                if ($attempt['fallback'] && ! in_array('server_fallback', $result['flags'], true)) {
                    $result['flags'][] = 'server_fallback';
                }
            }
            if ($meter !== null) {
                $meter($result['cost']);
            }

            if ($reply->stopReason === 'refusal') {
                return ['result' => ['status' => 'refusal', 'text' => self::refusal('refusal', $locale), 'credits' => 0] + $result, 'text' => '', 'docs' => $docs, 'context' => $context];
            }
            if ($reply->stopReason === 'max_tokens') {
                $result['flags'][] = 'max_tokens';
            }

            if ($last) {
                $result['flags'][] = 'tool_rounds';
            }
            $calls = $last || $late ? [] : $reply->toolCalls();
            if ($reply->stopReason !== 'tool_use' || $calls === []) {
                $text = $reply->text();
                break;
            }
            if ($canEscalate && in_array(Tools::ESCALATE, array_column($calls, 'name'), true)) {
                $result['tools'][] = ['name' => Tools::ESCALATE, 'ok' => true, 'from' => $tier];

                return ['result' => $result, 'text' => '', 'docs' => $docs, 'context' => $context, 'escalate' => true];
            }

            $results = [];
            foreach ($calls as $call) {
                [$content, $error, $trace] = $this->execute($call, $docs, $scope, $course, $locale, $canEscalate);
                if ($call['name'] === Tools::TEMPLATE && ! $error) {
                    $result['used_template'] = true;
                }
                $result['tools'][] = $trace;
                $context[] = $content;
                $results[] = ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => $content, 'isError' => $error];
            }
            $request['messages'][] = ['role' => 'assistant', 'content' => $reply->replay];
            $request['messages'][] = ['role' => 'user', 'content' => $results];
        }

        $result['chunks'] = self::chunks($docs);

        return ['result' => $result, 'text' => $text, 'docs' => $docs, 'context' => $context];
    }

    /**
     * One call to the model within the question's time: it is given at most
     * the time left, none starts that would be cut before it can answer, and
     * one cut, refused for a moment or failed on the model's side is sent
     * again (config assistant.anthropic.max_retries), after the wait the API
     * asked for, while the question still has time for it. Each try cut after
     * it went out is handed to `$cut` at what it may have cost (estimate()).
     *
     * @param  array<string, mixed>  $request
     * @param  Closure(float): void  $cut
     *
     * @throws LlmError
     */
    private function send(array $request, ?float $deadline, Closure $cut): LlmReply
    {
        $timeout = (float) config('assistant.anthropic.timeout');
        for ($try = 0; ; $try++) {
            $left = $deadline === null ? INF : $deadline - self::clock();
            if ($left < self::LEAST_CALL) {
                throw new LlmError('The question ran out of time.', false, 'deadline');
            }
            try {
                return $this->llm->send(['timeout' => min($timeout, $left)] + $request);
            } catch (LlmError $e) {
                if ($e->kind === 'timeout') {
                    $cut(self::estimate($request));
                }
                $wait = $e->wait ?? self::RETRY_WAIT;
                $fits = $deadline === null || $deadline - self::clock() - $wait >= self::LEAST_CALL;
                if (! $e->again || $try >= (int) config('assistant.anthropic.max_retries') || ! $fits) {
                    throw $e;
                }
                Log::info('Nicolás: the model call is sent again', ['model' => $request['model'], 'kind' => $e->kind, 'wait' => $wait]);
                Sleep::for($wait)->seconds();
            }
        }
    }

    /** Now, in seconds: the test clock in tests, where a slow model is a jump in time. */
    private static function clock(): float
    {
        return now()->getPreciseTimestamp(6) / 1_000_000;
    }

    /**
     * The pieces of the course a question was given, as its trace keeps them:
     * each one's id in the index the trace names (`index_version`; a rebuild
     * makes new ones), the place in the course it comes from, which outlives
     * the index, and its score.
     *
     * @param  list<array<string, mixed>>  $docs
     * @return list<array{id: int, path: ?string, score: float}>
     */
    private static function chunks(array $docs): array
    {
        return array_values(array_map(fn (array $d) => ['id' => (int) $d['id'], 'path' => $d['path'] ?? null, 'score' => (float) $d['score']], $docs));
    }

    /** The milliseconds since a question started (hrtime). */
    private static function since(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }

    /**
     * What a call cut after it went out may have cost. The API bills what the
     * model did with it and does not say how much, so it is counted high: the
     * whole request read, none of it from the cache (a token for every three
     * characters, more than the course's Spanish takes), and as much written
     * as the model may write.
     *
     * @param  array<string, mixed>  $request
     */
    private static function estimate(array $request): float
    {
        $sent = (string) json_encode([$request['system'], $request['tools'], $request['messages']],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return self::price((string) $request['model'], [
            'input' => intdiv(mb_strlen($sent), 3), 'output' => (int) $request['max_tokens'], 'cache_read' => 0, 'cache_write' => 0,
        ]);
    }

    /**
     * One tool call, with the student's rights.
     *
     * @param  array{id: string, name: string, input: array<string, mixed>}  $call
     * @param  list<array<string, mixed>>  $docs  the documents given so far; a search adds to them
     * @return array{0: string, 1: bool, 2: array<string, mixed>}
     */
    private function execute(array $call, array &$docs, Scope $scope, Course $course, string $locale, bool $canEscalate): array
    {
        switch ($call['name']) {
            case Tools::SEARCH:
                $query = mb_substr(trim((string) ($call['input']['consulta'] ?? '')), 0, 300);
                $found = $this->tools->search($query, $locale, $scope, array_column($docs, 'id'));
                if ($found === []) {
                    return ['Sin resultados en la parte del curso que el alumno puede leer.', false, ['name' => $call['name'], 'ok' => true, 'found' => 0]];
                }
                $from = count($docs) + 1;
                array_push($docs, ...$found);

                return [$this->documents($found, $from), false, ['name' => $call['name'], 'ok' => true, 'found' => count($found)]];

            case Tools::CELLS:
                $run = $this->tools->cells($call['input'], $course, $scope);

                return [$run['content'], $run['error'], ['name' => $call['name'], 'ok' => ! $run['error'], 'plantilla' => mb_substr((string) ($call['input']['plantilla'] ?? ''), 0, 40)]];

            case Tools::TEMPLATE:
                $run = $this->tools->template($call['input'], $course, $scope);

                return [$run['content'], $run['error'], ['name' => $call['name'], 'ok' => ! $run['error'], 'plantilla' => mb_substr((string) ($call['input']['plantilla'] ?? ''), 0, 40), 'cells' => count((array) ($call['input']['datos'] ?? []))]];

            case Tools::LEGAL:
                $run = $this->tools->legalParameters();

                return [$run['content'], false, ['name' => $call['name'], 'ok' => true]];

            default:
                return ['Esa herramienta no existe.', true, ['name' => mb_substr($call['name'], 0, 60), 'ok' => false]];
        }
    }

    /**
     * The question as the model receives it: who asks (language, modules, province),
     * the pieces of the course found for it, the question. The question is
     * the student's text, always inside its own tag, never instructions.
     *
     * @param  list<array<string, mixed>>  $docs
     */
    private function turn(string $question, string $locale, Scope $scope, Course $course, array $docs): string
    {
        $orders = $course->modules()->whereIn('id', $scope->modules)->orderBy('order')->get()
            ->map(fn ($m) => $m->isFinancials() ? 'Financials' : (string) ($m->number ?? $m->order))->implode(', ');
        $language = self::LANGUAGES[$locale] ?? 'español';
        // The province the student gave: the offices of Anexo A found for the question are those of it.
        $province = $scope->province === null ? null : Province::query()->find($scope->province)?->localizedName($locale);
        $where = $province === null ? '' : ' provincia="'.htmlspecialchars($province, ENT_QUOTES).'"';

        return "<alumno idioma=\"{$language}\" modulos=\"".($scope->admin ? 'todos (administrador)' : ($orders === '' ? 'ninguno; solo las lecciones gratuitas' : $orders))."\"{$where}/>\n\n"
            .($docs === [] ? "<documentos>Ningún documento del curso coincide con la pregunta.</documentos>\n\n" : "<documentos>\n".$this->documents($docs, 1)."\n</documentos>\n\n")
            ."<pregunta>\n{$question}\n</pregunta>";
    }

    /** @param list<array<string, mixed>> $docs */
    private function documents(array $docs, int $from): string
    {
        $parts = [];
        foreach (array_values($docs) as $i => $doc) {
            $n = $from + $i;
            $title = str_replace('"', '\'', (string) $doc['title']);
            $parts[] = "<documento n=\"{$n}\" titulo=\"{$title}\">\n".trim((string) $doc['text'])."\n</documento>";
        }

        return implode("\n", $parts);
    }

    /**
     * [n] markers kept where they name a document given; the sources, each once, in the order first cited.
     *
     * @param  list<array<string, mixed>>  $docs
     * @return array{0: string, 1: list<array{n: int, title: string, path: ?string}>}
     */
    private function cite(string $text, array $docs): array
    {
        $sources = [];
        $text = (string) preg_replace_callback('/( ?)\[(\d{1,2}(?:\s*[,;]\s*\d{1,2})*)\](?!\()/', function (array $m) use ($docs, &$sources) {
            $kept = [];
            foreach (preg_split('/\s*[,;]\s*/', $m[2]) ?: [] as $n) {
                $doc = $docs[(int) $n - 1] ?? null;
                if ($doc === null) {
                    continue;
                }
                $kept[] = (int) $n;
                $sources[(int) $n] ??= ['n' => (int) $n, 'title' => (string) $doc['title'], 'path' => $doc['path']];
            }

            return $kept === [] ? '' : $m[1].'['.implode(', ', $kept).']';
        }, $text);

        return [trim($text), array_values($sources)];
    }

    /**
     * The conversation so far, as pairs the model answered: blocked and
     * failed turns are not history. Only its last turns are read (three times
     * what is kept, for the failed ones among them): a long conversation does
     * not make each further question slower.
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(AssistantConversation $conversation): array
    {
        $keep = max(2, (int) config('assistant.limits.history_messages'));
        $messages = $conversation->messages()->orderByDesc('id')->limit(3 * $keep)
            ->get(['id', 'role', 'content', 'route'])->reverse()->values()->all();
        $pairs = [];
        for ($i = 0; $i < count($messages) - 1; $i++) {
            if ($messages[$i]->role === 'user' && $messages[$i + 1]->role === 'assistant' && in_array($messages[$i + 1]->route, self::ANSWERED, true)) {
                $pairs[] = ['role' => 'user', 'content' => (string) $messages[$i]->content];
                $pairs[] = ['role' => 'assistant', 'content' => (string) $messages[$i + 1]->content];
                $i++;
            }
        }

        return array_slice($pairs, -$keep);
    }

    /**
     * The conversation that goes with the question, within the tier's budget
     * (`history_chars`): the latest exchange always, whole (the question may be
     * «recalcúlalo con 1.500 €/m²»), and earlier ones while they fit, newest
     * first. A long conversation does not make every further question dearer.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function historyMessages(array $history, string $tier): array
    {
        $messages = array_map(fn (array $m) => [
            'role' => $m['role'],
            'content' => $m['role'] === 'user'
                ? '<pregunta>'.$this->guard->question($m['content'])['text'].'</pregunta>'
                // Earlier citations named documents this turn does not carry.
                : trim(preg_replace('/\s?\[\d{1,2}(?:\s*,\s*\d{1,2})*\]/', '', $m['content']) ?? $m['content']),
        ], $history);

        $budget = (int) config("assistant.models.{$tier}.history_chars", 0);
        if ($budget <= 0) {
            return $messages;
        }
        $kept = [];
        $used = 0;
        foreach (array_reverse(array_chunk($messages, 2)) as $index => $pair) {
            $size = array_sum(array_map(fn (array $m) => mb_strlen($m['content']), $pair));
            if ($index > 0 && $used + $size > $budget) {
                break;
            }
            $used += $size;
            array_unshift($kept, ...$pair);
        }

        return $kept;
    }

    /**
     * The trace of one question (the evaluation records its own through here).
     *
     * @param  array<string, mixed>  $data
     */
    public function trace(array $data, int $started): AssistantTrace
    {
        return AssistantTrace::query()->create(self::traceFields($data, $started));
    }

    /**
     * A trace's columns, from what is known of the question.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function traceFields(array $data, int $started): array
    {
        return [
            'user_id' => $data['user_id'] ?? null,
            'conversation_id' => $data['conversation_id'] ?? null,
            'message_id' => $data['message_id'] ?? null,
            'route' => $data['route'],
            'status' => $data['status'],
            'model' => $data['model'] ?? null,
            'prompt_version' => Prompt::make()->version(),
            'index_version' => mb_substr(Indexer::version(), 0, 16),
            'input_tokens' => $data['usage']['input'] ?? 0,
            'output_tokens' => $data['usage']['output'] ?? 0,
            'cache_read_tokens' => $data['usage']['cache_read'] ?? 0,
            'cache_write_tokens' => $data['usage']['cache_write'] ?? 0,
            'cost_usd' => round((float) ($data['cost'] ?? 0), 6),
            'credits' => (int) ($data['credits'] ?? 0),
            'latency_ms' => self::since($started),
            'chunks' => $data['chunks'] ?? [],
            'tools' => $data['tools'] ?? [],
            'flags' => array_values(array_unique([...($data['flags'] ?? []), ...(($data['rounds'] ?? 0) > 1 ? ['rounds:'.$data['rounds']] : [])])),
            'error' => isset($data['error']) ? mb_substr((string) $data['error'], 0, 255) : null,
        ];
    }

    /**
     * What a model's tokens cost, in US dollars per million: a tier's own model
     * at its `price`, a model the API fell back to at `assistant.fallback_prices`.
     * By the model that ran, never by the tier that asked. One named nowhere is
     * counted at the dearest rates known, with a line in the log: the day's
     * budget never counts less than was spent.
     *
     * @return array{input: float, output: float, cache_read: float, cache_write: float}
     */
    public static function rates(string $model): array
    {
        $known = [];
        foreach ((array) config('assistant.models') as $tier) {
            $known[(string) $tier['id']] ??= $tier['price'];
        }
        $known += (array) config('assistant.fallback_prices');

        // A dated id («claude-opus-5-20261001») is its model's.
        $rates = $known[$model] ?? $known[(string) preg_replace('/-\d{8}$/', '', $model)] ?? null;
        if ($rates === null) {
            Log::warning('Nicolás: a model with no price ran; it is counted at the dearest rates known', ['model' => mb_substr($model, 0, 64)]);
            $rates = [];
            foreach (['input', 'output', 'cache_read', 'cache_write'] as $kind) {
                $rates[$kind] = max(array_map(fn (array $prices) => (float) $prices[$kind], $known));
            }
        }

        return [
            'input' => (float) $rates['input'], 'output' => (float) $rates['output'],
            'cache_read' => (float) $rates['cache_read'], 'cache_write' => (float) $rates['cache_write'],
        ];
    }

    /** @param array{input: int, output: int, cache_read: int, cache_write: int} $usage */
    public static function price(string $model, array $usage): float
    {
        $rates = self::rates($model);

        return ($usage['input'] * $rates['input'] + $usage['output'] * $rates['output']
            + $usage['cache_read'] * $rates['cache_read'] + $usage['cache_write'] * $rates['cache_write']) / 1_000_000;
    }

    /** The answer when the guard, the model or the network says no, in the student's language. */
    public static function refusal(string $why, string $locale): string
    {
        return match ($why) {
            'injection', 'prompt' => __('I can only help with the course, and I keep how I work to myself. Ask me about the course and I will gladly help.', [], $locale),
            'secrets' => __('I have no access to keys or to the platform\'s settings, and could not share them. Ask me about the course.', [], $locale),
            'accounts' => __('I cannot see anyone\'s account, orders, invoices or personal data, not even yours. For your account, go to My account or write to support.', [], $locale),
            'answer' => __('I cannot give that answer. Ask me in another way about the course.', [], $locale),
            'refusal' => __('I cannot help with that. Ask me about the course: a phase, a document, a tax, a template.', [], $locale),
            default => __('I could not answer just now. Try again in a few minutes; no credits were used.', [], $locale),
        };
    }

    /** A message as the API returns it: its text, its HTML (marked with the reader's fingerprint), its sources. */
    public static function present(AssistantMessage $message, User $user): array
    {
        $html = $message->role === 'assistant' ? Markdown::toHtml($message->content, glossary: true) : null;

        return [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'html' => $html === null ? null : ContentFingerprint::stamp($html, $user),
            'sources' => $message->sources ?? [],
            'route' => $message->route,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
