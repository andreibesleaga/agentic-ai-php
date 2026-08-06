<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\FixedClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\SlidingWindowRateLimiter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The stand-in for `@fastify/rate-limit`.
 *
 * Keyed on the verified JWT subject, so the budget belongs to an *agent* — two
 * agents behind one NAT do not share it, and an attacker cannot spend someone
 * else's budget by spoofing a header.
 */
final class SlidingWindowRateLimiterTest extends TestCase
{
    #[Test]
    public function it_allows_requests_up_to_the_budget(): void
    {
        $limiter = new SlidingWindowRateLimiter(2, 60_000, new FixedClock());

        self::assertNull($limiter->check('agent-001'));
        self::assertNull($limiter->check('agent-001'));
    }

    #[Test]
    public function it_refuses_the_request_that_exceeds_the_budget(): void
    {
        $limiter = new SlidingWindowRateLimiter(1, 60_000, new FixedClock());
        $limiter->check('agent-001');

        self::assertSame(60_000.0, $limiter->check('agent-001'));
    }

    #[Test]
    public function the_retry_delay_counts_from_the_oldest_hit_still_in_the_window(): void
    {
        $clock = new FixedClock();
        $limiter = new SlidingWindowRateLimiter(2, 60_000, $clock);
        $limiter->check('agent-001');
        $clock->advance(30_000);
        $limiter->check('agent-001');

        // The oldest hit was at t=0, so the budget frees up 30 s from now.
        self::assertSame(30_000.0, $limiter->check('agent-001'));
    }

    #[Test]
    public function the_budget_frees_up_once_the_window_has_slid_past_the_hits(): void
    {
        $clock = new FixedClock();
        $limiter = new SlidingWindowRateLimiter(1, 60_000, $clock);
        $limiter->check('agent-001');
        self::assertNotNull($limiter->check('agent-001'));

        $clock->advance(60_001);

        self::assertNull($limiter->check('agent-001'));
    }

    #[Test]
    public function each_agent_gets_its_own_budget(): void
    {
        $limiter = new SlidingWindowRateLimiter(1, 60_000, new FixedClock());
        $limiter->check('agent-001');

        self::assertNull($limiter->check('agent-002'));
        self::assertNotNull($limiter->check('agent-001'));
    }

    #[Test]
    public function a_refused_request_does_not_extend_its_own_penalty(): void
    {
        // A rejected hit must not be recorded, or a client polling under load
        // would push its own retry time further and further away.
        $clock = new FixedClock();
        $limiter = new SlidingWindowRateLimiter(1, 60_000, $clock);
        $limiter->check('agent-001');

        $limiter->check('agent-001');
        $clock->advance(10_000);

        self::assertSame(50_000.0, $limiter->check('agent-001'));
    }
}
