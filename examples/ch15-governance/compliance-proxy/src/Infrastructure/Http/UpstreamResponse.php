<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

/** What the adapter should send back to the agent after a successful relay. */
final readonly class UpstreamResponse
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status,
        public array $headers,
        public mixed $body,
    ) {
    }
}
