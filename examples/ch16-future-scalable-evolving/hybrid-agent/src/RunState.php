<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The three things one run accumulates: what happened, what it cost, how far it
 * got.
 *
 * Mutable and deliberately dumb — it is the loop's own bookkeeping, not a domain
 * object. Extracting it is what keeps {@see HybridOrchestrator::run()} readable
 * in one pass and keeps the tokens/trace/iteration counters travelling together
 * instead of as three parameters threaded through every helper.
 */
final class RunState
{
    /** @var list<array<string, mixed>> */
    public array $trace = [];

    public int $spent = 0;

    public int $iterations = 0;

    /** @param array<string, mixed> $entry */
    public function record(array $entry): void
    {
        $this->trace[] = $entry;
    }
}
