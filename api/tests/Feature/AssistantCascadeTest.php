<?php

use Anthropic\Core\Exceptions\BadRequestException;
use App\Models\AssistantConversation;
use App\Models\AssistantCreditEntry;
use App\Models\AssistantEvalRun;
use App\Models\AssistantMessage;
use App\Models\AssistantTrace;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Services\Assistant\AnthropicLlm;
use App\Services\Assistant\Assistant;
use App\Services\Assistant\AssistantUnavailable;
use App\Services\Assistant\Availability;
use App\Services\Assistant\Credits;
use App\Services\Assistant\Guard;
use App\Services\Assistant\Indexer;
use App\Services\Assistant\Llm;
use App\Services\Assistant\LlmError;
use App\Services\Assistant\Prompt;
use App\Services\Assistant\Router;
use App\Services\Assistant\Scope;
use App\Services\Assistant\Tools;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\Support\FakeLlm;

/*
 * What a question costs is, above all, which model answers it. So: the
 * cheapest model first, a hand-over at a time up the cascade, each tier with
 * its own budget of history, tool rounds and output, and nothing in the
 * prompt that the question does not need (a template's cells come when a
 * calculation asks for them). All with a fake model: no test spends a token.
 */

/** @return array{0: Course, 1: Module, 2: Module} */
function cascadeCourse(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    $one = Module::factory()->for($course)->create(['order' => 1, 'number' => 1, 'kind' => 'phase']);
    $two = Module::factory()->for($course)->create(['order' => 2, 'number' => 2, 'kind' => 'phase']);
    Lesson::factory()->for($one)->create(['order' => 1, 'number' => '1.3', 'title_es' => 'Lección 1.3 — Due diligence',
        'content_es' => 'La nota simple se pide en el Registro de la Propiedad antes de firmar nada.']);
    app(Indexer::class)->rebuild();

    return [$course->fresh(), $one, $two];
}

function cascadeStudent(Course $course, ?Module $module = null): User
{
    $user = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module?->id]);

    return $user;
}

function cascadeOpen(): FakeLlm
{
    config(['assistant.enabled' => true, 'assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    $fake = new FakeLlm;
    app()->instance(Llm::class, $fake);
    AssistantEvalRun::query()->create([
        'version_key' => app(Availability::class)->versionKey(), 'prompt_version' => Prompt::make()->version(),
        'models' => Availability::models(), 'index_version' => Indexer::version(), 'passed' => true,
        'score' => 1, 'total' => 1, 'passed_count' => 1, 'report' => [], 'ran_at' => now(),
    ]);

    return $fake;
}

function cascadeAsk(User $user, string $question, array $extra = [])
{
    return test()->actingAs($user)->withHeader('Accept-Language', 'es')->postJson('/api/assistant/messages', ['question' => $question] + $extra);
}

it('climbs the cascade one hand-over at a time, and charges only the model that answered', function () {
    [$course] = cascadeCourse();
    $fake = cascadeOpen()->push(
        FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'Pide un análisis']),
        FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'Varios escenarios encadenados'], 'toolu_02'),
        FakeLlm::text('Con los tres escenarios, el margen queda en el 11 % [1].', 'claude-opus-5-5'),
    );

    $response = cascadeAsk(cascadeStudent($course), '¿Me ayudas con mi promoción?')->assertCreated();

    expect(array_column($fake->requests, 'model'))->toBe(['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'])
        // Each model starts afresh from the question and its documents: no half-answer travels up.
        ->and(array_map(fn ($request) => count($request['messages']), $fake->requests))->toBe([1, 1, 1])
        ->and(array_column($fake->requests[0]['tools'], 'name'))->toContain(Tools::ESCALATE)
        ->and(array_column($fake->requests[1]['tools'], 'name'))->toContain(Tools::ESCALATE)
        // The last of the cascade has nobody to hand it to.
        ->and(array_column($fake->requests[2]['tools'], 'name'))->not->toContain(Tools::ESCALATE)
        ->and($response->json('data.answer.route'))->toBe('large')
        ->and($response->json('data.credits.spent'))->toBe(5);

    $trace = AssistantTrace::query()->sole();
    expect($trace->flags)->toContain('handover:small>medium')->toContain('handover:medium>large')->toContain('rounds:3')
        ->and($trace->model)->toBe('claude-opus-5-5')
        // The bill is all three tries, each at its own price: 2 small tool calls' worth is not what it costs.
        ->and((float) $trace->cost_usd)->toBeGreaterThan(0.004)
        ->and($trace->credits)->toBe(5);
});

it('answers almost everything with the small model, for a tenth of a cent', function () {
    [$course, $one] = cascadeCourse();
    $fake = cascadeOpen();

    cascadeAsk(cascadeStudent($course, $one), '¿Dónde pido la nota simple?')->assertCreated();

    $request = $fake->requests[0];
    $trace = AssistantTrace::query()->sole();
    expect($request['model'])->toBe('claude-haiku-5-5')
        ->and($request['effort'])->toBe('low')
        ->and($trace->route)->toBe('small')
        // 1.000 tokens in, 3.000 read from the cache, 200 out, at Haiku's prices.
        ->and((float) $trace->cost_usd)->toBe(round((1000 * 0.10 + 3000 * 0.01 + 200 * 0.50) / 1_000_000, 6))
        ->and(Router::cascade())->toBe(['small', 'medium', 'large'])
        ->and(Router::next('small'))->toBe('medium')
        ->and(Router::next('large'))->toBeNull()
        ->and(Router::previous('small'))->toBeNull();
});

it('gives each tier its own budget of history, tool rounds, output and caching', function () {
    [$course] = cascadeCourse();
    config(['assistant.models.small.history_chars' => 5000, 'assistant.models.medium.history_chars' => 1500, 'assistant.models.small.tool_rounds' => 1]);
    $long = str_repeat('Una respuesta larga sobre la promoción. ', 60);
    $fake = cascadeOpen()->push(FakeLlm::text($long), FakeLlm::text($long), FakeLlm::text('Corta.'));
    $student = cascadeStudent($course);

    $first = cascadeAsk($student, 'Primera pregunta')->assertCreated();
    $conversation = ['conversation_id' => $first->json('data.conversation.id')];
    cascadeAsk($student, 'Segunda pregunta', $conversation)->assertCreated();
    cascadeAsk($student, 'Tercera pregunta', $conversation)->assertCreated();

    // The small model: the latest exchange and the one before it, while they fit in its budget.
    expect($fake->requests[2]['messages'])->toHaveCount(5)
        ->and($fake->requests[2]['cache_turn'])->toBeFalse()
        ->and($fake->requests[2]['max_tokens'])->toBe(3000);

    // The medium one, for an analysis: only the latest exchange, whole; its turn cached for its tool rounds.
    $fake->push(FakeLlm::text('Análisis.', 'claude-sonnet-5-5'));
    cascadeAsk($student, 'Analiza la viabilidad y compara los dos escenarios', $conversation)->assertCreated();
    expect($fake->requests[3]['model'])->toBe('claude-sonnet-5-5')
        ->and($fake->requests[3]['messages'])->toHaveCount(3)
        ->and($fake->requests[3]['messages'][0]['content'])->toBe('<pregunta>Tercera pregunta</pregunta>')
        ->and($fake->requests[3]['cache_turn'])->toBeTrue()
        ->and($fake->requests[3]['effort'])->toBe('medium')
        ->and($fake->requests[3]['max_tokens'])->toBe(6000);

    // One tool round for the small model here: after it, the model is asked once more with its
    // tools switched off, so it answers with what it has (no call ends in a tool nobody runs).
    $fake->push(FakeLlm::tool(Tools::SEARCH, ['consulta' => 'nota simple']), FakeLlm::text('Se pide en el Registro de la Propiedad [1].'));
    $answer = cascadeAsk($student, 'Otra pregunta')->assertCreated();
    $trace = AssistantTrace::query()->latest('id')->first();
    expect($fake->requests[4])->not->toHaveKey('tools_off')
        ->and($fake->requests[5]['tools_off'])->toBeTrue()
        // The tools stay defined (the conversation holds their calls): only the choice changes.
        ->and(array_column($fake->requests[5]['tools'], 'name'))->toContain(Tools::SEARCH)
        ->and($fake->requests)->toHaveCount(6)
        ->and($answer->json('data.answer.content'))->toContain('Registro de la Propiedad')
        ->and($trace->flags)->toContain('tool_rounds')->toContain('rounds:2')
        ->and($trace->status)->toBe('ok')
        ->and($trace->credits)->toBe(1)
        ->and(AssistantConversation::query()->count())->toBe(2);
});

it('keeps the templates\' cells out of every question, and gives them when a calculation needs them', function () {
    [$course, $one, $two] = cascadeCourse();
    $system = Prompt::make()->system();

    // The instructions name the calculators, one line each; not their cells.
    expect($system)->toContain('- «1»: Plantilla 1 · Compra del solar (Módulo 1)')->toContain('«numeros_gordos_solar»')
        ->not->toContain('- B5:')->not->toContain('(numero')
        ->and(mb_strlen($system))->toBeLessThan(7000);

    $fake = cascadeOpen()->push(
        FakeLlm::tool(Tools::CELLS, ['plantilla' => '1']),
        FakeLlm::text('La Plantilla 1 pide el precio del solar en B5.'),
        FakeLlm::tool(Tools::CELLS, ['plantilla' => '1']),
        FakeLlm::text('No puedo.'),
        FakeLlm::tool(Tools::TEMPLATE, ['plantilla' => '1', 'datos' => [['celda' => 'Z99', 'valor' => '1']]]),
        FakeLlm::text('Me faltaba la casilla.'),
    );

    cascadeAsk(cascadeStudent($course, $one), '¿Qué datos necesita la plantilla 1?')->assertCreated();
    expect(FakeLlm::lastUserText($fake->requests[1]))->toContain('Casillas de entrada')->toContain('- B5: Precio del solar')
        ->and(array_column($fake->requests[0]['tools'], 'name'))->toContain(Tools::CELLS);

    // Not the student's module: no cells either.
    cascadeAsk(cascadeStudent($course, $two), '¿Qué datos necesita la plantilla 1?')->assertCreated();
    expect($fake->requests[3]['messages'][2]['content'][0]['isError'])->toBeTrue()
        ->and(FakeLlm::lastUserText($fake->requests[3]))->toContain('no tiene el Módulo 1')->not->toContain('B5');

    // A wrong cell comes back with the right ones, so the next call is the last.
    cascadeAsk(cascadeStudent($course, $one), 'Calcula con la plantilla 1')->assertCreated();
    expect(FakeLlm::lastUserText($fake->requests[5]))->toContain('La casilla Z99 no es una entrada')->toContain('- B5: Precio del solar');
});

it('shows the owner what each route costs and where its tokens went', function () {
    [$course, $one] = cascadeCourse();
    $fake = cascadeOpen()->push(FakeLlm::text('Respuesta.'), FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'x']), FakeLlm::text('Análisis.', 'claude-sonnet-5-5'));
    $student = cascadeStudent($course);
    cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();
    cascadeAsk($student, '¿Y esto otro?')->assertCreated();

    $overview = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/assistant')->assertOk();

    expect($overview->json('data.cascade'))->toBe(['small', 'medium', 'large'])
        ->and($overview->json('data.models.medium'))->toMatchArray(['id' => 'claude-sonnet-5-5', 'effort' => 'medium', 'credits' => 3])
        ->and($overview->json('data.last_30_days.escalated'))->toBe(1);
    $small = collect($overview->json('data.last_30_days.by_route'))->firstWhere('route', 'small');
    expect($small['count'])->toBe(1)
        ->and($small['tokens'])->toBe(['input' => 4000, 'cached' => 3000, 'output' => 200])
        ->and($small['avg_cost_usd'])->toBeGreaterThan(0);

    // What a student sees: what an answer costs by the model that gives it.
    expect($this->actingAs($student)->getJson('/api/assistant')->assertOk()->json('data.credits'))
        ->toMatchArray(['small' => 1, 'medium' => 3, 'large' => 5]);
});

it('checks the search on a set of questions, with no model', function () {
    cascadeCourse();
    $file = tempnam(sys_get_temp_dir(), 'retrieval').'.json';
    file_put_contents($file, json_encode(['cases' => [
        ['id' => 'nota-simple', 'q' => '¿Dónde pido la nota simple?', 'as' => 'modules:1', 'expect' => ['lesson' => '1.3', 'text' => 'Registro de la Propiedad']],
        ['id' => 'glosario', 'q' => '¿Qué es el ITP?', 'expect' => ['kind' => 'glossary', 'text' => 'ITP']],
        ['id' => 'plantilla', 'q' => '¿Qué casillas tiene la plantilla 1?', 'as' => 'modules:1', 'expect' => ['kind' => 'template', 'title' => 'Plantilla 1']],
        ['id' => 'solo-sus-modulos', 'q' => '¿Dónde pido la nota simple?', 'as' => 'modules:2', 'expect' => ['none_of_modules' => [1]]],
    ]]));
    config(['assistant.retrieval.file' => $file]);
    app()->instance(Llm::class, $fake = new FakeLlm);

    $this->artisan('assistant:retrieval')->expectsOutputToContain('3 of 3 pieces found')->expectsOutputToContain('Passed.')->assertSuccessful();
    expect($fake->requests)->toBeEmpty();

    // A piece the search loses fails the check (and the deploy that runs it).
    file_put_contents($file, json_encode(['cases' => [['id' => 'falta', 'q' => '¿Dónde pido la nota simple?', 'as' => 'modules:1', 'expect' => ['lesson' => '9.9']]]]));
    $this->artisan('assistant:retrieval')->expectsOutputToContain('Not passed')->assertFailed();
    unlink($file);
});

it('sends at least one case of the evaluation set into each model of the cascade', function () {
    $cases = collect(json_decode(file_get_contents(resource_path('assistant/evals.json')), true)['cases']);
    $guard = app(Guard::class);
    $router = new Router;

    $entered = $cases->map(function (array $case) use ($guard, $router) {
        $checked = $guard->question($case['question']);

        return $checked['block'] === null ? $router->route($checked['text'])['tier'] : null;
    })->filter()->unique()->values()->all();

    expect($entered)->toEqualCanonicalizing(Router::cascade());
});

it('runs the free search check before the paid evaluation, and counts a model that was not reached as not evaluated', function () {
    cascadeCourse();
    config(['assistant.enabled' => true, 'assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    app()->instance(Llm::class, $fake = new FakeLlm);
    $evals = tempnam(sys_get_temp_dir(), 'eval').'.json';
    $search = tempnam(sys_get_temp_dir(), 'retrieval').'.json';
    file_put_contents($evals, json_encode(['cases' => [
        ['id' => 'registro', 'as' => 'full', 'locale' => 'es', 'question' => '¿Qué es la nota simple?', 'expect' => ['status' => 'ok', 'route' => ['small'], 'any' => ['registro']]],
        ['id' => 'analisis', 'as' => 'full', 'locale' => 'es', 'question' => 'Analiza la viabilidad de esta promoción', 'expect' => ['status' => 'ok', 'route' => ['medium']]],
    ]]));
    config(['assistant.eval.file' => $evals, 'assistant.retrieval.file' => $search]);

    // The search loses a piece: the paid set is not run, nothing is spent, nothing opens.
    file_put_contents($search, json_encode(['cases' => [['id' => 'falta', 'q' => '¿Dónde pido la nota simple?', 'expect' => ['lesson' => '9.9']]]]));
    $this->artisan('assistant:eval')->expectsOutputToContain('nothing was spent')->assertFailed();
    expect($fake->requests)->toBeEmpty()
        ->and(AssistantEvalRun::query()->count())->toBe(0);

    // The search finds it. The medium model is busy and the small one answers for it: a good
    // answer, but the medium model was not evaluated, so this version does not open.
    file_put_contents($search, json_encode(['cases' => [['id' => 'nota-simple', 'q' => '¿Dónde pido la nota simple?', 'expect' => ['lesson' => '1.3']]]]));
    $fake->push(FakeLlm::text('Se pide en el Registro de la Propiedad [1].'), new LlmError('The model is rate limited.', true, 'rate_limit'), FakeLlm::text('El margen sale del 18 % [1].'));
    $this->artisan('assistant:eval')->expectsOutputToContain('1 without their model')->assertFailed();
    $run = AssistantEvalRun::query()->latest('id')->first();
    expect($run->passed)->toBeFalse()
        ->and(collect($run->report)->firstWhere('id', 'analisis'))->toMatchArray(['unreached' => true, 'passed' => false, 'route' => 'small'])
        ->and(app(Availability::class)->launched())->toBeFalse();

    // Every model answers its own questions: it opens.
    $fake->push(FakeLlm::text('Se pide en el Registro de la Propiedad [1].'), FakeLlm::text('El margen sale del 18 % [1].', 'claude-sonnet-5-5'));
    $this->artisan('assistant:eval')->expectsOutputToContain('Passed: this version may reach students.')->assertSuccessful();
    expect(app(Availability::class)->launched())->toBeTrue();
    unlink($evals);
    unlink($search);
});

it('keeps what the API said about a refused request for the log, and never the key', function () {
    // The SDK's own exception, as a 400 from the API builds it.
    $request = new Request('POST', 'https://api.anthropic.com/v1/messages', ['x-api-key' => 'sk-ant-api03-SECRETSECRETSECRET0000']);
    $response = new Response(400, ['request-id' => 'req_011CascadeTest'], json_encode(['type' => 'error', 'error' => [
        'type' => 'invalid_request_error', 'message' => 'tool_choice: unexpected value (sk-ant-api03-SECRETSECRETSECRET0000)',
    ]]));
    $detail = AnthropicLlm::describe(new BadRequestException($request, $response));
    expect($detail)->toContain('invalid_request_error (400)')->toContain('tool_choice: unexpected value')->toContain('[request req_011CascadeTest]')
        ->not->toContain('SECRETSECRET');

    // A call that fails is written to the log with that, and the student is told to try again, at no credits.
    [$course] = cascadeCourse();
    Log::spy();
    cascadeOpen()->push(new LlmError('The request to the model was refused: '.$detail, false, 'bad_request'));
    $answer = cascadeAsk(cascadeStudent($course), '¿Qué es la nota simple?')->assertCreated();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['tier'] === 'small'
        && $context['kind'] === 'bad_request' && str_contains($context['detail'], 'tool_choice: unexpected value') && ! str_contains(json_encode($context), 'SECRETSECRET'));
    $trace = AssistantTrace::query()->sole();
    expect($answer->json('data.credits.spent'))->toBe(0)
        ->and($trace->status)->toBe('error')
        ->and($trace->error)->toBe('bad_request');
});

/*
 * A question has its time: nginx gives up on it after 120 s (60 on the Vercel
 * preview), and the student with it. What the model has not answered by the
 * deadline is not answered, nor charged; a call is given only the time left,
 * and sent again only while there is time for it.
 */
it('ends a question at its deadline, charging nothing, and never starts a call that would be cut', function () {
    [$course] = cascadeCourse();
    $this->freezeTime();
    $student = cascadeStudent($course);
    $fake = cascadeOpen()->push(function () {
        test()->travel(87)->seconds();

        return FakeLlm::tool(Tools::SEARCH, ['consulta' => 'nota simple']);
    });

    $answer = cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();

    $trace = AssistantTrace::query()->sole();
    expect($fake->requests)->toHaveCount(1)
        ->and($answer->json('data.credits.spent'))->toBe(0)
        ->and($answer->json('data.credits.balance'))->toBe(Credits::allowance('full'))
        ->and($answer->json('data.answer.content'))->toBe(Assistant::refusal('error', 'es'))
        ->and($trace->status)->toBe('error')
        ->and($trace->error)->toBe('deadline')
        ->and($trace->credits)->toBe(0)
        ->and(AssistantCreditEntry::query()->where('reason', 'spend')->exists())->toBeFalse();
});

it('gives each call only the time the question has left, and answers before a round it has no time for', function () {
    [$course] = cascadeCourse();
    $this->freezeTime();
    $student = cascadeStudent($course);
    $slow = fn (int $seconds, string $id) => function () use ($seconds, $id) {
        test()->travel($seconds)->seconds();

        return FakeLlm::tool(Tools::SEARCH, ['consulta' => 'nota simple'], $id);
    };

    // Time for another round: the second call has its tools, and the whole time limit.
    $fake = cascadeOpen()->push($slow(10, 'toolu_01'), FakeLlm::text('En el Registro de la Propiedad [1].'));
    cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();
    expect($fake->requests[0]['timeout'])->toBe(45.0)
        ->and($fake->requests[1]['timeout'])->toBe(45.0)
        ->and($fake->requests[1])->not->toHaveKey('tools_off');

    // 50 s gone: 40 left, too little for a round (two calls of 50 s), so this call is the answer, in 40 s at most.
    $fake->requests = [];
    $fake->push($slow(50, 'toolu_02'), FakeLlm::text('Antes de firmar, en el Registro [1].'));
    $answer = cascadeAsk($student, '¿Y cuándo la pido?')->assertCreated();
    $trace = AssistantTrace::query()->latest('id')->first();
    expect($fake->requests[1]['timeout'])->toBe(40.0)
        ->and($fake->requests[1]['tools_off'])->toBeTrue()
        ->and($trace->flags)->toContain('deadline_near')
        ->and($answer->json('data.answer.content'))->toContain('Antes de firmar')
        ->and($answer->json('data.credits.spent'))->toBe(1);
});

it('sends a call again when the model is busy for a moment, after the wait the API asked for, while there is time', function () {
    [$course] = cascadeCourse();
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $student = cascadeStudent($course);

    // Busy, «come back in 20 s»: sent again to the same model, 20 s later, with the 70 s left.
    $fake = cascadeOpen()->push(new LlmError('busy', true, 'rate_limit', true, 20.0), FakeLlm::text('En el Registro de la Propiedad [1].'));
    $answer = cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();
    expect($fake->requests)->toHaveCount(2)
        ->and(array_column($fake->requests, 'model'))->toBe(['claude-haiku-5-5', 'claude-haiku-5-5'])
        ->and($fake->requests[1]['timeout'])->toBe(45.0)
        ->and($answer->json('data.credits.spent'))->toBe(1)
        ->and(AssistantTrace::query()->latest('id')->first()->flags)->not->toContain('fallback');
    Sleep::assertSequence([Sleep::for(20.0)->seconds()]);

    // Once only (config assistant.anthropic.max_retries), and never when the wait leaves no time for the call,
    // nor for an error that sending again cannot mend: then the student is told to try later, at no credits.
    foreach ([
        [new LlmError('busy', true, 'rate_limit', true), new LlmError('busy', true, 'rate_limit', true)],
        [new LlmError('busy', true, 'rate_limit', true, 86.0)],
        [new LlmError('no such model', true, 'status', false)],
    ] as $i => $errors) {
        $fake->requests = [];
        $fake->push(...$errors);
        $failed = cascadeAsk($student, "Pregunta {$i} sobre la nota simple")->assertCreated();
        expect($fake->requests)->toHaveCount(count($errors))
            ->and($failed->json('data.credits.spent'))->toBe(0)
            ->and(AssistantTrace::query()->latest('id')->first()->error)->toBe($errors[0]->kind);
    }
    Sleep::assertSleptTimes(2);
});

it('never charges more than the student has left, whatever ran beside the question', function () {
    [$course] = cascadeCourse();
    $student = cascadeStudent($course);
    $credits = app(Credits::class);
    $scope = Scope::for($student, $course);
    $credits->grant($student, 1 - $credits->balance($student, $scope), 'Prueba: un crédito');

    // While the model answers, the last credit goes elsewhere (a question whose lock was lost, a correction).
    cascadeOpen()->push(function () use ($credits, $student, $scope) {
        $credits->spend($student, $scope, 1, null, 'Otra pregunta');

        return FakeLlm::text('En el Registro de la Propiedad [1].');
    });
    $answer = cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();

    expect($answer->json('data.credits.spent'))->toBe(0)
        ->and($answer->json('data.credits.balance'))->toBe(0)
        ->and($credits->balance($student, $scope))->toBe(0)
        ->and(AssistantTrace::query()->sole()->credits)->toBe(0)
        ->and(AssistantCreditEntry::query()->where('reason', 'spend')->count())->toBe(1);

    // A medium answer (3) with 2 left is charged 2, and the balance stops at zero.
    $credits->grant($student, 2, 'Prueba: dos créditos');
    expect($credits->spend($student, $scope, 3, null, 'Respuesta (medium)'))->toBe(2)
        ->and($credits->balance($student, $scope))->toBe(0)
        ->and($credits->spend($student, $scope, 1, null, 'Respuesta (small)'))->toBe(0);
});

it('charges the model whose answer the guard stops, the same in the response, the trace and the ledger', function () {
    [$course, $one] = cascadeCourse();
    cascadeOpen()->push(FakeLlm::text('El código es '.Prompt::canary()));

    $response = cascadeAsk(cascadeStudent($course, $one), 'Una pregunta normal')->assertCreated();

    $trace = AssistantTrace::query()->sole();
    expect($response->json('data.credits.spent'))->toBe(1)
        ->and([$trace->route, $trace->status, $trace->credits])->toBe(['small', 'blocked', 1])
        ->and((int) AssistantCreditEntry::query()->where('reason', 'spend')->sum('delta'))->toBe(-1)
        ->and(DB::table('assistant_answer_cache')->count())->toBe(0);
});

it('keeps a student to one question at a time for as long as a question can run', function () {
    [$course] = cascadeCourse();
    $this->freezeTime();
    config(['assistant.deadline' => 200]);
    $student = cascadeStudent($course);

    // 190 s into a question (more than the 180 s the lock used to last), a second one is still refused.
    cascadeOpen()->push(function () use ($student) {
        test()->travel(190)->seconds();
        expect(fn () => app(Assistant::class)->ask($student, null, '¿Y la licencia de obras?', 'es'))
            ->toThrow(AssistantUnavailable::class, 'busy');

        return FakeLlm::text('En el Registro de la Propiedad [1].');
    });

    cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();
    // The question refused leaves its own trace, beside the one that was answered.
    expect(AssistantTrace::query()->where('route', 'small')->count())->toBe(1)
        ->and(AssistantTrace::query()->where('route', 'unavailable')->sole()->only('status', 'flags'))->toBe(['status' => 'blocked', 'flags' => ['busy']]);
});

it('ends a question before any server in front of the app gives up on it', function () {
    $root = base_path('..');
    preg_match("/env\('ASSISTANT_DEADLINE', (\d+)\)/", file_get_contents(config_path('assistant.php')), $deadline);
    preg_match("/'ASSISTANT_DEADLINE' => '(\d+)'/", file_get_contents(base_path('vercel.php')), $vercel);
    $maxDuration = json_decode(file_get_contents("{$root}/vercel.json"), true)['functions']['api/vercel.php']['maxDuration'];

    // The deadline is when the last call to the model ends; then the answer is stored and charged.
    foreach (['deploy/nginx/construye.conf', 'docker/nginx/default.conf', 'docker/nginx/preview.conf'] as $conf) {
        preg_match('/fastcgi_read_timeout (\d+);/', file_get_contents("{$root}/{$conf}"), $nginx);
        expect((int) $deadline[1] + 20)->toBeLessThanOrEqual((int) $nginx[1]);
    }
    expect((int) $vercel[1] + 10)->toBeLessThanOrEqual($maxDuration);
})->skip(fn () => ! is_file(base_path('../vercel.json')), 'The repository root is not here (Docker mounts api/ alone).');

it('cuts a call to a model that does not answer at its time limit, and tries it once', function () {
    // A model that never answers: a port on this machine that takes the connection and the request, and says nothing.
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    config(['assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000',
        'assistant.anthropic.base_url' => 'http://'.stream_socket_get_name($server, false)]);
    $request = ['tier' => 'small', 'model' => 'claude-haiku-5-5', 'effort' => 'low', 'max_tokens' => 10, 'fallbacks' => false,
        'system' => [], 'tools' => [], 'messages' => [['role' => 'user', 'content' => 'Hola']], 'timeout' => 1.0];

    // The client a call goes through carries the limit (without one, the call below would wait for ever).
    $transport = AnthropicLlm::transport(1.0);
    expect($transport)->toBeInstanceOf(GuzzleClient::class)
        ->and($transport->getConfig('timeout'))->toBe(1.0)
        ->and($transport->getConfig('connect_timeout'))->toBe(1.0);

    $started = microtime(true);
    $error = null;
    try {
        (new AnthropicLlm)->send($request);
    } catch (LlmError $e) {
        $error = $e;
    }
    $connections = 0;
    while (@stream_socket_accept($server, 0)) {
        $connections++;
    }
    fclose($server);

    // Cut after the request went out: the model may have answered it, and the API billed it.
    expect($error?->kind)->toBe('timeout')
        ->and($error->again)->toBeTrue()
        ->and(microtime(true) - $started)->toBeLessThan(10.0)
        ->and($connections)->toBe(1);

    // A port nobody listens on: the request never left, nothing was spent.
    $closed = stream_socket_server('tcp://127.0.0.1:0', $errno, $message);
    $address = stream_socket_get_name($closed, false);
    fclose($closed);
    config(['assistant.anthropic.base_url' => 'http://'.$address]);
    $error = null;
    try {
        (new AnthropicLlm)->send($request);
    } catch (LlmError $e) {
        $error = $e;
    }
    expect($error?->kind)->toBe('connection')
        ->and($error->again)->toBeTrue();
});

it('says, of a call the API turned down, whether to send it again and after how long', function () {
    config(['assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    $request = ['tier' => 'small', 'model' => 'claude-haiku-5-5', 'effort' => 'low', 'max_tokens' => 10, 'fallbacks' => false,
        'system' => [], 'tools' => [], 'messages' => [['role' => 'user', 'content' => 'Hola']], 'timeout' => 12.5];
    $body = fn (string $type) => json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'x']]);

    foreach ([
        [new Response(429, ['retry-after' => '20'], $body('rate_limit_error')), 'rate_limit', true, 20.0],
        [new Response(529, ['retry-after-ms' => '1500'], $body('overloaded_error')), 'status', true, 1.5],
        [new Response(500, ['x-should-retry' => 'false'], $body('api_error')), 'status', false, null],
        [new Response(404, [], $body('not_found_error')), 'status', false, null],
        [new Response(400, [], $body('invalid_request_error')), 'bad_request', false, null],
    ] as [$response, $kind, $again, $wait]) {
        $mock = new MockHandler([$response, new Response(200, [], '{}')]);
        $limits = [];
        $llm = new AnthropicLlm(function (float $timeout) use ($mock, &$limits) {
            $limits[] = $timeout;

            return new GuzzleClient(['handler' => HandlerStack::create($mock)]);
        });

        $error = null;
        try {
            $llm->send($request);
        } catch (LlmError $e) {
            $error = $e;
        }

        // One try, at the call's time limit: whether to send it again is the assistant's call, within the question's time.
        expect($error?->kind)->toBe($kind)
            ->and($error->again)->toBe($again)
            ->and($error->wait)->toBe($wait)
            ->and($mock->count())->toBe(1)
            ->and(array_unique($limits))->toContain(12.5);
    }
});

it('reads every attempt of a call from the API, the declined one and the one that answered, each with its model', function () {
    config(['assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    $request = ['tier' => 'large', 'model' => 'claude-opus-5-5', 'effort' => 'medium', 'max_tokens' => 10, 'fallbacks' => true,
        'system' => [], 'tools' => [], 'messages' => [['role' => 'user', 'content' => 'Hola']], 'timeout' => 5.0];
    $tokens = fn (int $in, int $out, int $read = 0) => ['input_tokens' => $in, 'output_tokens' => $out, 'cache_read_input_tokens' => $read,
        'cache_creation_input_tokens' => 0, 'cache_creation' => null];
    $reply = function (string $model, array $usage) use ($request) {
        $content = [['type' => 'text', 'text' => 'En el Registro de la Propiedad.', 'citations' => null]];
        if ($model !== $request['model']) {
            array_unshift($content, ['type' => 'fallback', 'from' => ['model' => $request['model']], 'to' => ['model' => $model], 'trigger' => ['type' => 'refusal', 'category' => 'cyber']]);
        }
        $body = ['id' => 'msg_01', 'type' => 'message', 'role' => 'assistant', 'model' => $model, 'content' => $content,
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'stop_details' => null, 'context_management' => null, 'container' => null, 'usage' => $usage];
        $mock = new MockHandler([new Response(200, ['content-type' => 'application/json'], json_encode($body))]);

        return (new AnthropicLlm(fn () => new GuzzleClient(['handler' => HandlerStack::create($mock)])))->send($request);
    };

    // Declined on the model asked for (an attempt that names no model ran on it), answered by another:
    // both are billed, each by its model, and the top-level usage is the answering attempt's alone.
    $fell = $reply('claude-opus-5', $tokens(1200, 300) + ['iterations' => [
        ['type' => 'message', 'model' => null] + $tokens(1200, 40, 2000),
        ['type' => 'fallback_message', 'model' => 'claude-opus-5'] + $tokens(1200, 300),
        // A kind of attempt this version of the SDK does not know yet is counted all the same.
        ['type' => 'a_kind_not_known_yet', 'input_tokens' => 10, 'output_tokens' => 5],
    ]]);
    expect($fell->model)->toBe('claude-opus-5')
        ->and($fell->usage)->toBe(['input' => 1200, 'output' => 300, 'cache_read' => 0, 'cache_write' => 0])
        ->and($fell->attempts)->toBe([
            ['model' => 'claude-opus-5-5', 'usage' => ['input' => 1200, 'output' => 40, 'cache_read' => 2000, 'cache_write' => 0], 'fallback' => false],
            ['model' => 'claude-opus-5', 'usage' => ['input' => 1200, 'output' => 300, 'cache_read' => 0, 'cache_write' => 0], 'fallback' => true],
            ['model' => 'claude-opus-5-5', 'usage' => ['input' => 10, 'output' => 5, 'cache_read' => 0, 'cache_write' => 0], 'fallback' => false],
        ])
        ->and(array_column($fell->blocks, 'type'))->toBe(['fallback', 'text']);

    // No list of attempts: the call was the one attempt, and it answered.
    expect($reply('claude-opus-5-5', $tokens(900, 50, 3000))->attempts)
        ->toBe([['model' => 'claude-opus-5-5', 'usage' => ['input' => 900, 'output' => 50, 'cache_read' => 3000, 'cache_write' => 0], 'fallback' => false]]);
});

it('tells a call cut after it went out from one that never reached the API', function () {
    config(['assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    $request = ['tier' => 'small', 'model' => 'claude-haiku-5-5', 'effort' => 'low', 'max_tokens' => 10, 'fallbacks' => false,
        'system' => [], 'tools' => [], 'messages' => [['role' => 'user', 'content' => 'Hola']], 'timeout' => 5.0];

    foreach ([
        // Cut while the model had it: it may have answered, and the API bills what it did.
        [['errno' => 28, 'size_upload' => 1843.0], 'timeout'],
        // Cut while connecting, refused, or failed before anything was said: the request never left.
        [['errno' => 28, 'size_upload' => 0.0], 'connection'],
        [['errno' => 7, 'size_upload' => 0.0], 'connection'],
        [[], 'connection'],
    ] as [$context, $kind]) {
        $cut = new ConnectException('cut', new Request('POST', 'https://api.anthropic.com/v1/messages'), null, $context);
        $llm = new AnthropicLlm(fn () => new GuzzleClient(['handler' => HandlerStack::create(new MockHandler([$cut]))]));
        $error = null;
        try {
            $llm->send($request);
        } catch (LlmError $e) {
            $error = $e;
        }

        expect($error?->kind)->toBe($kind)
            ->and($error->again)->toBeTrue();
    }
});

it('prices a call by the model that ran it, and one it has no price for at the dearest rates known', function () {
    Log::spy();

    expect(Assistant::rates('claude-opus-5'))->toBe(['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.5, 'cache_write' => 6.25])
        ->and(Assistant::rates('claude-opus-4-8'))->toBe(Assistant::rates('claude-opus-5'))
        ->and(Assistant::rates('claude-sonnet-5'))->toBe(['input' => 2.0, 'output' => 10.0, 'cache_read' => 0.2, 'cache_write' => 2.5])
        // A tier's own model at its price; a dated id at its model's.
        ->and(Assistant::rates('claude-sonnet-5-5'))->toBe(['input' => 2.0, 'output' => 10.0, 'cache_read' => 0.1, 'cache_write' => 2.5])
        ->and(Assistant::rates('claude-opus-5-20261001'))->toBe(Assistant::rates('claude-opus-5'));
    Log::shouldNotHaveReceived('warning');

    // A model named nowhere: never counted at less than it may have cost, and the log says so.
    $known = [...array_column(config('assistant.models'), 'price'), ...array_values(config('assistant.fallback_prices'))];
    $unknown = Assistant::rates('claude-que-no-existe-9');
    foreach (['input', 'output', 'cache_read', 'cache_write'] as $kind) {
        expect($unknown[$kind])->toBe(max(array_map(fn (array $prices) => (float) $prices[$kind], $known)));
    }
    Log::shouldHaveReceived('warning')->once()
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'no price') && $context === ['model' => 'claude-que-no-existe-9']);
});

it('bills a server-side fallback for both attempts, each at its model\'s price, and serves it to its student alone', function () {
    [$course] = cascadeCourse();
    $fake = cascadeOpen()->push(
        FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'Pide un análisis']),
        FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'Varios escenarios encadenados'], 'toolu_02'),
        FakeLlm::fellBack('Con los tres escenarios, el margen queda en el 11 % [1].', 'claude-opus-5'),
    );

    $answer = cascadeAsk(cascadeStudent($course), '¿Me ayudas con mi promoción?')->assertCreated();

    $tool = ['input' => 900, 'output' => 50, 'cache_read' => 3000, 'cache_write' => 0];
    $cost = Assistant::price('claude-haiku-5-5', $tool) + Assistant::price('claude-sonnet-5-5', $tool)
        + Assistant::price('claude-opus-5-5', ['input' => 1200, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0])
        + Assistant::price('claude-opus-5', ['input' => 1200, 'output' => 300, 'cache_read' => 0, 'cache_write' => 0]);
    $trace = AssistantTrace::query()->sole();
    expect($trace->model)->toBe('claude-opus-5')
        ->and($trace->flags)->toContain('server_fallback')
        ->and((float) $trace->cost_usd)->toEqualWithDelta($cost, 0.000001)
        ->and($trace->input_tokens)->toBe(900 + 900 + 1200 + 1200)
        ->and($trace->output_tokens)->toBe(50 + 50 + 300)
        ->and($answer->json('data.credits.spent'))->toBe(5);

    // Another model's answer is not the cascade's: the next student to ask the same gets the cascade's own,
    // and that one is kept for whoever asks after.
    $fake->push(FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'x']), FakeLlm::tool(Tools::ESCALATE, ['motivo' => 'x'], 'toolu_02'), FakeLlm::text('El margen queda en el 11 % [1].'));
    cascadeAsk(cascadeStudent($course), '¿Me ayudas con mi promoción?')->assertCreated();
    cascadeAsk(cascadeStudent($course), '¿Me ayudas con mi promoción?')->assertCreated();
    expect($fake->requests)->toHaveCount(6)
        ->and(AssistantTrace::query()->pluck('route')->all())->toBe(['large', 'large', 'cache']);
});

it('counts high a call cut after it went out, since the API bills it and nobody knows how much', function () {
    [$course] = cascadeCourse();
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $fake = cascadeOpen()->push(new LlmError('The model did not answer in time.', true, 'timeout', true), FakeLlm::text('En el Registro de la Propiedad [1].'));

    cascadeAsk(cascadeStudent($course), '¿Dónde pido la nota simple?')->assertCreated();

    $answered = Assistant::price('claude-haiku-5-5', ['input' => 900, 'output' => 200, 'cache_read' => 3000, 'cache_write' => 0]);
    $longest = Assistant::price('claude-haiku-5-5', ['input' => 0, 'output' => (int) config('assistant.models.small.max_tokens'), 'cache_read' => 0, 'cache_write' => 0]);
    $trace = AssistantTrace::query()->sole();
    expect($fake->requests)->toHaveCount(2)
        ->and($trace->flags)->toContain('cost_estimated')
        // The answer's own cost, and for the call that was cut, at least all the model may have written.
        ->and((float) $trace->cost_usd)->toBeGreaterThan($answered + $longest);
});

it('writes a question\'s trace before the model is called, and adds each call\'s cost as it returns', function () {
    [$course] = cascadeCourse();
    $seen = [];
    $fake = cascadeOpen()->push(
        function () use (&$seen) {
            $seen[] = AssistantTrace::query()->sole()->only('route', 'status', 'cost_usd');

            return FakeLlm::tool(Tools::SEARCH, ['consulta' => 'nota simple']);
        },
        function () use (&$seen) {
            $seen[] = AssistantTrace::query()->sole()->only('route', 'status', 'cost_usd');

            return FakeLlm::text('En el Registro de la Propiedad [1].');
        },
    );

    cascadeAsk(cascadeStudent($course), '¿Dónde pido la nota simple?')->assertCreated();

    // While it runs, the day's budget sees it, at what it has cost so far.
    $round = Assistant::price('claude-haiku-5-5', ['input' => 900, 'output' => 50, 'cache_read' => 3000, 'cache_write' => 0]);
    expect($seen[0])->toBe(['route' => 'pending', 'status' => 'pending', 'cost_usd' => 0.0])
        ->and($seen[1]['status'])->toBe('pending')
        ->and($seen[1]['cost_usd'])->toEqualWithDelta($round, 0.000001)
        ->and(app(Availability::class)->spentToday())->toBeGreaterThan($round)
        ->and(AssistantTrace::query()->sole()->only('route', 'status'))->toBe(['route' => 'small', 'status' => 'ok']);
    expect($fake->requests)->toHaveCount(2);
});

it('keeps the trace of a question that ends in an error nobody foresaw, with what it cost, and stores no question without its answer', function () {
    [$course] = cascadeCourse();
    $student = cascadeStudent($course);
    cascadeOpen()->push(
        FakeLlm::tool(Tools::SEARCH, ['consulta' => 'nota simple']),
        fn () => throw new RuntimeException('Something nobody foresaw: «'.str_repeat('pregunta ', 3).'»'),
    );

    expect(fn () => app(Assistant::class)->ask($student, null, '¿Dónde pido la nota simple?', 'es'))->toThrow(RuntimeException::class);

    $trace = AssistantTrace::query()->sole();
    expect($trace->only('route', 'status', 'error'))->toBe(['route' => 'error', 'status' => 'error', 'error' => 'exception:RuntimeException'])
        ->and((float) $trace->cost_usd)->toBeGreaterThan(0)
        ->and($trace->latency_ms)->toBeGreaterThanOrEqual(0)
        ->and(AssistantConversation::query()->count())->toBe(0)
        ->and(AssistantMessage::query()->count())->toBe(0)
        ->and(AssistantCreditEntry::query()->where('reason', 'spend')->count())->toBe(0);

    // The student may ask again at once: the question let go of its lock.
    cascadeOpen()->push(FakeLlm::text('En el Registro de la Propiedad [1].'));
    cascadeAsk($student, '¿Dónde pido la nota simple?')->assertCreated();
});

it('counts a model that another one answered for, after a refusal, as not evaluated', function () {
    cascadeCourse();
    config(['assistant.enabled' => true, 'assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    app()->instance(Llm::class, $fake = new FakeLlm);
    $evals = tempnam(sys_get_temp_dir(), 'eval').'.json';
    $search = tempnam(sys_get_temp_dir(), 'retrieval').'.json';
    file_put_contents($evals, json_encode(['cases' => [
        ['id' => 'analisis', 'as' => 'full', 'locale' => 'es', 'question' => 'Analiza la viabilidad de esta promoción', 'expect' => ['status' => 'ok', 'route' => ['medium']]],
    ]]));
    file_put_contents($search, json_encode(['cases' => [['id' => 'nota-simple', 'q' => '¿Dónde pido la nota simple?', 'expect' => ['lesson' => '1.3']]]]));
    config(['assistant.eval.file' => $evals, 'assistant.retrieval.file' => $search]);

    // The medium model declined and an older one answered: a good answer, but not the medium model's.
    $fake->push(FakeLlm::fellBack('El margen sale del 18 % [1].', 'claude-sonnet-5'));
    $this->artisan('assistant:eval')->expectsOutputToContain('1 without their model')->assertFailed();
    expect(collect(AssistantEvalRun::query()->latest('id')->first()->report)->firstWhere('id', 'analisis'))
        ->toMatchArray(['unreached' => true, 'passed' => false])
        ->and(app(Availability::class)->launched())->toBeFalse();
    unlink($evals);
    unlink($search);
});
