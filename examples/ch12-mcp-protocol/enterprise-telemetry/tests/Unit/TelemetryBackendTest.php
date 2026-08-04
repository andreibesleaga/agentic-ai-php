<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryBackend;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';

/**
 * The mock backend. The numbers are pinned here rather than in a comment,
 * because they are printed in the book: change one and this fails.
 */
final class TelemetryBackendTest extends TestCase
{
    #[Test]
    public function it_returns_the_fixed_record_with_billing_when_asked(): void
    {
        $facts = $this->backend()->fetchCustomer('CUST-12345', true);

        self::assertSame('CUST-12345', $facts->customerId);
        self::assertSame('Enterprise', $facts->plan);
        self::assertSame(142, $facts->activeSeats);
        self::assertSame(FixedClock::NOW, $facts->lastSeenAt);
        self::assertNotNull($facts->billing);
        self::assertSame(9_800, $facts->billing->mrr);
        self::assertSame('USD', $facts->billing->currency);
    }

    #[Test]
    public function it_leaves_billing_null_when_it_was_not_requested(): void
    {
        self::assertNull($this->backend()->fetchCustomer('CUST-12345', false)->billing);
    }

    #[Test]
    public function it_reads_last_seen_at_from_the_injected_clock(): void
    {
        $backend = new TelemetryBackend(new FixedClock('1999-12-31T23:59:59Z'));

        self::assertSame('1999-12-31T23:59:59Z', $backend->fetchCustomer('CUST-12345', false)->lastSeenAt);
    }

    private function backend(): TelemetryBackend
    {
        return new TelemetryBackend(new FixedClock());
    }
}
