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
 *
 * Five constructor parameters is one over the house limit, and the exception is
 * deliberate: these are the five fields of a published wire contract, so
 * bundling any of them into a sub-object would change the JSON the other two
 * ports emit. A parameter object here would buy nothing but a diff.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList")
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
        $json = json_encode(
            $this,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR,
        );

        // PHP indents with four spaces; `JSON.stringify(data, null, 2)` uses two.
        // Halving the leading indent is what keeps this content part byte-identical
        // to the one the TypeScript and Python servers emit.
        return preg_replace_callback(
            '/^ +/m',
            static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)),
            $json,
        ) ?? $json;
    }
}
