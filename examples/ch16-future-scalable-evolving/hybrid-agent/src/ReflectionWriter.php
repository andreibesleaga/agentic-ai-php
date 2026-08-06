<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use Psr\Clock\ClockInterface;

/**
 * Ch16 §16.7.1 acceptance (d) — write a reflection to the §6.4 Experience
 * Buffer on exhaustion.
 *
 * JSONL keeps the hook portable: swap the path for an S3 object, a vector DB or
 * stdout and the orchestrator does not change. Append-only is the contract —
 * an Experience Buffer that rewrites history is not one.
 *
 * The clock is injected rather than read, so a test can assert on an exact `at`
 * value instead of hoping a wall-clock string round-trips.
 */
final readonly class ReflectionWriter
{
    public function __construct(
        private ClockInterface $clock,
        private string $path,
    ) {
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Append one reflection and return the record written. */
    public function write(string $goal, HybridResult $result): Reflection
    {
        $reflection = new Reflection(
            $this->clock->now()->format(\DateTimeInterface::ATOM),
            $goal,
            $result,
        );

        file_put_contents($this->path, $reflection->toJsonLine(), \FILE_APPEND);

        return $reflection;
    }
}
