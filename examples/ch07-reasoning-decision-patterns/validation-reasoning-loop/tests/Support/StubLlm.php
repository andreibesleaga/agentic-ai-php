<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\Llm;

/**
 * A model whose answer is decided in advance: a string to return, or null to
 * stand for "no key, or the call failed" — the two inputs the proposer's
 * fallback has to treat identically.
 */
final class StubLlm implements Llm
{
    /** @var list<string> */
    public array $systemPrompts = [];

    /** @var list<string> */
    public array $userPrompts = [];

    public function __construct(
        private readonly ?string $response,
        private readonly bool $live = true,
    ) {
    }

    public function completeJson(string $system, string $user): ?string
    {
        $this->systemPrompts[] = $system;
        $this->userPrompts[] = $user;

        return $this->response;
    }

    public function isLive(): bool
    {
        return $this->live;
    }
}
