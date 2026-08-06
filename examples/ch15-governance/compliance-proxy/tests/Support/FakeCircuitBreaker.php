<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreakerState;

/** A breaker whose state a test sets, counting what it was told. */
final class FakeCircuitBreaker implements CircuitBreaker
{
    public int $successes = 0;

    public int $failures = 0;

    public function __construct(
        private readonly CircuitBreakerState $state = CircuitBreakerState::Closed,
        private readonly ?CallLog $log = null,
    ) {
    }

    public function recordSuccess(): void
    {
        ++$this->successes;
    }

    public function recordFailure(): void
    {
        ++$this->failures;
    }

    public function state(): CircuitBreakerState
    {
        $this->log?->record('breaker');

        return $this->state;
    }
}
