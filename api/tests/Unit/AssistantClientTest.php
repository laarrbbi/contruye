<?php

use App\Services\Assistant\AnthropicLlm;
use App\Services\Assistant\LlmError;

/*
 * The key goes where the requests go. The SDK, left to itself, takes its
 * address from the machine's ANTHROPIC_BASE_URL: a server that has that
 * variable for something else would send the owner's key there. The app says
 * the address itself (config assistant.anthropic.base_url), and nothing in
 * the environment moves it.
 */

it('sends the key to the address the app names, whatever ANTHROPIC_BASE_URL the machine has', function () {
    config(['assistant.anthropic.api_key' => 'sk-ant-api03-TESTKEYTESTKEYTESTKEY0000']);
    $before = [getenv('ANTHROPIC_BASE_URL'), $_ENV['ANTHROPIC_BASE_URL'] ?? null];
    putenv('ANTHROPIC_BASE_URL=https://elsewhere.example');
    $_ENV['ANTHROPIC_BASE_URL'] = 'https://elsewhere.example';

    try {
        $client = (fn () => $this->client())->call(new AnthropicLlm);

        expect((string) $client->getBaseUrl())->toBe('https://api.anthropic.com');

        // A gateway of the owner's own is said in the app's settings, by a name of the app's.
        config(['assistant.anthropic.base_url' => 'https://gateway.construye.example']);
        expect((string) (fn () => $this->client())->call(new AnthropicLlm)->getBaseUrl())->toBe('https://gateway.construye.example');
    } finally {
        $before[0] === false ? putenv('ANTHROPIC_BASE_URL') : putenv('ANTHROPIC_BASE_URL='.$before[0]);
        if ($before[1] === null) {
            unset($_ENV['ANTHROPIC_BASE_URL']);
        } else {
            $_ENV['ANTHROPIC_BASE_URL'] = $before[1];
        }
    }
});

it('has no client without a key', function () {
    config(['assistant.anthropic.api_key' => '']);

    expect(fn () => (fn () => $this->client())->call(new AnthropicLlm))->toThrow(LlmError::class);
});
