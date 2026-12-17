<?php

namespace App\Services\Assistant;

/**
 * The one door to the language model. The real one is AnthropicLlm (the
 * official SDK, the key on the server); the tests bind a fake, so no test
 * ever reaches the network or spends a cent.
 */
interface Llm
{
    /**
     * `cache_turn`: cache the conversation so far, for the tier's next round.
     * `tools_off`: the model must answer now, with no further tool call.
     * `timeout`: the most this call may take, in seconds, within the time the
     * question has left (config assistant.anthropic.timeout when absent). One
     * try: whether to send it again is the caller's decision (LlmError::$again).
     *
     * @param  array{tier: string, model: string, effort: string, max_tokens: int, fallbacks: bool, cache_turn?: bool, tools_off?: bool, timeout?: float, system: list<array<string, mixed>>, tools: list<array<string, mixed>>, messages: list<array<string, mixed>>}  $request
     *
     * @throws LlmError
     */
    public function send(array $request): LlmReply;
}
