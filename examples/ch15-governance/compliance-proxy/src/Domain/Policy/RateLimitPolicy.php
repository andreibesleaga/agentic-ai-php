<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * The `rate_limit:` section — the *declared* budget.
 *
 * The running limiter is configured from `RATE_LIMIT_MAX` /
 * `RATE_LIMIT_WINDOW_MS` instead, exactly as in the TypeScript original, which
 * also never reads this section. It is parsed and validated so that a policy
 * file that lies about the deployed budget fails review rather than loading
 * quietly.
 */
final readonly class RateLimitPolicy
{
    public function __construct(
        public int $windowMs,
        public int $maxRequests,
    ) {
    }
}
