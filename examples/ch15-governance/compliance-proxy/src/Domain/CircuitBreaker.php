<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** Port for the breaker that stops a flaky upstream from burning token budget. */
interface CircuitBreaker
{
    /** Note that the upstream answered normally. */
    public function recordSuccess(): void;

    /** Note that the upstream errored or was unreachable. */
    public function recordFailure(): void;

    /** The current state; requests are refused locally while it is open. */
    public function state(): CircuitBreakerState;
}
