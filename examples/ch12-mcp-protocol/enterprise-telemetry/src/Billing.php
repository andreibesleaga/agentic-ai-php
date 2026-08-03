<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The optional billing block of a telemetry record.
 *
 * Property names are the wire field names published to every MCP host and
 * shared byte-for-byte with the TypeScript original — hence `mrr`, not
 * `monthlyRecurringRevenue`.
 */
final readonly class Billing implements \JsonSerializable
{
    public function __construct(
        public int $mrr,
        public string $currency,
    ) {
    }

    /** @return array{mrr: int, currency: string} */
    public function jsonSerialize(): array
    {
        return ['mrr' => $this->mrr, 'currency' => $this->currency];
    }
}
