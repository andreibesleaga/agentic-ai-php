<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\Verification\VerifierClient;

/**
 * A verifier client that always replies with one canned string, or throws.
 *
 * Note that it implements `VerifierClient`, not `AgentClient` — the two roles
 * cannot be satisfied by the same double, which is the type system enforcing
 * §14.6.2 even in the tests.
 */
final class ScriptedVerifierClient implements VerifierClient
{
    public ?string $lastPrompt = null;

    public ?string $lastModel = null;

    public function __construct(
        private readonly string $reply = 'PASS',
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function judge(string $model, string $prompt): string
    {
        $this->lastModel = $model;
        $this->lastPrompt = $prompt;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->reply;
    }
}
