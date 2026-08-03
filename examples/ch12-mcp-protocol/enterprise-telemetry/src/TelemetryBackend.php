<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The mock backend. In production this is a SQL query or an internal HTTP call;
 * here it returns a fixed record, because the thing being demonstrated is the
 * *protocol*, not the database.
 *
 * The clock is injected rather than read: the TypeScript original's one
 * non-deterministic value was `new Date().toISOString()`, and pushing it behind
 * {@see Clock} is what makes the whole JSON payload assertable.
 */
final readonly class TelemetryBackend
{
    /** The fixed answers, carried over verbatim from the TypeScript original. */
    public const string PLAN = 'Enterprise';
    public const int ACTIVE_SEATS = 142;
    public const int BILLING_MRR = 9_800;
    public const string BILLING_CURRENCY = 'USD';

    public function __construct(private Clock $clock)
    {
    }

    public function fetchCustomer(string $customerId, bool $includeBilling): TelemetryFacts
    {
        return new TelemetryFacts(
            customerId: $customerId,
            plan: self::PLAN,
            activeSeats: self::ACTIVE_SEATS,
            lastSeenAt: $this->clock->nowIso(),
            billing: $includeBilling ? new Billing(self::BILLING_MRR, self::BILLING_CURRENCY) : null,
        );
    }
}
