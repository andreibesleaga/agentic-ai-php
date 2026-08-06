<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * One append-only §6.4 Experience Buffer record: a timestamp, the goal, and the
 * run that failed it.
 *
 * The serialised shape — `{at, goal, reason, iterations, trace}` — is the
 * TypeScript `Reflection` interface field for field, so a JSONL file written by
 * any of the three ports is readable by the others.
 */
final readonly class Reflection
{
    /** `$at` is an ISO-8601 timestamp, read from an injected clock. */
    public function __construct(
        public string $at,
        public string $goal,
        public HybridResult $result,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'at' => $this->at,
            'goal' => $this->goal,
            'reason' => $this->result->reason?->value,
            'iterations' => $this->result->iterations,
            'trace' => $this->result->trace,
        ];
    }

    public function toJsonLine(): string
    {
        return json_encode($this->toArray(), \JSON_THROW_ON_ERROR) . "\n";
    }
}
