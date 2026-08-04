<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

/** The two sliding windows: the breaker's, and the per-agent rate budget. */
final readonly class GuardLimits
{
    public function __construct(
        public int $circuitBreakerThreshold,
        public int $circuitBreakerWindowMs,
        public int $rateLimitMax,
        public int $rateLimitWindowMs,
    ) {
    }
}
