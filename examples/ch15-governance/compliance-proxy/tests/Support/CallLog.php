<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

/**
 * The order in which the guards were consulted.
 *
 * The pipeline's most important property is a *sequence* — breaker, then
 * firewall, then policy — and a sequence is state, not a mock expectation. The
 * fakes append to one shared log so a test can assert the whole order with a
 * single `assertSame`.
 */
final class CallLog
{
    /** @var list<string> */
    private array $calls = [];

    public function record(string $name): void
    {
        $this->calls[] = $name;
    }

    /** @return list<string> */
    public function calls(): array
    {
        return $this->calls;
    }
}
