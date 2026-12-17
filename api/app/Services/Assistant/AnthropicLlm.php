<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\RateLimitException;
use Closure;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;

/**
 * Claude, through the official PHP SDK (anthropic-ai/sdk). The key is read
 * from config/assistant.php on the server and handed to the SDK only: it is
 * never logged and never part of an error message, and it is sent to the
 * address the app names (assistant.anthropic.base_url), not to whatever
 * ANTHROPIC_BASE_URL the machine happens to have.
 *
 * - The system prompt and the tools are the stable prefix, cached (prompt
 *   caching, the breakpoint on the last system block); the question and the
 *   pieces of the course retrieved for it come after. A tier that asks for
 *   it (`cache_turn`) also caches the conversation as it grows, with the
 *   top-level automatic breakpoint: its tool rounds re-read what they sent
 *   before instead of paying for it again.
 * - The medium and large models (Claude Sonnet 5.5, Claude Opus 5.5) opt
 *   into server-side fallbacks (`fallbacks: "default"`, beta
 *   server-side-fallback-2026-07-01): when a safety classifier declines, the
 *   API retries on the model Anthropic recommends. The small one (Claude
 *   Haiku 5.5) has none: its refusal comes back as stop reason «refusal» and
 *   the assistant says so.
 * - A tier that has spent its tool rounds is asked once more with
 *   `tool_choice: none`: it answers with what it gathered, and no call ends in
 *   a tool request nobody runs.
 * - A request the API turns down comes back as an LlmError with what the API
 *   said (type, message, request id), which the assistant writes to the log:
 *   the first thing to read when an evaluation fails with «model not reached».
 * - One try per call, cut at its time limit: the assistant decides whether to
 *   send it again, within the time the question has left (the SDK's own
 *   retries wait as long as the API asks, whatever is left).
 * - Thinking is adaptive (the default on the three models); effort sets its
 *   depth, and is the same on every request of a tier (a change of effort
 *   would start its cache over).
 */
final class AnthropicLlm implements Llm
{
    private ?Client $client = null;

    /** @param  ?Closure(float): ClientInterface  $transport  the HTTP client for a call of that time limit (self::transport; tests give canned answers) */
    public function __construct(private readonly ?Closure $transport = null) {}

    /**
     * The HTTP client a call goes through, with its time limit. The SDK
     * leaves the limit to the client it is given and the one it finds by
     * itself has none: a call that hung held the question, and the student's
     * lock, past the web server's own limit.
     */
    public static function transport(float $timeout): ClientInterface
    {
        return new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => min(10.0, $timeout)]);
    }

    public function send(array $request): LlmReply
    {
        $params = [
            'maxTokens' => $request['max_tokens'],
            'messages' => $request['messages'],
            'model' => $request['model'],
            'outputConfig' => ['effort' => $request['effort']],
            'system' => $request['system'],
            'tools' => $request['tools'] === [] ? null : $request['tools'],
        ];
        // Automatic caching of the conversation so far (one of the four breakpoints): the next tool
        // round re-reads the question and its documents instead of paying for them again.
        if ($request['cache_turn'] ?? false) {
            $params['cacheControl'] = ['type' => 'ephemeral'];
        }
        // The tier's last round: the tools stay defined (the conversation holds their calls, and the
        // cached prefix is the same) but the model may not call one, so it answers with what it has.
        if ($request['tools_off'] ?? false) {
            $params['toolChoice'] = ['type' => 'none'];
        }
        if ($request['fallbacks']) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }
        $params['requestOptions'] = [
            'transporter' => $this->transporter((float) ($request['timeout'] ?? config('assistant.anthropic.timeout'))),
            'maxRetries' => 0,
        ];

        try {
            $response = $this->client()->beta->messages->create(...$params);
        } catch (AuthenticationException) {
            throw new LlmError('The assistant\'s API key was refused.', false, 'auth');
        } catch (BadRequestException $e) {
            throw new LlmError('The request to the model was refused: '.self::describe($e), false, 'bad_request');
        } catch (RateLimitException $e) {
            throw new LlmError('The model is rate limited.', true, 'rate_limit', self::again($e), self::wait($e));
        } catch (APIStatusException $e) {
            throw new LlmError('The model answered with an error: '.self::describe($e), true, 'status', self::again($e), self::wait($e));
        } catch (APIConnectionException) {
            throw new LlmError('The model could not be reached.', true, 'connection', true);
        }

        $blocks = [];
        foreach ($response->content as $block) {
            $blocks[] = match ($block->type) {
                'text' => ['type' => 'text', 'text' => $block->text],
                'tool_use' => ['type' => 'tool_use', 'id' => $block->id, 'name' => $block->name, 'input' => $block->input],
                default => ['type' => $block->type],
            };
        }

        return new LlmReply(
            blocks: $blocks,
            replay: $response->content,
            stopReason: $response->stopReason,
            model: $response->model,
            usage: [
                'input' => $response->usage->inputTokens,
                'output' => $response->usage->outputTokens,
                'cache_read' => (int) ($response->usage->cacheReadInputTokens ?? 0),
                'cache_write' => (int) ($response->usage->cacheCreationInputTokens ?? 0),
            ],
        );
    }

    /**
     * What the API said about a request it turned down: the error's type, its message and the
     * request id, for the server's log (a refused request cannot be fixed without them). Only
     * what came back: never the request, which carries the key.
     */
    public static function describe(APIStatusException $e): string
    {
        $text = trim(sprintf('%s (%s)%s%s',
            $e->getType() ?? 'unknown',
            $e->status ?? '?',
            ($message = $e->getAPIMessage()) ? ': '.$message : '',
            ($id = $e->getRequestID()) ? " [request {$id}]" : '',
        ));

        // Nothing shaped like a key leaves here, whatever the API echoed.
        return mb_substr((string) preg_replace('/sk-ant-[A-Za-z0-9_\-]+/', 'sk-ant-…', $text), 0, 500);
    }

    /**
     * Whether the same request may succeed if sent again: what the API says
     * (x-should-retry), or else a timeout, a conflict, a rate limit or a
     * fault on its side, as the SDK itself decides.
     */
    private static function again(APIStatusException $e): bool
    {
        $said = $e->response?->getHeaderLine('x-should-retry');
        if ($said === 'true' || $said === 'false') {
            return $said === 'true';
        }

        return in_array($e->status, [408, 409, 429], true) || $e->status >= 500;
    }

    /** How long the API asked to wait before trying again, in seconds (retry-after-ms, retry-after). */
    private static function wait(APIStatusException $e): ?float
    {
        $ms = $e->response?->getHeaderLine('retry-after-ms');
        $seconds = is_numeric($ms) ? (float) $ms / 1000 : null;
        $header = $e->response?->getHeaderLine('retry-after') ?? '';
        if ($seconds === null && is_numeric($header)) {
            $seconds = (float) $header;
        } elseif ($seconds === null && $header !== '' && ($date = strtotime($header)) !== false) {
            $seconds = (float) ($date - time());
        }

        return $seconds !== null && $seconds > 0 ? $seconds : null;
    }

    private function transporter(float $timeout): ClientInterface
    {
        return $this->transport !== null ? ($this->transport)($timeout) : self::transport($timeout);
    }

    private function client(): Client
    {
        $key = (string) config('assistant.anthropic.api_key');
        if ($key === '') {
            throw new LlmError('The assistant has no API key.', false, 'no_key');
        }

        return $this->client ??= new Client(
            apiKey: $key,
            // The key goes where the requests go: the address is the app's own setting, never
            // the machine's ANTHROPIC_BASE_URL, which the SDK reads when none is passed.
            baseUrl: (string) config('assistant.anthropic.base_url'),
            requestOptions: [
                'transporter' => $this->transporter((float) config('assistant.anthropic.timeout')),
                'maxRetries' => 0,
            ],
            // Nor does it read the machine's ANTHROPIC_OPEN_TELEMETRY_* variables: no question
            // or course text is exported as a trace unless the app is written to do it.
            openTelemetry: false,
        );
    }
}
