<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * A request the pipeline changed before forwarding it: its text with the
 * role's `max_tokens` added, and that cap. The audit record hashes this text,
 * so it describes what the upstream received.
 */
final readonly class CappedRequest
{
    public function __construct(
        public string $text,
        public int $maxTokens,
    ) {
    }
}
