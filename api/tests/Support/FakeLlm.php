<?php

namespace Tests\Support;

use App\Services\Assistant\Llm;
use App\Services\Assistant\LlmError;
use App\Services\Assistant\LlmReply;
use Closure;

/**
 * The model, faked: replies queued in order (a reply, an error to throw, or
 * a closure given the request), every request kept for the test to read.
 * No test reaches the network or spends anything. A reply that names no
 * model comes from the model asked for, as the API's does when nothing
 * stands in for it.
 */
final class FakeLlm implements Llm
{
    /** The model of a reply made without one: the request's, when it is sent. */
    public const ASKED = '(asked)';

    /** @var list<array<string, mixed>> */
    public array $requests = [];

    /** @var list<LlmReply|LlmError|Closure> */
    private array $queue = [];

    public function push(LlmReply|LlmError|Closure ...$replies): self
    {
        array_push($this->queue, ...$replies);

        return $this;
    }

    public function send(array $request): LlmReply
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? self::text('Según el curso, se pide en el Registro de la Propiedad [1].');
        if ($next instanceof Closure) {
            $next = $next($request);
        }
        if ($next instanceof LlmError) {
            throw $next;
        }
        $asked = fn (string $model) => $model === self::ASKED ? (string) $request['model'] : $model;
        if ($next->model === self::ASKED || in_array(self::ASKED, array_column($next->attempts, 'model'), true)) {
            $next = new LlmReply($next->blocks, $next->replay, $next->stopReason, $asked($next->model), $next->usage,
                array_map(fn (array $attempt) => ['model' => $asked($attempt['model'])] + $attempt, $next->attempts));
        }

        return $next;
    }

    public static function text(string $text, string $model = self::ASKED, string $stop = 'end_turn'): LlmReply
    {
        $blocks = [['type' => 'text', 'text' => $text]];

        return new LlmReply($blocks, $blocks, $stop, $model, ['input' => 1000, 'output' => 200, 'cache_read' => 3000, 'cache_write' => 0]);
    }

    /** @param array<string, mixed> $input */
    public static function tool(string $name, array $input, string $id = 'toolu_01', string $model = self::ASKED): LlmReply
    {
        $blocks = [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]];

        return new LlmReply($blocks, $blocks, 'tool_use', $model, ['input' => 900, 'output' => 50, 'cache_read' => 3000, 'cache_write' => 0]);
    }

    public static function refusal(string $model = self::ASKED): LlmReply
    {
        return new LlmReply([], [], 'refusal', $model, ['input' => 900, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0]);
    }

    /**
     * A reply the API gave after a server-side fallback: the model asked for
     * declined (its attempt billed at its rates), and `$model` answered.
     */
    public static function fellBack(string $text, string $model): LlmReply
    {
        $blocks = [['type' => 'fallback'], ['type' => 'text', 'text' => $text]];
        $declined = ['input' => 1200, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0];
        $answered = ['input' => 1200, 'output' => 300, 'cache_read' => 0, 'cache_write' => 0];

        return new LlmReply($blocks, $blocks, 'end_turn', $model, $answered, [
            ['model' => self::ASKED, 'usage' => $declined, 'fallback' => false],
            ['model' => $model, 'usage' => $answered, 'fallback' => true],
        ]);
    }

    /** The text of the last user turn of a request (the question with its documents, or tool results). */
    public static function lastUserText(array $request): string
    {
        $last = end($request['messages']);
        if (is_string($last['content'])) {
            return $last['content'];
        }

        return implode("\n", array_map(fn ($block) => (string) ($block['content'] ?? $block['text'] ?? ''), $last['content']));
    }
}
