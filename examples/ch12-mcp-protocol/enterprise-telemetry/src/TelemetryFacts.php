<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * One customer's telemetry record — the payload an MCP `tools/call` resolves to.
 *
 * The property names are **camelCase on purpose**: they are the wire contract
 * published to every MCP host, identical to the TypeScript original's
 * `TelemetryFacts`, so the same JSON comes off both servers.
 *
 * `billing` is dropped from the JSON entirely when it was not requested, which
 * is what the TypeScript conditional spread did.
 */
final readonly class TelemetryFacts implements \JsonSerializable
{
    public function __construct(
        public string $customerId,
        public string $plan,
        public int $activeSeats,
        public string $lastSeenAt,
        public ?Billing $billing = null,
    ) {
    }

    /**
     * @return array{
     *     customerId: string,
     *     plan: string,
     *     activeSeats: int,
     *     lastSeenAt: string,
     *     billing?: Billing,
     * }
     */
    public function jsonSerialize(): array
    {
        $payload = [
            'customerId' => $this->customerId,
            'plan' => $this->plan,
            'activeSeats' => $this->activeSeats,
            'lastSeenAt' => $this->lastSeenAt,
        ];

        if ($this->billing instanceof Billing) {
            $payload['billing'] = $this->billing;
        }

        return $payload;
    }

    /** The exact text of the tool's second content part. */
    public function toPrettyJson(): string
    {
        return json_encode($this, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }
}
