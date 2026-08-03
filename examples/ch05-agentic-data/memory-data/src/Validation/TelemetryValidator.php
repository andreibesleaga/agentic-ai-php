<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * Lane B of the dual-validator boundary (§5.3): the **telemetry firehose**.
 *
 * Two independent implementations sit behind this interface —
 * {@see SchemaTelemetryValidator} (declarative, shares the rule kernel with
 * the LLM lane) and {@see FastTelemetryValidator} (imperative, no table walk,
 * no allocation on the happy path). The TypeScript original makes the same
 * point by reaching for two different libraries: the LLM edge validates a
 * handful of objects per minute and wants expressiveness; the telemetry edge
 * validates thousands per second and wants cheapness.
 *
 * `tests/Unit/TelemetryLaneParityTest.php` proves the two lanes accept and
 * reject exactly the same events. That parity test is what makes the cheap
 * lane safe to run in production.
 *
 * Errors come back as a list rather than as an exception because the happy
 * path is the overwhelmingly common one, and allocating an exception per
 * valid event is precisely the cost this lane exists to avoid.
 */
interface TelemetryValidator
{
    /**
     * @return list<string> one sentence per violated field; empty means valid
     */
    public function check(mixed $raw): array;
}
