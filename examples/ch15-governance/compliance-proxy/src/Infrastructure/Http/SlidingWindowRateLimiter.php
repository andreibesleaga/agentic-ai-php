<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\Clock;

/**
 * Per-agent rate limiting — the stand-in for `@fastify/rate-limit`.
 *
 * Keyed on the JWT `sub` claim, so two agents behind the same NAT do not share a
 * budget. That is a real improvement over the TypeScript original, whose plugin
 * runs at `onRequest` — before the token has been verified — and therefore falls
 * back to the client IP in practice.
 *
 * Hand-written for the same reason as the breaker (Appendix E.10):
 * `symfony/rate-limiter` 8.x requires PHP ≥ 8.4.1 while this repository's floor
 * is 8.3, and the twenty lines below *are* the sliding window the chapter
 * describes. In-process state only — see the README's production notes for what
 * changes when there is more than one replica.
 */
final class SlidingWindowRateLimiter
{
    /** @var array<string, list<float>> */
    private array $hits = [];

    public function __construct(
        private readonly int $maxRequests,
        private readonly float $windowMs,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Record a hit.
     *
     * @return float|null null when the request is within budget, otherwise the
     *                    retry-after delay in milliseconds
     */
    public function check(string $key): ?float
    {
        $now = $this->clock->nowMs();
        $cutoff = $now - $this->windowMs;
        $recent = array_values(array_filter(
            $this->hits[$key] ?? [],
            static fn (float $stamp): bool => $stamp > $cutoff,
        ));

        if (count($recent) >= $this->maxRequests) {
            $this->hits[$key] = $recent;

            return $recent[0] + $this->windowMs - $now;
        }

        $recent[] = $now;
        $this->hits[$key] = $recent;

        return null;
    }
}
